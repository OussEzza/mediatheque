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
use App\Enum\TransferStatus;
use App\Repository\TransferRepository;
use App\Service\ReservationService;
use App\Service\TransferService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class TransferServiceTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private ReservationService $reservationService;
    private TransferService $transferService;
    private TransferRepository $transferRepo;

    protected function setUp(): void
    {
        self::bootKernel();
        $c = static::getContainer();
        $this->em = $c->get(EntityManagerInterface::class);
        $this->reservationService = $c->get(ReservationService::class);
        $this->transferService = $c->get(TransferService::class);
        $this->transferRepo = $c->get(TransferRepository::class);
    }

    public function testInterSiteReservationCreatesAndFulfilsTransfer(): void
    {
        $siteA = (new Site())->setCode('SA')->setName('Site A')->setAddress('A');
        $siteB = (new Site())->setCode('SB')->setName('Site B')->setAddress('B');
        $plan = (new MembershipPlan())->setName('Std')->setMaxLoans(5)->setLoanDays(21)->setMaxRenewals(1)->setMaxReservations(3);
        $member = (new User())->setEmail('tr@t.local')->setFirstName('T')->setLastName('R')->setPassword('x')->setPlan($plan)->setMembershipExpiresAt(new \DateTimeImmutable('+60 days'));
        $work = (new Work())->setTitle('Transfer Book');
        $edition = (new Edition())->setWork($work)->setTitle('Transfer Ed');
        $copy = (new Copy())->setEdition($edition)->setHomeSite($siteB)->setCurrentSite($siteB)->setBarcode('TR001');

        foreach ([$siteA, $siteB, $plan, $member, $work, $edition, $copy] as $e) {
            $this->em->persist($e);
        }
        $this->em->flush();

        $t0 = new \DateTimeImmutable('2026-11-01 10:00:00');
        $reservation = $this->reservationService->reserve($member, $edition, $siteA, $t0);
        $transfer = $this->transferRepo->findOpenForReservation($reservation);

        self::assertNotNull($transfer);
        self::assertSame(TransferStatus::Requested, $transfer->getStatus());
        self::assertSame(CopyStatus::InTransit, $copy->getStatus());

        $this->transferService->ship($transfer, $t0->modify('+1 hour'));
        self::assertSame(TransferStatus::InTransit, $transfer->getStatus());

        $this->transferService->receive($transfer, $t0->modify('+1 day'));
        self::assertSame(TransferStatus::Received, $transfer->getStatus());
        self::assertSame(CopyStatus::OnHold, $copy->getStatus());
        self::assertSame($siteA->getId(), $copy->getCurrentSite()?->getId());
        self::assertSame(ReservationStatus::Ready, $reservation->getStatus());
    }

    public function testStandaloneTransferLifecycle(): void
    {
        $siteA = (new Site())->setCode('SC')->setName('Site C')->setAddress('C');
        $siteB = (new Site())->setCode('SD')->setName('Site D')->setAddress('D');
        $work = (new Work())->setTitle('W');
        $edition = (new Edition())->setWork($work)->setTitle('E');
        $copy = (new Copy())->setEdition($edition)->setHomeSite($siteA)->setCurrentSite($siteA)->setBarcode('TR002');
        foreach ([$siteA, $siteB, $work, $edition, $copy] as $e) {
            $this->em->persist($e);
        }
        $this->em->flush();

        $t0 = new \DateTimeImmutable('2026-11-01 10:00:00');
        $tr = $this->transferService->create($copy, $siteB, $t0);
        self::assertSame(CopyStatus::InTransit, $copy->getStatus());
        $this->transferService->ship($tr, $t0->modify('+1 hour'));
        $this->transferService->receive($tr, $t0->modify('+5 hours'));

        self::assertSame(TransferStatus::Received, $tr->getStatus());
        self::assertSame(CopyStatus::Available, $copy->getStatus());
        self::assertSame($siteB->getId(), $copy->getCurrentSite()?->getId());
    }
}
