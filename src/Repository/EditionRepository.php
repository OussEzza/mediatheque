<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Edition;
use App\Entity\Site;
use App\Enum\CopyStatus;
use App\Enum\MediaType;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Edition> */
class EditionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Edition::class);
    }

    /**
     * @return array{items: list<Edition>, total: int, pages: int}
     */
    public function searchCatalog(
        ?string $query,
        ?MediaType $type,
        ?Site $site,
        bool $onlyAvailable,
        int $page = 1,
        int $perPage = 12,
    ): array {
        $page = max(1, $page);
        $qb = $this->createQueryBuilder('e')
            ->addSelect('w')
            ->join('e.work', 'w')
            ->leftJoin('e.contributions', 'contribLink')
            ->leftJoin('contribLink.contributor', 'contrib')
            ->distinct();

        $trimmed = trim((string) $query);
        if ('' !== $trimmed) {
            $pattern = '%'.addcslashes(mb_strtolower($trimmed), '%_\\').'%';
            $qb->andWhere(
                'LOWER(e.title) LIKE :q OR LOWER(w.title) LIKE :q OR e.isbn LIKE :qExact OR LOWER(COALESCE(e.publisher, \'\')) LIKE :q OR LOWER(COALESCE(contrib.name, \'\')) LIKE :q'
            )
                ->setParameter('q', $pattern)
                ->setParameter('qExact', '%'.addcslashes($trimmed, '%_\\').'%');
        }

        if (null !== $type) {
            $qb->andWhere('e.mediaType = :type')->setParameter('type', $type);
        }

        if ($onlyAvailable && null !== $site) {
            $qb->andWhere('EXISTS (SELECT c1.id FROM App\Entity\Copy c1 WHERE c1.edition = e AND c1.status = :avail AND c1.currentSite = :site)')
                ->setParameter('avail', CopyStatus::Available)
                ->setParameter('site', $site);
        } elseif ($onlyAvailable) {
            $qb->andWhere('EXISTS (SELECT c1.id FROM App\Entity\Copy c1 WHERE c1.edition = e AND c1.status = :avail)')
                ->setParameter('avail', CopyStatus::Available);
        } elseif (null !== $site) {
            $qb->andWhere('EXISTS (SELECT c1.id FROM App\Entity\Copy c1 WHERE c1.edition = e AND (c1.currentSite = :site OR c1.homeSite = :site))')
                ->setParameter('site', $site);
        }

        $qb->orderBy('e.title', 'ASC')
            ->addOrderBy('e.id', 'ASC')
            ->setFirstResult(($page - 1) * $perPage)
            ->setMaxResults($perPage);

        $paginator = new Paginator($qb->getQuery(), true);
        $total = count($paginator);
        $items = [];
        foreach ($paginator as $item) {
            $items[] = $item;
        }

        return [
            'items' => $items,
            'total' => $total,
            'pages' => max(1, (int) ceil($total / $perPage)),
        ];
    }

    /** @return list<Edition> */
    public function findFeatured(int $limit = 6): array
    {
        $selected = [];
        $seen = [];
        $seenWorks = [];
        $perType = max(1, intdiv($limit, 3));

        foreach ([MediaType::Book, MediaType::Comic, MediaType::Dvd] as $type) {
            $rows = $this->createQueryBuilder('e')
                ->addSelect('w')
                ->addSelect('CASE WHEN e.coverUrl IS NOT NULL THEN 0 ELSE 1 END AS HIDDEN hasCover')
                ->join('e.work', 'w')
                ->where('e.mediaType = :type')
                ->setParameter('type', $type)
                ->orderBy('hasCover', 'ASC')
                ->addOrderBy('e.id', 'ASC')
                ->setMaxResults($perType * 3)
                ->getQuery()
                ->getResult();

            $picked = 0;
            foreach ($rows as $row) {
                $workId = $row->getWork()?->getId();
                if (null !== $workId && isset($seenWorks[$workId])) {
                    continue;
                }
                $selected[] = $row;
                $seen[$row->getId()] = true;
                if (null !== $workId) {
                    $seenWorks[$workId] = true;
                }
                if (++$picked >= $perType) {
                    break;
                }
            }
        }

        if (count($selected) < $limit) {
            $extra = $this->createQueryBuilder('e')
                ->addSelect('w')
                ->join('e.work', 'w')
                ->orderBy('e.id', 'DESC')
                ->setMaxResults($limit)
                ->getQuery()
                ->getResult();

            foreach ($extra as $row) {
                if (!isset($seen[$row->getId()])) {
                    $selected[] = $row;
                    $seen[$row->getId()] = true;
                    if (count($selected) >= $limit) {
                        break;
                    }
                }
            }
        }

        return array_slice($selected, 0, $limit);
    }

    /**
     * Returns availability summary per site code for a list of editions:
     * [editionId => [siteCode => ['available' => int, 'total' => int]]].
     *
     * @param list<Edition> $editions
     *
     * @return array<int, array<string, array{available: int, total: int}>>
     */
    public function getAvailabilityBySite(array $editions): array
    {
        if ([] === $editions) {
            return [];
        }

        $rows = $this->getEntityManager()->createQueryBuilder()
            ->select('IDENTITY(c.edition) AS editionId, hs.code AS homeCode, cs.code AS currentCode, c.status AS status')
            ->from('App\Entity\Copy', 'c')
            ->join('c.homeSite', 'hs')
            ->leftJoin('c.currentSite', 'cs')
            ->where('c.edition IN (:editions)')
            ->andWhere('c.status IN (:circulating)')
            ->setParameter('editions', $editions)
            ->setParameter('circulating', [
                CopyStatus::Available,
                CopyStatus::OnLoan,
                CopyStatus::OnHold,
                CopyStatus::InTransit,
            ])
            ->getQuery()
            ->getArrayResult();

        $map = [];
        foreach ($rows as $row) {
            $edId = (int) $row['editionId'];
            $siteCode = $row['currentCode'] ?? $row['homeCode'];
            if (!isset($map[$edId][$siteCode])) {
                $map[$edId][$siteCode] = ['available' => 0, 'total' => 0];
            }
            ++$map[$edId][$siteCode]['total'];
            if (CopyStatus::Available === $row['status']) {
                ++$map[$edId][$siteCode]['available'];
            }
        }

        return $map;
    }

    /**
     * Returns primary contributor names per edition id.
     *
     * @param list<Edition> $editions
     *
     * @return array<int, list<string>>
     */
    public function getAuthorsMap(array $editions): array
    {
        if ([] === $editions) {
            return [];
        }

        $rows = $this->getEntityManager()->createQueryBuilder()
            ->select('IDENTITY(c.edition) AS editionId, p.name AS name')
            ->from('App\Entity\Contribution', 'c')
            ->join('c.contributor', 'p')
            ->where('c.edition IN (:editions)')
            ->setParameter('editions', $editions)
            ->orderBy('c.position', 'ASC')
            ->getQuery()
            ->getArrayResult();

        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row['editionId']][] = (string) $row['name'];
        }

        return $map;
    }
}
