<?php

declare(strict_types=1);

namespace App\Enums;

enum DonationStatus: string
{
    case Pending = 'pending';
    case Paid = 'paid';
    case Failed = 'failed';

    public function isPaid(): bool
    {
        return $this === self::Paid;
    }
}
