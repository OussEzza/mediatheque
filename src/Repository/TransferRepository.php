<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Reservation;
use App\Entity\Transfer;
use App\Enum\TransferStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Transfer> */
class TransferRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Transfer::class);
    }

    public function findOpenForReservation(Reservation $reservation): ?Transfer
    {
        return $this->createQueryBuilder('t')
            ->where('t.reservation = :res')
            ->andWhere('t.status IN (:statuses)')
            ->setParameter('res', $reservation)
            ->setParameter('statuses', [TransferStatus::Requested, TransferStatus::InTransit])
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /** @return list<Transfer> */
    public function findOpen(): array
    {
        return $this->createQueryBuilder('t')
            ->where('t.status IN (:statuses)')
            ->setParameter('statuses', [TransferStatus::Requested, TransferStatus::InTransit])
            ->orderBy('t.requestedAt', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
