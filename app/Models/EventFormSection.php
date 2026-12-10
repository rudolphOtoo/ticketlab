<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Carbon\CarbonImmutable;
use Database\Factories\EventFormSectionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $event_id
 * @property string $title
 * @property string|null $description
 * @property int $sort_order
 * @property bool $is_active
 * @property bool $applies_to_all_ticket_types
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Event $event
 * @property-read \Illuminate\Database\Eloquent\Collection<int, EventFormField> $fields
 * @property-read \Illuminate\Database\Eloquent\Collection<int, TicketType> $ticketTypes
 */
class EventFormSection extends Model
{
    use BelongsToOrganization;
    /** @use HasFactory<EventFormSectionFactory> */
    use HasFactory;

    protected static function newFactory(): EventFormSectionFactory
    {
        return EventFormSectionFactory::new();
    }

    protected $fillable = [
        'organization_id',
        'event_id',
        'title',
        'description',
        'sort_order',
        'is_active',
        'applies_to_all_ticket_types',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_active' => 'boolean',
            'applies_to_all_ticket_types' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * @return HasMany<EventFormField, $this>
     */
    public function fields(): HasMany
    {
        return $this->hasMany(EventFormField::class)->orderBy('sort_order');
    }

    /**
     * @return BelongsToMany<TicketType, $this>
     */
    public function ticketTypes(): BelongsToMany
    {
        return $this->belongsToMany(TicketType::class, 'event_form_section_ticket_type');
    }

    public function appliesToTicketType(?int $ticketTypeId): bool
    {
        if ($this->applies_to_all_ticket_types) {
            return true;
        }

        if ($ticketTypeId === null) {
            return false;
        }

        if ($this->relationLoaded('ticketTypes')) {
            return $this->ticketTypes->contains(static fn(TicketType $type): bool => $type->id === $ticketTypeId);
        }

        return $this->ticketTypes()->whereKey($ticketTypeId)->exists();
    }
}
