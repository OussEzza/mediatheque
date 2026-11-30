<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\MembershipPlan;
use App\Entity\User;
use App\Exception\BusinessRuleException;
use App\Repository\FineRepository;

/** Shared validation of a member's eligibility to borrow, renew, or reserve. */
final class MemberEligibilityGuard
{
    public function __construct(private readonly FineRepository $fines)
    {
    }

    public function assertEligible(User $member, \DateTimeImmutable $now): MembershipPlan
    {
        if (!$member->isActive()) {
            throw new BusinessRuleException('Member account is deactivated.');
        }

        $plan = $member->getPlan();
        if (null === $plan) {
            throw new BusinessRuleException('Member does not have an active membership plan.');
        }

        $expiresAt = $member->getMembershipExpiresAt();
        if (null === $expiresAt || $expiresAt < $now->setTime(0, 0)) {
            throw new BusinessRuleException('Membership has expired.');
        }

        if ($this->fines->countUnpaidByMember($member) > 0) {
            throw new BusinessRuleException('Member has unpaid fines.');
        }

        return $plan;
    }
}
