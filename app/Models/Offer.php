<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Offer extends Model
{
    protected $fillable = [
        'organization_id',
        'event_id',
        'code',
        'name',
        'type',
        'value',
        'max_uses',
        'max_uses_per_user',
        'uses_count',
        'starts_at',
        'ends_at',
        'min_order_value_pesewas',
        'applicable_ticket_type_ids',
        'makes_free',
        'is_active',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'value' => 'decimal:2',
            'max_uses' => 'integer',
            'max_uses_per_user' => 'integer',
            'uses_count' => 'integer',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'min_order_value_pesewas' => 'integer',
            'applicable_ticket_type_ids' => 'array',
            'makes_free' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /** @return HasMany<OfferRedemption, $this> */
    public function redemptions(): HasMany
    {
        return $this->hasMany(OfferRedemption::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * The ticket types this offer applies to, as integers. An empty list means every ticket type.
     *
     * @return list<int>
     */
    public function applicableTicketTypeIdList(): array
    {
        $ids = $this->getAttribute('applicable_ticket_type_ids');

        if (!is_array($ids)) {
            return [];
        }

        return array_values(array_map(static fn(mixed $id): int => (int) $id, $ids));
    }

    public function isCurrentlyValid(): bool
    {
        if (!$this->is_active) {
            return false;
        }

        $now = now();

        if ($this->starts_at !== null && $now->lt($this->starts_at)) {
            return false;
        }

        if ($this->ends_at !== null && $now->gt($this->ends_at)) {
            return false;
        }

        if ($this->max_uses !== null && $this->uses_count >= $this->max_uses) {
            return false;
        }

        return true;
    }
}
