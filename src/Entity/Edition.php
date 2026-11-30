<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\MediaType;
use App\Repository\EditionRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/** A published edition of a work (publisher, ISBN, language, media type). */
#[ORM\Entity(repositoryClass: EditionRepository::class)]
#[ORM\Table(name: 'edition')]
#[ORM\Index(columns: ['title'], name: 'idx_edition_title')]
#[UniqueEntity('isbn')]
class Edition
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'editions')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private ?Work $work = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank, Assert\Length(max: 255)]
    private string $title = '';

    #[ORM\Column(length: 13, unique: true, nullable: true)]
    #[Assert\Regex(pattern: '/^(\d{10}|\d{13})$/', message: 'ISBN must be 10 or 13 digits (no dashes).')]
    private ?string $isbn = null;

    #[ORM\Column(length: 160, nullable: true)]
    private ?string $publisher = null;

    #[ORM\Column(type: 'smallint', nullable: true)]
    #[Assert\Range(min: 1400, max: 2100)]
    private ?int $publicationYear = null;

    #[ORM\Column(length: 5)]
    #[Assert\NotBlank]
    private string $language = 'fr';

    #[ORM\Column(enumType: MediaType::class, length: 10)]
    private MediaType $mediaType = MediaType::Book;

    #[ORM\Column(length: 500, nullable: true)]
    #[Assert\Url(requireTld: false)]
    private ?string $coverUrl = null;

    /** Fine charged when a copy is lost (cents). */
    #[ORM\Column(type: 'integer', options: ['default' => 0])]
    #[Assert\PositiveOrZero]
    private int $replacementPriceCents = 0;

    /** @var Collection<int, Copy> */
    #[ORM\OneToMany(targetEntity: Copy::class, mappedBy: 'edition')]
    private Collection $copies;

    /** @var Collection<int, Contribution> */
    #[ORM\OneToMany(targetEntity: Contribution::class, mappedBy: 'edition', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => 'ASC'])]
    private Collection $contributions;

    public function __construct()
    {
        $this->copies = new ArrayCollection();
        $this->contributions = new ArrayCollection();
    }

    public function getId(): ?int { return $this->id; }
    public function getWork(): ?Work { return $this->work; }
    public function setWork(?Work $work): static { $this->work = $work; return $this; }
    public function getTitle(): string { return $this->title; }
    public function setTitle(string $title): static { $this->title = $title; return $this; }
    public function getIsbn(): ?string { return $this->isbn; }
    public function setIsbn(?string $isbn): static { $this->isbn = ('' === $isbn) ? null : $isbn; return $this; }
    public function getPublisher(): ?string { return $this->publisher; }
    public function setPublisher(?string $publisher): static { $this->publisher = $publisher; return $this; }
    public function getPublicationYear(): ?int { return $this->publicationYear; }
    public function setPublicationYear(?int $year): static { $this->publicationYear = $year; return $this; }
    public function getLanguage(): string { return $this->language; }
    public function setLanguage(string $language): static { $this->language = $language; return $this; }
    public function getMediaType(): MediaType { return $this->mediaType; }
    public function setMediaType(MediaType $mediaType): static { $this->mediaType = $mediaType; return $this; }
    public function getCoverUrl(): ?string { return $this->coverUrl; }
    public function setCoverUrl(?string $coverUrl): static { $this->coverUrl = $coverUrl; return $this; }
    public function getReplacementPriceCents(): int { return $this->replacementPriceCents; }
    public function setReplacementPriceCents(int $cents): static { $this->replacementPriceCents = $cents; return $this; }
    /** @return Collection<int, Copy> */
    public function getCopies(): Collection { return $this->copies; }
    /** @return Collection<int, Contribution> */
    public function getContributions(): Collection { return $this->contributions; }

    public function addContribution(Contribution $contribution): static
    {
        if (!$this->contributions->contains($contribution)) {
            $this->contributions->add($contribution);
            $contribution->setEdition($this);
        }

        return $this;
    }

    public function removeContribution(Contribution $contribution): static
    {
        $this->contributions->removeElement($contribution);

        return $this;
    }

    public function __toString(): string { return $this->title; }
}