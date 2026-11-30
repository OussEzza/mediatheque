<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\CopyStatus;
use App\Repository\CopyRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/** A physical item on a shelf. Its barcode is unique across the network. */
#[ORM\Entity(repositoryClass: CopyRepository::class)]
#[ORM\Table(name: 'copy')]
#[ORM\Index(columns: ['edition_id', 'status'], name: 'idx_copy_edition_status')]
#[UniqueEntity('barcode')]
class Copy
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'copies')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private ?Edition $edition = null;

    /** The site that owns the copy. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private ?Site $homeSite = null;

    /** Where the copy physically is (null while in transit or on loan outside the network). */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'RESTRICT')]
    private ?Site $currentSite = null;

    #[ORM\Column(length: 32, unique: true)]
    #[Assert\NotBlank, Assert\Length(max: 32)]
    private string $barcode = '';

    #[ORM\Column(enumType: CopyStatus::class, length: 12)]
    private CopyStatus $status = CopyStatus::Available;

    /** Optimistic lock: two concurrent updates of the same copy cannot both succeed. */
    #[ORM\Version, ORM\Column(type: 'integer')]
    private int $version = 1;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $conditionNote = null;

    public function getId(): ?int { return $this->id; }
    public function getEdition(): ?Edition { return $this->edition; }
    public function setEdition(?Edition $edition): static { $this->edition = $edition; return $this; }
    public function getHomeSite(): ?Site { return $this->homeSite; }
    public function setHomeSite(?Site $site): static { $this->homeSite = $site; return $this; }
    public function getCurrentSite(): ?Site { return $this->currentSite; }
    public function setCurrentSite(?Site $site): static { $this->currentSite = $site; return $this; }
    public function getBarcode(): string { return $this->barcode; }
    public function setBarcode(string $barcode): static { $this->barcode = $barcode; return $this; }
    public function getStatus(): CopyStatus { return $this->status; }
    public function setStatus(CopyStatus $status): static { $this->status = $status; return $this; }
    public function getVersion(): int { return $this->version; }
    public function getConditionNote(): ?string { return $this->conditionNote; }
    public function setConditionNote(?string $note): static { $this->conditionNote = $note; return $this; }
    public function __toString(): string { return $this->barcode; }
}