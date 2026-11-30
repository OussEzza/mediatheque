<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\FineReason;
use App\Repository\FineRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** A penalty owed by a member. Amount is a snapshot in cents (later plan changes do not alter it). */
#[ORM\Entity(repositoryClass: FineRepository::class)]
#[ORM\Table(name: 'fine')]
#[ORM\Index(columns: ['member_id', 'paid_at'], name: 'idx_fine_member_paid')]
class Fine
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private User $member;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Loan $loan;

    #[ORM\Column(enumType: FineReason::class, length: 10)]
    private FineReason $reason;

    #[ORM\Column(type: 'integer')]
    private int $amountCents;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $paidAt = null;

    public function __construct(User $member, ?Loan $loan, FineReason $reason, int $amountCents, ?\DateTimeImmutable $createdAt = null)
    {
        $this->member = $member;
        $this->loan = $loan;
        $this->reason = $reason;
        $this->amountCents = $amountCents;
        $this->createdAt = $createdAt ?? new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getMember(): User { return $this->member; }
    public function getLoan(): ?Loan { return $this->loan; }
    public function getReason(): FineReason { return $this->reason; }
    public function getAmountCents(): int { return $this->amountCents; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getPaidAt(): ?\DateTimeImmutable { return $this->paidAt; }
    public function isPaid(): bool { return null !== $this->paidAt; }
    public function markPaid(\DateTimeImmutable $at): void { $this->paidAt = $at; }
}