<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\ReservationStatus;
use App\Repository\ReservationRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A member's place in the queue for an edition (first come, first served).
 *
 * Integrity: `activeEditionId` equals the edition id while the reservation is active (waiting/ready)
 * and NULL otherwise; the UNIQUE (active_edition_id, member_id) index forbids duplicate active reservations.
 */
#[ORM\Entity(repositoryClass: ReservationRepository::class)]
#[ORM\Table(name: 'reservation')]
#[ORM\Index(columns: ['edition_id', 'status', 'created_at'], name: 'idx_reservation_queue')]
#[ORM\UniqueConstraint(name: 'uniq_reservation_active', columns: ['active_edition_id', 'member_id'])]
class Reservation
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private Edition $edition;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private User $member;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private Site $pickupSite;

    #[ORM\Column(enumType: ReservationStatus::class, length: 10)]
    private ReservationStatus $status = ReservationStatus::Waiting;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    /** The copy set aside once the reservation is ready. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Copy $heldCopy = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $readyAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $holdExpiresAt = null;

    #[ORM\Column(type: 'integer', nullable: true)]
    private ?int $activeEditionId = null;

    public function __construct(Edition $edition, User $member, Site $pickupSite, ?\DateTimeImmutable $createdAt = null)
    {
        $this->edition = $edition;
        $this->member = $member;
        $this->pickupSite = $pickupSite;
        $this->createdAt = $createdAt ?? new \DateTimeImmutable();
        $this->activeEditionId = $edition->getId();
    }

    public function getId(): ?int { return $this->id; }
    public function getEdition(): Edition { return $this->edition; }
    public function getMember(): User { return $this->member; }
    public function getPickupSite(): Site { return $this->pickupSite; }
    public function getStatus(): ReservationStatus { return $this->status; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getHeldCopy(): ?Copy { return $this->heldCopy; }
    public function getReadyAt(): ?\DateTimeImmutable { return $this->readyAt; }
    public function getHoldExpiresAt(): ?\DateTimeImmutable { return $this->holdExpiresAt; }

    public function markReady(Copy $copy, \DateTimeImmutable $now, \DateTimeImmutable $expiresAt): void
    {
        $this->status = ReservationStatus::Ready;
        $this->heldCopy = $copy;
        $this->readyAt = $now;
        $this->holdExpiresAt = $expiresAt;
    }

    /** Back to the queue (keeps its original position because createdAt is unchanged). */
    public function backToQueue(): void
    {
        $this->status = ReservationStatus::Waiting;
        $this->heldCopy = null;
        $this->readyAt = null;
        $this->holdExpiresAt = null;
    }

    public function finish(ReservationStatus $final): void
    {
        $this->status = $final;
        $this->activeEditionId = null;
    }

    public function syncActiveEditionId(): void
    {
        $this->activeEditionId = $this->status->isActive() ? $this->edition->getId() : null;
    }
}