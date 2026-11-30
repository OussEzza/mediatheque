<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\Reservation;
use App\Entity\User;
use App\Enum\ReservationStatus;
use App\Enum\TransferStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Reservation> */
class ReservationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Reservation::class);
    }

    public function countActiveByMember(User $member): int
    {
        return (int) $this->createQueryBuilder('r')
            ->select('COUNT(r.id)')
            ->where('r.member = :member AND r.status IN (:statuses)')
            ->setParameter('member', $member)
            ->setParameter('statuses', [ReservationStatus::Waiting, ReservationStatus::Ready])
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function hasActiveForMemberAndEdition(User $member, Edition $edition): bool
    {
        return (int) $this->createQueryBuilder('r')
            ->select('COUNT(r.id)')
            ->where('r.member = :member AND r.edition = :edition AND r.status IN (:statuses)')
            ->setParameter('member', $member)
            ->setParameter('edition', $edition)
            ->setParameter('statuses', [ReservationStatus::Waiting, ReservationStatus::Ready])
            ->getQuery()
            ->getSingleScalarResult() > 0;
    }

    public function hasWaitingQueue(Edition $edition): bool
    {
        return (int) $this->createQueryBuilder('r')
            ->select('COUNT(r.id)')
            ->where('r.edition = :edition AND r.status = :status')
            ->setParameter('edition', $edition)
            ->setParameter('status', ReservationStatus::Waiting)
            ->getQuery()
            ->getSingleScalarResult() > 0;
    }

    public function countWaitingForEdition(Edition $edition): int
    {
        return (int) $this->createQueryBuilder('r')
            ->select('COUNT(r.id)')
            ->where('r.edition = :edition AND r.status = :status')
            ->setParameter('edition', $edition)
            ->setParameter('status', ReservationStatus::Waiting)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /** Oldest waiting reservation without an open transfer already on the way. */
    public function findNextWaiting(Edition $edition): ?Reservation
    {
        return $this->createQueryBuilder('r')
            ->where('r.edition = :edition AND r.status = :status')
            ->andWhere('NOT EXISTS (SELECT t.id FROM App\Entity\Transfer t WHERE t.reservation = r AND t.status IN (:openTransfer))')
            ->setParameter('edition', $edition)
            ->setParameter('status', ReservationStatus::Waiting)
            ->setParameter('openTransfer', [TransferStatus::Requested, TransferStatus::InTransit])
            ->orderBy('r.createdAt', 'ASC')
            ->addOrderBy('r.id', 'ASC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function findReadyForCopy(Copy $copy): ?Reservation
    {
        return $this->createQueryBuilder('r')
            ->where('r.heldCopy = :copy AND r.status = :status')
            ->setParameter('copy', $copy)
            ->setParameter('status', ReservationStatus::Ready)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /** @return list<Reservation> */
    public function findExpiredReady(\DateTimeImmutable $now): array
    {
        return $this->createQueryBuilder('r')
            ->where('r.status = :status AND r.holdExpiresAt IS NOT NULL AND r.holdExpiresAt < :now')
            ->setParameter('status', ReservationStatus::Ready)
            ->setParameter('now', $now)
            ->orderBy('r.holdExpiresAt', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /** @return list<Reservation> */
    public function findActiveByMember(User $member): array
    {
        return $this->createQueryBuilder('r')
            ->addSelect('e', 'ps', 'hc')
            ->join('r.edition', 'e')
            ->join('r.pickupSite', 'ps')
            ->leftJoin('r.heldCopy', 'hc')
            ->where('r.member = :member AND r.status IN (:statuses)')
            ->setParameter('member', $member)
            ->setParameter('statuses', [ReservationStatus::Waiting, ReservationStatus::Ready])
            ->orderBy('r.createdAt', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function getQueuePosition(Reservation $reservation): int
    {
        if (ReservationStatus::Waiting !== $reservation->getStatus()) {
            return 0;
        }

        return 1 + (int) $this->createQueryBuilder('r')
            ->select('COUNT(r.id)')
            ->where('r.edition = :edition AND r.status = :status')
            ->andWhere('(r.createdAt < :createdAt OR (r.createdAt = :createdAt AND r.id < :id))')
            ->setParameter('edition', $reservation->getEdition())
            ->setParameter('status', ReservationStatus::Waiting)
            ->setParameter('createdAt', $reservation->getCreatedAt())
            ->setParameter('id', $reservation->getId())
            ->getQuery()
            ->getSingleScalarResult();
    }
}
