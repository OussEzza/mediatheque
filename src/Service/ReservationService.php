<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\Reservation;
use App\Entity\Site;
use App\Entity\Transfer;
use App\Entity\User;
use App\Enum\CopyStatus;
use App\Enum\ReservationStatus;
use App\Enum\TransferStatus;
use App\Exception\BusinessRuleException;
use App\Repository\CopyRepository;
use App\Repository\LoanRepository;
use App\Repository\ReservationRepository;
use App\Repository\TransferRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final class ReservationService
{
    public const HOLD_DAYS = 7;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly TransactionRunner $tx,
        private readonly MemberEligibilityGuard $guard,
        private readonly ReservationRepository $reservations,
        private readonly LoanRepository $loans,
        private readonly CopyRepository $copies,
        private readonly TransferRepository $transfers,
    ) {
    }

    public function reserve(User $member, Edition $edition, Site $pickupSite, ?\DateTimeImmutable $now = null): Reservation
    {
        $now ??= new \DateTimeImmutable();

        return $this->tx->run(function () use ($member, $edition, $pickupSite, $now): Reservation {
            $plan = $this->guard->assertEligible($member, $now);

            if ($this->reservations->countActiveByMember($member) >= $plan->getMaxReservations()) {
                throw new BusinessRuleException(sprintf('Reservation quota reached (%d max).', $plan->getMaxReservations()));
            }

            if ($this->reservations->hasActiveForMemberAndEdition($member, $edition)) {
                throw new BusinessRuleException('You already have an active reservation for this edition.');
            }

            if ($this->loans->hasOpenLoanForEdition($member, $edition)) {
                throw new BusinessRuleException('You already have this edition on loan.');
            }

            if (0 === $this->copies->countCirculatingForEdition($edition)) {
                throw new BusinessRuleException('No circulating copies exist for this edition.');
            }

            if (null !== $this->copies->findAvailableForEditionAtSite($edition, $pickupSite)) {
                throw new BusinessRuleException('A copy is already available at this site; borrow it directly.');
            }

            $queueAlreadyExists = $this->reservations->hasWaitingQueue($edition);

            $reservation = new Reservation($edition, $member, $pickupSite, $now);
            $this->em->persist($reservation);

            // If nobody is ahead in the queue and a copy sits available on the other site, pull it over.
            if (!$queueAlreadyExists && null !== ($otherCopy = $this->copies->findAvailableForEditionOtherSite($edition, $pickupSite))) {
                $this->em->lock($otherCopy, LockMode::PESSIMISTIC_WRITE);
                $this->em->refresh($otherCopy);
                $fromSite = $otherCopy->getCurrentSite();
                if (CopyStatus::Available === $otherCopy->getStatus() && null !== $fromSite && $fromSite->getId() !== $pickupSite->getId()) {
                    $otherCopy->setStatus(CopyStatus::InTransit)->setCurrentSite(null);
                    $transfer = new Transfer($otherCopy, $fromSite, $pickupSite, $reservation, $now);
                    $this->em->persist($transfer);
                }
            }

            return $reservation;
        });
    }

    /**
     * Assigns an arriving/returned copy to the next waiting reservation (holding locally or creating a transfer),
     * or puts it back on the shelf as Available.
     *
     * @return array{reservation: ?Reservation, transfer: ?Transfer}
     */
    public function allocateCopy(Copy $copy, Site $atSite, ?\DateTimeImmutable $now = null): array
    {
        $now ??= new \DateTimeImmutable();

        $next = $this->reservations->findNextWaiting($copy->getEdition());
        if (null === $next) {
            $copy->setStatus(CopyStatus::Available)->setCurrentSite($atSite);

            return ['reservation' => null, 'transfer' => null];
        }

        if ($next->getPickupSite()->getId() === $atSite->getId()) {
            $next->markReady($copy, $now, $now->modify('+'.self::HOLD_DAYS.' days'));
            $copy->setStatus(CopyStatus::OnHold)->setCurrentSite($atSite);

            return ['reservation' => $next, 'transfer' => null];
        }

        $transfer = new Transfer($copy, $atSite, $next->getPickupSite(), $next, $now);
        $copy->setStatus(CopyStatus::InTransit)->setCurrentSite(null);
        $this->em->persist($transfer);

        return ['reservation' => $next, 'transfer' => $transfer];
    }

    public function cancel(Reservation $reservation, ?\DateTimeImmutable $now = null): void
    {
        $now ??= new \DateTimeImmutable();

        $this->tx->run(function () use ($reservation, $now): void {
            $this->em->refresh($reservation);
            if (!$reservation->getStatus()->isActive()) {
                throw new BusinessRuleException('Only waiting or ready reservations can be cancelled.');
            }

            if (ReservationStatus::Ready === $reservation->getStatus() && null !== ($heldCopy = $reservation->getHeldCopy())) {
                $this->em->lock($heldCopy, LockMode::PESSIMISTIC_WRITE);
                $reservation->finish(ReservationStatus::Cancelled);
                $this->em->flush();
                $this->allocateCopy($heldCopy, $reservation->getPickupSite(), $now);

                return;
            }

            $openTransfer = $this->transfers->findOpenForReservation($reservation);
            if (null !== $openTransfer) {
                if (TransferStatus::Requested === $openTransfer->getStatus()) {
                    $openTransfer->cancel();
                    $transferCopy = $openTransfer->getCopy();
                    $this->em->lock($transferCopy, LockMode::PESSIMISTIC_WRITE);
                    $reservation->finish(ReservationStatus::Cancelled);
                    $this->em->flush();
                    $this->allocateCopy($transferCopy, $openTransfer->getFromSite(), $now);

                    return;
                }

                // Already in transit: let the physical delivery finish and reallocate on arrival.
                $openTransfer->detachReservation();
            }

            $reservation->finish(ReservationStatus::Cancelled);
        });
    }

    public function expireOverdueHolds(?\DateTimeImmutable $now = null): int
    {
        $now ??= new \DateTimeImmutable();
        $expiredList = $this->reservations->findExpiredReady($now);
        $count = 0;

        foreach ($expiredList as $reservation) {
            $didExpire = $this->tx->run(function () use ($reservation, $now): bool {
                $this->em->refresh($reservation);
                if (ReservationStatus::Ready !== $reservation->getStatus()) {
                    return false;
                }
                if (null === $reservation->getHoldExpiresAt() || $reservation->getHoldExpiresAt() >= $now) {
                    return false;
                }

                $heldCopy = $reservation->getHeldCopy();
                $reservation->finish(ReservationStatus::Expired);
                $this->em->flush();

                if (null !== $heldCopy) {
                    $this->em->lock($heldCopy, LockMode::PESSIMISTIC_WRITE);
                    $this->allocateCopy($heldCopy, $reservation->getPickupSite(), $now);
                }

                return true;
            });

            if ($didExpire) {
                ++$count;
            }
        }

        return $count;
    }
}
