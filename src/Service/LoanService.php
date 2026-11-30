<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Copy;
use App\Entity\Fine;
use App\Entity\Loan;
use App\Entity\Reservation;
use App\Entity\Site;
use App\Entity\Transfer;
use App\Entity\User;
use App\Enum\CopyStatus;
use App\Enum\FineReason;
use App\Enum\ReservationStatus;
use App\Exception\BusinessRuleException;
use App\Repository\LoanRepository;
use App\Repository\ReservationRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final class LoanService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly TransactionRunner $tx,
        private readonly MemberEligibilityGuard $guard,
        private readonly LoanRepository $loans,
        private readonly ReservationRepository $reservations,
        private readonly ReservationService $reservationService,
    ) {
    }

    public function borrow(User $member, Copy $copy, Site $loanSite, ?\DateTimeImmutable $now = null): Loan
    {
        $now ??= new \DateTimeImmutable();

        return $this->tx->run(function () use ($member, $copy, $loanSite, $now): Loan {
            $this->em->lock($copy, LockMode::PESSIMISTIC_WRITE);
            $this->em->refresh($copy);

            $plan = $this->guard->assertEligible($member, $now);

            if ($this->loans->countOpenByMember($member) >= $plan->getMaxLoans()) {
                throw new BusinessRuleException(sprintf('Loan quota reached (%d max).', $plan->getMaxLoans()));
            }

            if (null !== $this->loans->findOpenByCopy($copy)) {
                throw new BusinessRuleException('This copy already has an open loan.');
            }

            if (CopyStatus::Available === $copy->getStatus()) {
                if ($copy->getCurrentSite()?->getId() !== $loanSite->getId()) {
                    throw new BusinessRuleException('Copy is not located at this site.');
                }
            } elseif (CopyStatus::OnHold === $copy->getStatus()) {
                $ready = $this->reservations->findReadyForCopy($copy);
                if (null === $ready || $ready->getMember()->getId() !== $member->getId() || $ready->getPickupSite()->getId() !== $loanSite->getId()) {
                    throw new BusinessRuleException('This copy is held on reservation for another member.');
                }
                if (null !== $ready->getHoldExpiresAt() && $ready->getHoldExpiresAt() < $now) {
                    throw new BusinessRuleException('This reservation hold has expired.');
                }
                $ready->finish(ReservationStatus::Fulfilled);
            } else {
                throw new BusinessRuleException(sprintf('Copy cannot be borrowed (status: %s).', $copy->getStatus()->value));
            }

            $dueAt = $now->modify(sprintf('+%d days', $plan->getLoanDays()));
            $copy->setStatus(CopyStatus::OnLoan)->setCurrentSite(null);
            $loan = new Loan($copy, $member, $loanSite, $now, $dueAt);
            $this->em->persist($loan);

            return $loan;
        });
    }

    /**
     * @return array{loan: Loan, lateFine: ?Fine, damageFine: ?Fine, reservation: ?Reservation, transfer: ?Transfer}
     */
    public function returnCopy(
        Loan $loan,
        Site $returnSite,
        bool $damaged = false,
        int $damageFineCents = 0,
        ?string $damageNote = null,
        ?\DateTimeImmutable $now = null,
    ): array {
        $now ??= new \DateTimeImmutable();

        if ($damageFineCents < 0) {
            throw new BusinessRuleException('Damage fine amount cannot be negative.');
        }

        return $this->tx->run(function () use ($loan, $returnSite, $damaged, $damageFineCents, $damageNote, $now): array {
            $copy = $loan->getCopy();
            $this->em->lock($copy, LockMode::PESSIMISTIC_WRITE);
            $this->em->refresh($loan);

            if (!$loan->isOpen()) {
                throw new BusinessRuleException('This loan is already closed.');
            }

            $loan->close($now, $returnSite);
            $member = $loan->getMember();

            $lateFine = null;
            $daysLate = $loan->daysLate($now);
            if ($daysLate > 0) {
                $dailyFee = $member->getPlan()?->getLateFeePerDayCents() ?? 50;
                $lateAmount = $daysLate * $dailyFee;
                if ($lateAmount > 0) {
                    $lateFine = new Fine($member, $loan, FineReason::Late, $lateAmount, $now);
                    $this->em->persist($lateFine);
                }
            }

            $damageFine = null;
            if ($damaged) {
                $copy->setStatus(CopyStatus::Damaged)
                    ->setCurrentSite($returnSite)
                    ->setConditionNote($damageNote);

                if ($damageFineCents > 0) {
                    $damageFine = new Fine($member, $loan, FineReason::Damaged, $damageFineCents, $now);
                    $this->em->persist($damageFine);
                }

                return [
                    'loan' => $loan,
                    'lateFine' => $lateFine,
                    'damageFine' => $damageFine,
                    'reservation' => null,
                    'transfer' => null,
                ];
            }

            $allocation = $this->reservationService->allocateCopy($copy, $returnSite, $now);

            return [
                'loan' => $loan,
                'lateFine' => $lateFine,
                'damageFine' => null,
                'reservation' => $allocation['reservation'],
                'transfer' => $allocation['transfer'],
            ];
        });
    }

    public function renew(Loan $loan, ?\DateTimeImmutable $now = null): Loan
    {
        $now ??= new \DateTimeImmutable();

        return $this->tx->run(function () use ($loan, $now): Loan {
            $this->em->refresh($loan);

            if (!$loan->isOpen()) {
                throw new BusinessRuleException('Closed loans cannot be renewed.');
            }

            if ($loan->isOverdue($now)) {
                throw new BusinessRuleException('Overdue loans cannot be renewed.');
            }

            $member = $loan->getMember();
            $plan = $this->guard->assertEligible($member, $now);

            if ($loan->getRenewalCount() >= $plan->getMaxRenewals()) {
                throw new BusinessRuleException(sprintf('Renewal limit reached (%d max).', $plan->getMaxRenewals()));
            }

            if ($this->reservations->hasWaitingQueue($loan->getCopy()->getEdition())) {
                throw new BusinessRuleException('Cannot renew: another member is waiting for this edition.');
            }

            $loan->renew($loan->getDueAt()->modify(sprintf('+%d days', $plan->getLoanDays())));

            return $loan;
        });
    }

    public function declareLost(Loan $loan, ?\DateTimeImmutable $now = null): Fine
    {
        $now ??= new \DateTimeImmutable();

        return $this->tx->run(function () use ($loan, $now): Fine {
            $copy = $loan->getCopy();
            $this->em->lock($copy, LockMode::PESSIMISTIC_WRITE);
            $this->em->refresh($loan);

            if (!$loan->isOpen()) {
                throw new BusinessRuleException('Only open loans can be declared lost.');
            }

            $loan->closeAsLost($now);
            $copy->setStatus(CopyStatus::Lost)->setCurrentSite(null);

            $replacementCents = $copy->getEdition()->getReplacementPriceCents();
            $fine = new Fine($loan->getMember(), $loan, FineReason::Lost, $replacementCents, $now);
            $this->em->persist($fine);

            return $fine;
        });
    }
}
