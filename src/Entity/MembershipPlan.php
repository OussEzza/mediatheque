<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/** Subscription plan: drives loan quotas, loan length, renewals and late fees. Money is stored in cents. */
#[ORM\Entity]
#[ORM\Table(name: 'membership_plan')]
#[UniqueEntity('name')]
class MembershipPlan
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 60, unique: true)]
    #[Assert\NotBlank]
    private string $name = '';

    #[ORM\Column(type: 'smallint')]
    #[Assert\Positive]
    private int $maxLoans = 3;

    #[ORM\Column(type: 'smallint')]
    #[Assert\Positive]
    private int $loanDays = 21;

    #[ORM\Column(type: 'smallint')]
    #[Assert\PositiveOrZero]
    private int $maxRenewals = 1;

    #[ORM\Column(type: 'smallint')]
    #[Assert\PositiveOrZero]
    private int $maxReservations = 2;

    /** Late fee per overdue day, in cents (50 = 0.50 MAD). */
    #[ORM\Column(type: 'integer')]
    #[Assert\PositiveOrZero]
    private int $lateFeePerDayCents = 50;

    #[ORM\Column(type: 'integer')]
    #[Assert\PositiveOrZero]
    private int $yearlyPriceCents = 0;

    public function getId(): ?int { return $this->id; }
    public function getName(): string { return $this->name; }
    public function setName(string $name): static { $this->name = $name; return $this; }
    public function getMaxLoans(): int { return $this->maxLoans; }
    public function setMaxLoans(int $v): static { $this->maxLoans = $v; return $this; }
    public function getLoanDays(): int { return $this->loanDays; }
    public function setLoanDays(int $v): static { $this->loanDays = $v; return $this; }
    public function getMaxRenewals(): int { return $this->maxRenewals; }
    public function setMaxRenewals(int $v): static { $this->maxRenewals = $v; return $this; }
    public function getMaxReservations(): int { return $this->maxReservations; }
    public function setMaxReservations(int $v): static { $this->maxReservations = $v; return $this; }
    public function getLateFeePerDayCents(): int { return $this->lateFeePerDayCents; }
    public function setLateFeePerDayCents(int $v): static { $this->lateFeePerDayCents = $v; return $this; }
    public function getYearlyPriceCents(): int { return $this->yearlyPriceCents; }
    public function setYearlyPriceCents(int $v): static { $this->yearlyPriceCents = $v; return $this; }
    public function __toString(): string { return $this->name; }
}