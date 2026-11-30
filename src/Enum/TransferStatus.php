<?php

declare(strict_types=1);

namespace App\Enum;

enum TransferStatus: string
{
    case Requested = 'requested';
    case InTransit = 'in_transit';
    case Received = 'received';
    case Cancelled = 'cancelled';
}