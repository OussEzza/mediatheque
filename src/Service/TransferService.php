<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Copy;
use App\Entity\Site;
use App\Entity\Transfer;
use App\Enum\CopyStatus;
use App\Enum\ReservationStatus;
use App\Enum\TransferStatus;
use App\Exception\BusinessRuleException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final class TransferService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly TransactionRunner $tx,
        private readonly ReservationService $reservationService,
    ) {
    }

    public function create(Copy $copy, Site $toSite, ?\DateTimeImmutable $now = null): Transfer
    {
        $now ??= new \DateTimeImmutable();

        return $this->tx->run(function () use ($copy, $toSite, $now): Transfer {
            $this->em->lock($copy, LockMode::PESSIMISTIC_WRITE);
            $this->em->refresh($copy);

            if (CopyStatus::Available !== $copy->getStatus()) {
                throw new BusinessRuleException('Only available copies can be transferred.');
            }

            $fromSite = $copy->getCurrentSite();
            if (null === $fromSite) {
                throw new BusinessRuleException('Copy has no current site.');
            }
            if ($fromSite->getId() === $toSite->getId()) {
                throw new BusinessRuleException('Copy is already at the destination site.');
            }

            $copy->setStatus(CopyStatus::InTransit)->setCurrentSite(null);
            $transfer = new Transfer($copy, $fromSite, $toSite, null, $now);
            $this->em->persist($transfer);

            return $transfer;
        });
    }

    public function ship(Transfer $transfer, ?\DateTimeImmutable $now = null): Transfer
    {
        $now ??= new \DateTimeImmutable();

        return $this->tx->run(function () use ($transfer, $now): Transfer {
            $this->em->refresh($transfer);
            if (TransferStatus::Requested !== $transfer->getStatus()) {
                throw new BusinessRuleException('Only requested transfers can be shipped.');
            }
            $transfer->ship($now);

            return $transfer;
        });
    }

    public function receive(Transfer $transfer, ?\DateTimeImmutable $now = null): Transfer
    {
        $now ??= new \DateTimeImmutable();

        return $this->tx->run(function () use ($transfer, $now): Transfer {
            $copy = $transfer->getCopy();
            $this->em->lock($copy, LockMode::PESSIMISTIC_WRITE);
            $this->em->refresh($transfer);

            if (!\in_array($transfer->getStatus(), [TransferStatus::Requested, TransferStatus::InTransit], true)) {
                throw new BusinessRuleException('Transfer is already closed.');
            }

            $toSite = $transfer->getToSite();
            $transfer->receive($now);

            $linkedReservation = $transfer->getReservation();
            if (null !== $linkedReservation && ReservationStatus::Waiting === $linkedReservation->getStatus() && $linkedReservation->getPickupSite()->getId() === $toSite->getId()) {
                $linkedReservation->markReady($copy, $now, $now->modify('+'.ReservationService::HOLD_DAYS.' days'));
                $copy->setStatus(CopyStatus::OnHold)->setCurrentSite($toSite);

                return $transfer;
            }

            $this->reservationService->allocateCopy($copy, $toSite, $now);

            return $transfer;
        });
    }
}
