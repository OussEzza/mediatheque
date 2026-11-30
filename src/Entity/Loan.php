<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\LoanRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A loan of one copy to one member.
 *
 * Integrity: `activeCopyId` equals the copy id while the loan is open and NULL once returned.
 * Its UNIQUE index guarantees at the database level that a copy has at most one open loan
 * (MySQL has no partial unique indexes).
 */
#[ORM\Entity(repositoryClass: LoanRepository::class)]
#[ORM\Table(name: 'loan')]
#[ORM\Index(columns: ['member_id', 'returned_at'], name: 'idx_loan_member_returned')]
#[ORM\Index(columns: ['due_at'], name: 'idx_loan_due')]
#[ORM\UniqueConstraint(name: 'uniq_loan_active_copy', columns: ['active_copy_id'])]
class Loan
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private Copy $copy;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private User $member;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private Site $loanSite;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'RESTRICT')]
    private ?Site $returnSite = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $loanedAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $dueAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $returnedAt = null;

    #[ORM\Column(type: 'smallint', options: ['default' => 0])]
    private int $renewalCount = 0;

    #[ORM\Column(type: 'integer', nullable: true)]
    private ?int $activeCopyId = null;

    public function __construct(Copy $copy, User $member, Site $loanSite, \DateTimeImmutable $loanedAt, \DateTimeImmutable $dueAt)
    {
        $this->copy = $copy;
        $this->member = $member;
        $this->loanSite = $loanSite;
        $this->loanedAt = $loanedAt;
        $this->dueAt = $dueAt;
        $this->activeCopyId = $copy->getId();
    }

    public function getId(): ?int { return $this->id; }
    public function getCopy(): Copy { return $this->copy; }
    public function getMember(): User { return $this->member; }
    public function getLoanSite(): Site { return $this->loanSite; }
    public function getReturnSite(): ?Site { return $this->returnSite; }
    public function getLoanedAt(): \DateTimeImmutable { return $this->loanedAt; }
    public function getDueAt(): \DateTimeImmutable { return $this->dueAt; }
    public function getReturnedAt(): ?\DateTimeImmutable { return $this->returnedAt; }
    public function getRenewalCount(): int { return $this->renewalCount; }
    public function isOpen(): bool { return null === $this->returnedAt; }

    public function isOverdue(\DateTimeImmutable $now): bool
    {
        return $this->isOpen() && $now > $this->dueAt;
    }

    /** Whole days late at the given moment (0 if on time). */
    public function daysLate(\DateTimeImmutable $at): int
    {
        $end = $this->returnedAt ?? $at;
        if ($end <= $this->dueAt) {
            return 0;
        }

        return (int) ceil(($end->getTimestamp() - $this->dueAt->getTimestamp()) / 86400);
    }

    public function renew(\DateTimeImmutable $newDueAt): void
    {
        $this->dueAt = $newDueAt;
        ++$this->renewalCount;
    }

    public function close(\DateTimeImmutable $returnedAt, Site $returnSite): void
    {
        $this->returnedAt = $returnedAt;
        $this->returnSite = $returnSite;
        $this->activeCopyId = null;
    }

    /** Close a loan whose copy was declared lost (no return site). */
    public function closeAsLost(\DateTimeImmutable $at): void
    {
        $this->returnedAt = $at;
        $this->activeCopyId = null;
    }

    /** Used by fixtures to rebuild history; the unique key must be recomputed after the copy is persisted. */
    public function syncActiveCopyId(): void
    {
        $this->activeCopyId = $this->isOpen() ? $this->copy->getId() : null;
    }
}