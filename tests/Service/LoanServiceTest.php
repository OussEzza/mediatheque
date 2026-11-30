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
use App\Enum\FineReason;
use App\Exception\BusinessRuleException;
use App\Repository\FineRepository;
use App\Service\FineService;
use App\Service\LoanService;
use App\Service\ReservationService;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class LoanServiceTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private LoanService $loanService;
    private ReservationService $reservationService;
    private FineService $fineService;
    private FineRepository $fineRepo;

    protected function setUp(): void
    {
        self::bootKernel();
        $c = static::getContainer();
        $this->em = $c->get(EntityManagerInterface::class);
        $this->loanService = $c->get(LoanService::class);
        $this->reservationService = $c->get(ReservationService::class);
        $this->fineService = $c->get(FineService::class);
        $this->fineRepo = $c->get(FineRepository::class);
    }

    private function makeSite(string $code = 'S1'): Site
    {
        $site = (new Site())->setCode($code)->setName("Site $code")->setAddress("Addr $code");
        $this->em->persist($site);

        return $site;
    }

    private function makePlan(string $name, int $maxLoans, int $loanDays, int $maxRenewals = 1, int $feeCents = 50): MembershipPlan
    {
        $plan = (new MembershipPlan())->setName($name)->setMaxLoans($maxLoans)->setLoanDays($loanDays)
            ->setMaxRenewals($maxRenewals)->setMaxReservations(3)->setLateFeePerDayCents($feeCents);
        $this->em->persist($plan);

        return $plan;
    }

    private function makeMember(string $email, MembershipPlan $plan, ?\DateTimeImmutable $expires = null, bool $active = true): User
    {
        $user = (new User())->setEmail($email)->setFirstName('A')->setLastName('B')->setPassword('x')
            ->setPlan($plan)->setMembershipExpiresAt($expires ?? new \DateTimeImmutable('+30 days'))->setActive($active);
        $this->em->persist($user);

        return $user;
    }

    private function makeCopy(string $barcode, Site $site, int $replacementCents = 10000, ?Edition $edition = null): Copy
    {
        if (null === $edition) {
            $work = (new Work())->setTitle("Work $barcode");
            $edition = (new Edition())->setWork($work)->setTitle("Title $barcode")->setReplacementPriceCents($replacementCents);
            $this->em->persist($work);
            $this->em->persist($edition);
        }
        $copy = (new Copy())->setEdition($edition)->setHomeSite($site)->setCurrentSite($site)->setBarcode($barcode);
        $this->em->persist($copy);

        return $copy;
    }

    public function testQuotaAndLoanDurationDependOnPlan(): void
    {
        $site = $this->makeSite();
        $plan = $this->makePlan('Mini', 2, 14);
        $member = $this->makeMember('mini@test.local', $plan);
        $c1 = $this->makeCopy('BC001', $site);
        $c2 = $this->makeCopy('BC002', $site);
        $c3 = $this->makeCopy('BC003', $site);
        $this->em->flush();

        $now = new \DateTimeImmutable('2026-11-01 10:00:00');
        $loan1 = $this->loanService->borrow($member, $c1, $site, $now);
        self::assertSame('2026-11-15', $loan1->getDueAt()->format('Y-m-d'));
        $this->loanService->borrow($member, $c2, $site, $now);

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('Loan quota reached');
        $this->loanService->borrow($member, $c3, $site, $now);
    }

    public function testExpiredMembershipAndDeactivatedAccountAreBlocked(): void
    {
        $site = $this->makeSite();
        $plan = $this->makePlan('Std', 5, 21);
        $expired = $this->makeMember('exp@test.local', $plan, new \DateTimeImmutable('2026-10-01'));
        $inactive = $this->makeMember('off@test.local', $plan, new \DateTimeImmutable('2026-12-31'), false);
        $c1 = $this->makeCopy('BC010', $site);
        $c2 = $this->makeCopy('BC011', $site);
        $this->em->flush();

        $now = new \DateTimeImmutable('2026-11-01 10:00:00');

        try {
            $this->loanService->borrow($expired, $c1, $site, $now);
            self::fail('Expected expired membership exception');
        } catch (BusinessRuleException $e) {
            self::assertStringContainsString('expired', $e->getMessage());
        }

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('deactivated');
        $this->loanService->borrow($inactive, $c2, $site, $now);
    }

    public function testDoubleLoanIsRejectedByServiceAndDatabase(): void
    {
        $site = $this->makeSite();
        $plan = $this->makePlan('Std', 5, 21);
        $m1 = $this->makeMember('m1@test.local', $plan);
        $m2 = $this->makeMember('m2@test.local', $plan);
        $copy = $this->makeCopy('BC020', $site);
        $this->em->flush();

        $now = new \DateTimeImmutable('2026-11-01 10:00:00');
        $this->loanService->borrow($m1, $copy, $site, $now);

        try {
            $this->loanService->borrow($m2, $copy, $site, $now);
            self::fail('Expected double-loan BusinessRuleException');
        } catch (BusinessRuleException) {
            self::assertTrue(true);
        }

        // Verify the DB-level unique guard (`uniq_loan_active_copy`) also enforces one open loan per copy.
        $this->expectException(UniqueConstraintViolationException::class);
        $this->em->persist(new \App\Entity\Loan($copy, $m2, $site, $now, $now->modify('+21 days')));
        $this->em->flush();
    }

    public function testLateReturnIssuesFineBlocksBorrowingAndUnblocksWhenPaid(): void
    {
        $site = $this->makeSite();
        $plan = $this->makePlan('Std', 5, 14, 1, 100);
        $member = $this->makeMember('late@test.local', $plan);
        $c1 = $this->makeCopy('BC030', $site);
        $c2 = $this->makeCopy('BC031', $site);
        $this->em->flush();

        $loanAt = new \DateTimeImmutable('2026-11-01 10:00:00');
        $loan = $this->loanService->borrow($member, $c1, $site, $loanAt);

        $returnAt = new \DateTimeImmutable('2026-11-18 10:00:00'); // 3 days late
        $res = $this->loanService->returnCopy($loan, $site, false, 0, null, $returnAt);

        self::assertNotNull($res['lateFine']);
        self::assertSame(FineReason::Late, $res['lateFine']->getReason());
        self::assertSame(300, $res['lateFine']->getAmountCents());
        self::assertSame(CopyStatus::Available, $c1->getStatus());

        try {
            $this->loanService->borrow($member, $c2, $site, $returnAt);
            self::fail('Expected unpaid fine to block borrowing');
        } catch (BusinessRuleException $e) {
            self::assertStringContainsString('unpaid fines', $e->getMessage());
        }

        $this->fineService->pay($res['lateFine'], $returnAt);
        $loan2 = $this->loanService->borrow($member, $c2, $site, $returnAt);
        self::assertTrue($loan2->isOpen());
    }

    public function testRenewalAllowedOnlyWithoutQueueLimitOrOverdue(): void
    {
        $site = $this->makeSite();
        $plan = $this->makePlan('Std', 5, 14, 1);
        $m1 = $this->makeMember('r1@test.local', $plan);
        $m2 = $this->makeMember('r2@test.local', $plan);
        $copy = $this->makeCopy('BC040', $site);
        $this->em->flush();

        $t0 = new \DateTimeImmutable('2026-11-01 10:00:00');
        $loan = $this->loanService->borrow($m1, $copy, $site, $t0);
        $this->loanService->renew($loan, $t0->modify('+5 days'));
        self::assertSame(1, $loan->getRenewalCount());
        self::assertSame('2026-11-29', $loan->getDueAt()->format('Y-m-d'));

        // Max renewals reached
        try {
            $this->loanService->renew($loan, $t0->modify('+6 days'));
            self::fail('Expected max renewals exception');
        } catch (BusinessRuleException $e) {
            self::assertStringContainsString('Renewal limit', $e->getMessage());
        }

        // Now test queue blocking with a plan allowing 3 renewals
        $prem = $this->makePlan('Prem', 5, 14, 3);
        $m3 = $this->makeMember('r3@test.local', $prem);
        $copy2 = $this->makeCopy('BC041', $site);
        $this->em->flush();
        $loan2 = $this->loanService->borrow($m3, $copy2, $site, $t0);
        $this->reservationService->reserve($m2, $copy2->getEdition(), $site, $t0->modify('+1 day'));

        try {
            $this->loanService->renew($loan2, $t0->modify('+2 days'));
            self::fail('Expected waiting queue to block renewal');
        } catch (BusinessRuleException $e) {
            self::assertStringContainsString('waiting', $e->getMessage());
        }

        // Overdue renewal refused even on a fresh copy with no queue
        $copy3 = $this->makeCopy('BC042', $site);
        $this->em->flush();
        $loan3 = $this->loanService->borrow($m3, $copy3, $site, $t0);
        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('Overdue');
        $this->loanService->renew($loan3, $t0->modify('+20 days'));
    }

    public function testLostCopyClosesLoanAndChargesReplacementPrice(): void
    {
        $site = $this->makeSite();
        $plan = $this->makePlan('Std', 5, 21);
        $member = $this->makeMember('lost@test.local', $plan);
        $copy = $this->makeCopy('BC050', $site, 12500);
        $this->em->flush();

        $t0 = new \DateTimeImmutable('2026-11-01 10:00:00');
        $loan = $this->loanService->borrow($member, $copy, $site, $t0);
        $fine = $this->loanService->declareLost($loan, $t0->modify('+25 days'));

        self::assertFalse($loan->isOpen());
        self::assertSame(CopyStatus::Lost, $copy->getStatus());
        self::assertNull($copy->getCurrentSite());
        self::assertSame(FineReason::Lost, $fine->getReason());
        self::assertSame(12500, $fine->getAmountCents());
    }

    public function testDamagedReturnSkipsQueueAndIssuesFine(): void
    {
        $site = $this->makeSite();
        $plan = $this->makePlan('Std', 5, 21);
        $m1 = $this->makeMember('d1@test.local', $plan);
        $m2 = $this->makeMember('d2@test.local', $plan);
        $copy = $this->makeCopy('BC060', $site);
        $this->em->flush();

        $t0 = new \DateTimeImmutable('2026-11-01 10:00:00');
        $loan = $this->loanService->borrow($m1, $copy, $site, $t0);
        $res = $this->reservationService->reserve($m2, $copy->getEdition(), $site, $t0->modify('+1 day'));

        $out = $this->loanService->returnCopy($loan, $site, true, 2000, 'Water damage', $t0->modify('+5 days'));

        self::assertSame(CopyStatus::Damaged, $copy->getStatus());
        self::assertSame('Water damage', $copy->getConditionNote());
        self::assertNotNull($out['damageFine']);
        self::assertSame(2000, $out['damageFine']->getAmountCents());
        self::assertNull($out['reservation']);
        self::assertSame(\App\Enum\ReservationStatus::Waiting, $res->getStatus());
    }
}
