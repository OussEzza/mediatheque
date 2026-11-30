<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\ContributorRole;
use Doctrine\ORM\Mapping as ORM;

/** Links a contributor to an edition with a role (author, translator, illustrator...). */
#[ORM\Entity]
#[ORM\Table(name: 'contribution')]
#[ORM\UniqueConstraint(name: 'uniq_contribution', columns: ['edition_id', 'contributor_id', 'role'])]
class Contribution
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'contributions')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Edition $edition = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private ?Contributor $contributor = null;

    #[ORM\Column(enumType: ContributorRole::class, length: 12)]
    private ContributorRole $role = ContributorRole::Author;

    /** Display order (first author first). */
    #[ORM\Column(type: 'smallint', options: ['default' => 0])]
    private int $position = 0;

    public function getId(): ?int { return $this->id; }
    public function getEdition(): ?Edition { return $this->edition; }
    public function setEdition(?Edition $edition): static { $this->edition = $edition; return $this; }
    public function getContributor(): ?Contributor { return $this->contributor; }
    public function setContributor(?Contributor $contributor): static { $this->contributor = $contributor; return $this; }
    public function getRole(): ContributorRole { return $this->role; }
    public function setRole(ContributorRole $role): static { $this->role = $role; return $this; }
    public function getPosition(): int { return $this->position; }
    public function setPosition(int $position): static { $this->position = $position; return $this; }
}