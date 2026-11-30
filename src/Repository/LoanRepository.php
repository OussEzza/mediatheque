<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\Loan;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Loan> */
class LoanRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Loan::class);
    }

    public function countOpenByMember(User $member): int
    {
        return (int) $this->createQueryBuilder('l')
            ->select('COUNT(l.id)')
            ->where('l.member = :member AND l.returnedAt IS NULL')
            ->setParameter('member', $member)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function hasOpenLoanForEdition(User $member, Edition $edition): bool
    {
        return (int) $this->createQueryBuilder('l')
            ->select('COUNT(l.id)')
            ->join('l.copy', 'c')
            ->where('l.member = :member AND c.edition = :edition AND l.returnedAt IS NULL')
            ->setParameter('member', $member)
            ->setParameter('edition', $edition)
            ->getQuery()
            ->getSingleScalarResult() > 0;
    }

    /** @return list<Loan> */
    public function findOpenByMember(User $member): array
    {
        return $this->createQueryBuilder('l')
            ->addSelect('c', 'e', 'ls')
            ->join('l.copy', 'c')
            ->join('c.edition', 'e')
            ->join('l.loanSite', 'ls')
            ->where('l.member = :member AND l.returnedAt IS NULL')
            ->setParameter('member', $member)
            ->orderBy('l.dueAt', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /** @return list<Loan> */
    public function findPastByMember(User $member, int $limit = 30): array
    {
        return $this->createQueryBuilder('l')
            ->addSelect('c', 'e', 'ls')
            ->join('l.copy', 'c')
            ->join('c.edition', 'e')
            ->join('l.loanSite', 'ls')
            ->where('l.member = :member AND l.returnedAt IS NOT NULL')
            ->setParameter('member', $member)
            ->orderBy('l.returnedAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /** @return list<Loan> */
    public function findOverdue(\DateTimeImmutable $now): array
    {
        return $this->createQueryBuilder('l')
            ->addSelect('c', 'e', 'm')
            ->join('l.copy', 'c')
            ->join('c.edition', 'e')
            ->join('l.member', 'm')
            ->where('l.returnedAt IS NULL AND l.dueAt < :now')
            ->setParameter('now', $now)
            ->orderBy('l.dueAt', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /** @return list<Loan> */
    public function findRecentOpen(int $limit = 50): array
    {
        return $this->createQueryBuilder('l')
            ->addSelect('c', 'e', 'm', 'ls')
            ->join('l.copy', 'c')
            ->join('c.edition', 'e')
            ->join('l.member', 'm')
            ->join('l.loanSite', 'ls')
            ->where('l.returnedAt IS NULL')
            ->orderBy('l.dueAt', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    public function findOpenByCopy(Copy $copy): ?Loan
    {
        return $this->createQueryBuilder('l')
            ->where('l.copy = :copy AND l.returnedAt IS NULL')
            ->setParameter('copy', $copy)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }
}
