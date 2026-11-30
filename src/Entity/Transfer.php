<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\TransferStatus;
use App\Repository\TransferRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Movement of a copy from one site to the other (e.g. to serve a reservation). */
#[ORM\Entity(repositoryClass: TransferRepository::class)]
#[ORM\Table(name: 'transfer')]
#[ORM\Index(columns: ['status'], name: 'idx_transfer_status')]
class Transfer
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private Copy $copy;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private Site $fromSite;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private Site $toSite;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Reservation $reservation;

    #[ORM\Column(enumType: TransferStatus::class, length: 10)]
    private TransferStatus $status = TransferStatus::Requested;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $requestedAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $shippedAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $receivedAt = null;

    public function __construct(Copy $copy, Site $fromSite, Site $toSite, ?Reservation $reservation = null, ?\DateTimeImmutable $requestedAt = null)
    {
        $this->copy = $copy;
        $this->fromSite = $fromSite;
        $this->toSite = $toSite;
        $this->reservation = $reservation;
        $this->requestedAt = $requestedAt ?? new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getCopy(): Copy { return $this->copy; }
    public function getFromSite(): Site { return $this->fromSite; }
    public function getToSite(): Site { return $this->toSite; }
    public function getReservation(): ?Reservation { return $this->reservation; }
    public function getStatus(): TransferStatus { return $this->status; }
    public function getRequestedAt(): \DateTimeImmutable { return $this->requestedAt; }
    public function getShippedAt(): ?\DateTimeImmutable { return $this->shippedAt; }
    public function getReceivedAt(): ?\DateTimeImmutable { return $this->receivedAt; }

    public function ship(\DateTimeImmutable $at): void { $this->status = TransferStatus::InTransit; $this->shippedAt = $at; }
    public function receive(\DateTimeImmutable $at): void { $this->status = TransferStatus::Received; $this->receivedAt = $at; }
    public function cancel(): void { $this->status = TransferStatus::Cancelled; }
    public function detachReservation(): void { $this->reservation = null; }
}