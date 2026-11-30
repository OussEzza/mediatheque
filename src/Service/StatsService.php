<?php

declare(strict_types=1);

namespace App\Service;

use App\Enum\CopyStatus;
use App\Enum\MediaType;
use App\Enum\ReservationStatus;
use App\Enum\TransferStatus;
use Doctrine\DBAL\Connection;

/** Read-only aggregate queries for the librarian statistics dashboard. */
final class StatsService
{
    private const CIRCULATING = [
        CopyStatus::Available->value,
        CopyStatus::OnLoan->value,
        CopyStatus::OnHold->value,
        CopyStatus::InTransit->value,
    ];

    public function __construct(private readonly Connection $db)
    {
    }

    /** @return array<string, mixed> */
    public function getSummary(): array
    {
        $circulatingList = implode("','", self::CIRCULATING);

        $totalLoans = (int) $this->db->fetchOne('SELECT COUNT(*) FROM loan');
        $circulatingCopies = (int) $this->db->fetchOne("SELECT COUNT(*) FROM copy WHERE status IN ('$circulatingList')");
        $overallRotation = $circulatingCopies > 0 ? round($totalLoans / $circulatingCopies, 2) : 0.0;

        $openLoans = (int) $this->db->fetchOne('SELECT COUNT(*) FROM loan WHERE returned_at IS NULL');
        $overdueLoans = (int) $this->db->fetchOne('SELECT COUNT(*) FROM loan WHERE returned_at IS NULL AND due_at < NOW()');
        $activeReservations = (int) $this->db->fetchOne(
            'SELECT COUNT(*) FROM reservation WHERE status IN (?, ?)',
            [ReservationStatus::Waiting->value, ReservationStatus::Ready->value]
        );
        $pendingTransfers = (int) $this->db->fetchOne(
            'SELECT COUNT(*) FROM transfer WHERE status IN (?, ?)',
            [TransferStatus::Requested->value, TransferStatus::InTransit->value]
        );
        $unpaidFinesCents = (int) $this->db->fetchOne('SELECT COALESCE(SUM(amount_cents), 0) FROM fine WHERE paid_at IS NULL');

        // Rotation by media type
        $loansByTypeRows = $this->db->fetchAllAssociative(
            'SELECT e.media_type, COUNT(l.id) AS cnt FROM loan l JOIN copy c ON c.id = l.copy_id JOIN edition e ON e.id = c.edition_id GROUP BY e.media_type'
        );
        $loansByType = array_column($loansByTypeRows, 'cnt', 'media_type');

        $copiesByTypeRows = $this->db->fetchAllAssociative(
            "SELECT e.media_type, COUNT(c.id) AS cnt FROM copy c JOIN edition e ON e.id = c.edition_id WHERE c.status IN ('$circulatingList') GROUP BY e.media_type"
        );
        $copiesByType = array_column($copiesByTypeRows, 'cnt', 'media_type');

        $rotationByType = [];
        foreach (MediaType::cases() as $type) {
            $l = (int) ($loansByType[$type->value] ?? 0);
            $c = (int) ($copiesByType[$type->value] ?? 0);
            $rotationByType[] = [
                'type' => $type->value,
                'loans' => $l,
                'copies' => $c,
                'rotation' => $c > 0 ? round($l / $c, 2) : 0.0,
            ];
        }

        // Rotation by site
        $siteRows = $this->db->fetchAllAssociative(
            "SELECT s.id, s.code, s.name,
                (SELECT COUNT(*) FROM loan l WHERE l.loan_site_id = s.id) AS loans,
                (SELECT COUNT(*) FROM copy c WHERE c.home_site_id = s.id AND c.status IN ('$circulatingList')) AS copies
             FROM site s ORDER BY s.code ASC"
        );
        $rotationBySite = array_map(static function (array $r): array {
            $l = (int) $r['loans'];
            $c = (int) $r['copies'];

            return [
                'code' => $r['code'],
                'name' => $r['name'],
                'loans' => $l,
                'copies' => $c,
                'rotation' => $c > 0 ? round($l / $c, 2) : 0.0,
            ];
        }, $siteRows);

        // Top 15 most borrowed editions
        $mostBorrowed = $this->db->fetchAllAssociative(
            'SELECT e.id, e.title, e.media_type, COUNT(l.id) AS loan_count
             FROM edition e
             JOIN copy c ON c.edition_id = e.id
             JOIN loan l ON l.copy_id = c.id
             GROUP BY e.id, e.title, e.media_type
             ORDER BY loan_count DESC, e.title ASC
             LIMIT 15'
        );

        // Editions never borrowed
        $neverBorrowedCount = (int) $this->db->fetchOne(
            'SELECT COUNT(*) FROM edition e WHERE NOT EXISTS (
                SELECT 1 FROM copy c JOIN loan l ON l.copy_id = c.id WHERE c.edition_id = e.id
            )'
        );
        $neverBorrowed = $this->db->fetchAllAssociative(
            'SELECT e.id, e.title, e.media_type, COUNT(c.id) AS copy_count
             FROM edition e
             LEFT JOIN copy c ON c.edition_id = e.id
             WHERE NOT EXISTS (
                 SELECT 1 FROM copy c2 JOIN loan l ON l.copy_id = c2.id WHERE c2.edition_id = e.id
             )
             GROUP BY e.id, e.title, e.media_type
             ORDER BY e.title ASC
             LIMIT 50'
        );

        // Monthly loan volume (last 6 months)
        $since = (new \DateTimeImmutable('first day of -5 months 00:00:00'))->format('Y-m-d H:i:s');
        $monthlyRows = $this->db->fetchAllAssociative(
            "SELECT DATE_FORMAT(loaned_at, '%Y-%m') AS ym, COUNT(*) AS cnt
             FROM loan WHERE loaned_at >= ?
             GROUP BY ym ORDER BY ym ASC",
            [$since]
        );
        $monthlyMap = array_column($monthlyRows, 'cnt', 'ym');
        $monthlyLoans = [];
        for ($i = 5; $i >= 0; --$i) {
            $ym = (new \DateTimeImmutable("first day of -$i months"))->format('Y-m');
            $monthlyLoans[] = ['month' => $ym, 'count' => (int) ($monthlyMap[$ym] ?? 0)];
        }
        $maxMonthly = max(1, ...array_column($monthlyLoans, 'count'));

        return [
            'totalLoans' => $totalLoans,
            'circulatingCopies' => $circulatingCopies,
            'overallRotation' => $overallRotation,
            'openLoans' => $openLoans,
            'overdueLoans' => $overdueLoans,
            'activeReservations' => $activeReservations,
            'pendingTransfers' => $pendingTransfers,
            'unpaidFinesMad' => $unpaidFinesCents / 100,
            'rotationByType' => $rotationByType,
            'rotationBySite' => $rotationBySite,
            'mostBorrowed' => $mostBorrowed,
            'neverBorrowedCount' => $neverBorrowedCount,
            'neverBorrowed' => $neverBorrowed,
            'monthlyLoans' => $monthlyLoans,
            'maxMonthly' => $maxMonthly,
        ];
    }
}
