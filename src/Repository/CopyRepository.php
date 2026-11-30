<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\Site;
use App\Enum\CopyStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Copy> */
class CopyRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Copy::class);
    }

    public function findAvailableForEditionAtSite(Edition $edition, Site $site): ?Copy
    {
        return $this->createQueryBuilder('c')
            ->where('c.edition = :edition AND c.status = :status AND c.currentSite = :site')
            ->setParameter('edition', $edition)
            ->setParameter('status', CopyStatus::Available)
            ->setParameter('site', $site)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function findAvailableForEditionOtherSite(Edition $edition, Site $excludeSite): ?Copy
    {
        return $this->createQueryBuilder('c')
            ->where('c.edition = :edition AND c.status = :status AND c.currentSite IS NOT NULL AND c.currentSite != :excludeSite')
            ->setParameter('edition', $edition)
            ->setParameter('status', CopyStatus::Available)
            ->setParameter('excludeSite', $excludeSite)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function countCirculatingForEdition(Edition $edition): int
    {
        return (int) $this->createQueryBuilder('c')
            ->select('COUNT(c.id)')
            ->where('c.edition = :edition AND c.status IN (:statuses)')
            ->setParameter('edition', $edition)
            ->setParameter('statuses', [
                CopyStatus::Available,
                CopyStatus::OnLoan,
                CopyStatus::OnHold,
                CopyStatus::InTransit,
            ])
            ->getQuery()
            ->getSingleScalarResult();
    }
}
