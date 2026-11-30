<?php

declare(strict_types=1);

namespace App\Enum;

enum FineReason: string
{
    case Late = 'late';
    case Lost = 'lost';
    case Damaged = 'damaged';
}