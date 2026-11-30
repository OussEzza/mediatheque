<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\MembershipPlan;
use App\Entity\Site;
use App\Entity\User;
use App\Entity\Work;
use App\Enum\CopyStatus;
use App\Enum\ReservationStatus;
use App\Exception\BusinessRuleException;
use App\Service\LoanService;
use App\Service\ReservationService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class ReservationServiceTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private LoanService $loanService;
    private ReservationService $reservationService;

    protected function setUp(): void
    {
        self::bootKernel();
        $c = static::getContainer();
        $this->em = $c->get(EntityManagerInterface::class);
        $this->loanService = $c->get(LoanService::class);
        $this->reservationService = $c->get(ReservationService::class);
    }

    public function testFifoQueueHoldAndExpirePromotion(): void
    {
        $site = (new Site())->setCode('S1')->setName('Main')->setAddress('Addr');
        $plan = (new MembershipPlan())->setName('Std')->setMaxLoans(5)->setLoanDays(14)->setMaxRenewals(1)->setMaxReservations(2)->setLateFeePerDayCents(50);
        $holder = (new User())->setEmail('h@t.local')->setFirstName('H')->setLastName('0')->setPassword('x')->setPlan($plan)->setMembershipExpiresAt(new \DateTimeImmutable('+60 days'));
        $first = (new User())->setEmail('f@t.local')->setFirstName('F')->setLastName('1')->setPassword('x')->setPlan($plan)->setMembershipExpiresAt(new \DateTimeImmutable('+60 days'));
        $second = (new User())->setEmail('s@t.local')->setFirstName('S')->setLastName('2')->setPassword('x')->setPlan($plan)->setMembershipExpiresAt(new \DateTimeImmutable('+60 days'));
        $work = (new Work())->setTitle('Novel');
        $edition = (new Edition())->setWork($work)->setTitle('Novel Ed');
        $copy = (new Copy())->setEdition($edition)->setHomeSite($site)->setCurrentSite($site)->setBarcode('RES001');

        foreach ([$site, $plan, $holder, $first, $second, $work, $edition, $copy] as $e) {
            $this->em->persist($e);
        }
        $this->em->flush();

        $t0 = new \DateTimeImmutable('2026-11-01 10:00:00');
        $loan = $this->loanService->borrow($holder, $copy, $site, $t0);

        $r1 = $this->reservationService->reserve($first, $edition, $site, $t0->modify('+1 day'));
        $r2 = $this->reservationService->reserve($second, $edition, $site, $t0->modify('+2 days'));

        // Return triggers hold for r1 (7 days), r2 remains waiting
        $this->loanService->returnCopy($loan, $site, false, 0, null, $t0->modify('+3 days'));
        self::assertSame(ReservationStatus::Ready, $r1->getStatus());
        self::assertSame(ReservationStatus::Waiting, $r2->getStatus());
        self::assertSame(CopyStatus::OnHold, $copy->getStatus());
        self::assertSame('2026-11-11', $r1->getHoldExpiresAt()?->format('Y-m-d'));

        // Another member cannot borrow the held copy
        try {
            $this->loanService->borrow($second, $copy, $site, $t0->modify('+4 days'));
            self::fail('Expected hold protection');
        } catch (BusinessRuleException $e) {
            self::assertStringContainsString('another member', $e->getMessage());
        }

        // Expire overdue hold promotes r2 to Ready
        $expired = $this->reservationService->expireOverdueHolds($t0->modify('+12 days'));
        self::assertSame(1, $expired);
        $this->em->refresh($r1);
        $this->em->refresh($r2);
        self::assertSame(ReservationStatus::Expired, $r1->getStatus());
        self::assertSame(ReservationStatus::Ready, $r2->getStatus());

        // r2 picks up the copy -> reservation Fulfilled
        $newLoan = $this->loanService->borrow($second, $copy, $site, $t0->modify('+13 days'));
        self::assertTrue($newLoan->isOpen());
        $this->em->refresh($r2);
        self::assertSame(ReservationStatus::Fulfilled, $r2->getStatus());
    }

    public function testCancelReadyHoldPromotesNextInQueue(): void
    {
        $site = (new Site())->setCode('S2')->setName('Main')->setAddress('Addr');
        $plan = (new MembershipPlan())->setName('Std')->setMaxLoans(5)->setLoanDays(14)->setMaxRenewals(1)->setMaxReservations(2)->setLateFeePerDayCents(50);
        $m0 = (new User())->setEmail('m0@t.local')->setFirstName('A')->setLastName('0')->setPassword('x')->setPlan($plan)->setMembershipExpiresAt(new \DateTimeImmutable('+60 days'));
        $m1 = (new User())->setEmail('m1@t.local')->setFirstName('A')->setLastName('1')->setPassword('x')->setPlan($plan)->setMembershipExpiresAt(new \DateTimeImmutable('+60 days'));
        $m2 = (new User())->setEmail('m2@t.local')->setFirstName('A')->setLastName('2')->setPassword('x')->setPlan($plan)->setMembershipExpiresAt(new \DateTimeImmutable('+60 days'));
        $work = (new Work())->setTitle('W');
        $edition = (new Edition())->setWork($work)->setTitle('E');
        $copy = (new Copy())->setEdition($edition)->setHomeSite($site)->setCurrentSite($site)->setBarcode('RES002');
        foreach ([$site, $plan, $m0, $m1, $m2, $work, $edition, $copy] as $e) {
            $this->em->persist($e);
        }
        $this->em->flush();

        $t0 = new \DateTimeImmutable('2026-11-01 10:00:00');
        $loan = $this->loanService->borrow($m0, $copy, $site, $t0);
        $r1 = $this->reservationService->reserve($m1, $edition, $site, $t0->modify('+1 day'));
        $r2 = $this->reservationService->reserve($m2, $edition, $site, $t0->modify('+2 days'));
        $this->loanService->returnCopy($loan, $site, false, 0, null, $t0->modify('+3 days'));

        $this->reservationService->cancel($r1, $t0->modify('+4 days'));
        $this->em->refresh($r1);
        $this->em->refresh($r2);
        self::assertSame(ReservationStatus::Cancelled, $r1->getStatus());
        self::assertSame(ReservationStatus::Ready, $r2->getStatus());
        self::assertSame($copy->getId(), $r2->getHeldCopy()?->getId());
    }

    public function testReserveRejectsWhenAvailableLocallyOrQuotaReached(): void
    {
        $site = (new Site())->setCode('S3')->setName('Main')->setAddress('Addr');
        $plan = (new MembershipPlan())->setName('Dec')->setMaxLoans(3)->setLoanDays(14)->setMaxRenewals(0)->setMaxReservations(1)->setLateFeePerDayCents(50);
        $m = (new User())->setEmail('q@t.local')->setFirstName('Q')->setLastName('1')->setPassword('x')->setPlan($plan)->setMembershipExpiresAt(new \DateTimeImmutable('+60 days'));
        $other = (new User())->setEmail('o@t.local')->setFirstName('O')->setLastName('2')->setPassword('x')->setPlan($plan)->setMembershipExpiresAt(new \DateTimeImmutable('+60 days'));
        $w = (new Work())->setTitle('W');
        $e1 = (new Edition())->setWork($w)->setTitle('E1');
        $e2 = (new Edition())->setWork($w)->setTitle('E2');
        $c1 = (new Copy())->setEdition($e1)->setHomeSite($site)->setCurrentSite($site)->setBarcode('RES010');
        $c2 = (new Copy())->setEdition($e2)->setHomeSite($site)->setCurrentSite($site)->setBarcode('RES011');
        foreach ([$site, $plan, $m, $other, $w, $e1, $e2, $c1, $c2] as $e) {
            $this->em->persist($e);
        }
        $this->em->flush();

        $t0 = new \DateTimeImmutable('2026-11-01 10:00:00');
        // Available locally -> cannot reserve
        try {
            $this->reservationService->reserve($m, $e1, $site, $t0);
            self::fail('Expected available locally rejection');
        } catch (BusinessRuleException $ex) {
            self::assertStringContainsString('already available', $ex->getMessage());
        }

        // Borrow both by someone else, reserve e1 (fills quota 1), then e2 rejected
        $this->loanService->borrow($other, $c1, $site, $t0);
        $this->loanService->borrow($other, $c2, $site, $t0);
        $this->reservationService->reserve($m, $e1, $site, $t0);

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('Reservation quota');
        $this->reservationService->reserve($m, $e2, $site, $t0);
    }
}
