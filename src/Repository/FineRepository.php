<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Fine;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Fine> */
class FineRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Fine::class);
    }

    public function countUnpaidByMember(User $member): int
    {
        return (int) $this->createQueryBuilder('f')
            ->select('COUNT(f.id)')
            ->where('f.member = :member AND f.paidAt IS NULL')
            ->setParameter('member', $member)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function sumUnpaidCentsByMember(User $member): int
    {
        return (int) ($this->createQueryBuilder('f')
            ->select('COALESCE(SUM(f.amountCents), 0)')
            ->where('f.member = :member AND f.paidAt IS NULL')
            ->setParameter('member', $member)
            ->getQuery()
            ->getSingleScalarResult() ?? 0);
    }

    /** @return list<Fine> */
    public function findByMember(User $member): array
    {
        return $this->createQueryBuilder('f')
            ->where('f.member = :member')
            ->setParameter('member', $member)
            ->orderBy('f.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /** @return list<Fine> */
    public function findRecentUnpaid(int $limit = 50): array
    {
        return $this->createQueryBuilder('f')
            ->addSelect('m')
            ->join('f.member', 'm')
            ->where('f.paidAt IS NULL')
            ->orderBy('f.createdAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }
}
