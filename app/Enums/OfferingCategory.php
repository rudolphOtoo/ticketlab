<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The kinds of offline money a zone records during an event. Ticket sales are never recorded here: they already
 * live in orders and settle through Paystack.
 */
enum OfferingCategory: string
{
    case Offering = 'offering';
    case Seed = 'seed';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Offering => 'Offering',
            self::Seed => 'Seed',
            self::Other => 'Other',
        };
    }

    public function pluralLabel(): string
    {
        return match ($this) {
            self::Offering => 'Offerings',
            self::Seed => 'Seeds',
            self::Other => 'Other collections',
        };
    }
}
