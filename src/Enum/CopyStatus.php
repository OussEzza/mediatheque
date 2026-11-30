<?php

declare(strict_types=1);

namespace App\Enum;

enum CopyStatus: string
{
    case Available = 'available';
    case OnLoan = 'on_loan';
    case OnHold = 'on_hold';       // set aside on the hold shelf for a reservation
    case InTransit = 'in_transit'; // moving between the two sites
    case Lost = 'lost';
    case Damaged = 'damaged';
    case Withdrawn = 'withdrawn';

    public function isCirculating(): bool
    {
        return match ($this) {
            self::Available, self::OnLoan, self::OnHold, self::InTransit => true,
            default => false,
        };
    }
}