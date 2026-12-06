<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\OfferingCategory;
use App\Models\Concerns\BelongsToOrganization;
use Carbon\CarbonImmutable;
use Database\Factories\ZoneOfferingFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Offline money recorded by a zone (or organisation-wide) for one event day: offerings, seeds or other collections.
 *
 * These rows never settle through Paystack and are deliberately kept out of orders, so the payout ledger stays a
 * reconciliation of online ticket money only.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $event_id
 * @property int|null $subdivision_id
 * @property int|null $recorded_by
 * @property int|null $updated_by
 * @property CarbonImmutable $collection_date
 * @property string|null $program_day_label
 * @property OfferingCategory $category
 * @property string $amount
 * @property string $currency
 * @property string|null $notes
 * @property array<string, mixed>|null $metadata
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read int $amount_pesewas
 * @property-read Organization $organization
 * @property-read Event $event
 * @property-read Subdivision|null $subdivision
 * @property-read User|null $recorder
 * @property-read User|null $updater
 */
class ZoneOffering extends Model
{
    use BelongsToOrganization;
    /** @use HasFactory<ZoneOfferingFactory> */
    use HasFactory;

    protected static function newFactory(): ZoneOfferingFactory
    {
        return ZoneOfferingFactory::new();
    }

    protected $fillable = [
        'organization_id',
        'event_id',
        'subdivision_id',
        'recorded_by',
        'updated_by',
        'collection_date',
        'program_day_label',
        'category',
        'amount',
        'currency',
        'notes',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'collection_date' => 'date',
            'category' => OfferingCategory::class,
            'amount' => 'decimal:2',
            'metadata' => 'array',
        ];
    }

    /**
     * The amount in minor units, matching Order::gross_pesewas.
     *
     * @return Attribute<int, never>
     */
    protected function amountPesewas(): Attribute
    {
        return Attribute::get(fn(): int => (int) round((float) $this->amount * 100));
    }

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * @return BelongsTo<Subdivision, $this>
     */
    public function subdivision(): BelongsTo
    {
        return $this->belongsTo(Subdivision::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * @param Builder<self> $query
     */
    public function scopeForEvent(Builder $query, int $eventId): void
    {
        $query->where('event_id', $eventId);
    }

    /**
     * @param Builder<self> $query
     */
    public function scopeForZone(Builder $query, int $zoneId): void
    {
        $query->where('subdivision_id', $zoneId);
    }
}
