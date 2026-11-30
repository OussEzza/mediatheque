<?php

declare(strict_types=1);

namespace App\Enum;

enum ReservationStatus: string
{
    case Waiting = 'waiting';     // in the queue
    case Ready = 'ready';         // a copy is set aside, waiting for pick-up
    case Fulfilled = 'fulfilled'; // turned into a loan
    case Cancelled = 'cancelled';
    case Expired = 'expired';     // not picked up in time

    public function isActive(): bool
    {
        return self::Waiting === $this || self::Ready === $this;
    }
}