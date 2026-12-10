<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Carbon\CarbonImmutable;
use Database\Factories\EventFormFieldFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $event_id
 * @property int|null $event_form_section_id
 * @property string $field_key
 * @property string $label
 * @property string $input_type
 * @property string $scope
 * @property string|null $placeholder
 * @property list<string>|null $options
 * @property list<string>|null $validation_rules
 * @property bool $is_required
 * @property int $sort_order
 * @property bool $is_active
 * @property bool $applies_to_all_ticket_types
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Organization $organization
 * @property-read Event $event
 * @property-read EventFormSection|null $section
 * @property-read \Illuminate\Database\Eloquent\Collection<int, TicketType> $ticketTypes
 */
class EventFormField extends Model
{
    use BelongsToOrganization;
    /** @use HasFactory<EventFormFieldFactory> */
    use HasFactory;

    /** @var list<string> */
    public const array INPUT_TYPES = [
        'text',
        'textarea',
        'select',
        'radio',
        'checkbox',
        'number',
        'email',
        'phone',
        'date',
    ];

    /** @var list<string> */
    public const array OPTION_TYPES = ['select', 'radio', 'checkbox'];

    /** @var list<string> */
    public const array SCOPES = ['order', 'attendee'];

    protected static function newFactory(): EventFormFieldFactory
    {
        return EventFormFieldFactory::new();
    }

    protected $fillable = [
        'organization_id',
        'event_id',
        'event_form_section_id',
        'field_key',
        'label',
        'input_type',
        'field_type',
        'scope',
        'placeholder',
        'options',
        'validation_rules',
        'is_required',
        'sort_order',
        'is_active',
        'applies_to_all_ticket_types',
    ];

    protected function casts(): array
    {
        return [
            'options' => 'array',
            'validation_rules' => 'array',
            'is_required' => 'boolean',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
            'applies_to_all_ticket_types' => 'boolean',
        ];
    }

    public function getFieldTypeAttribute(): ?string
    {
        return $this->attributes['input_type'] ?? null;
    }

    public function setFieldTypeAttribute(?string $value): void
    {
        $this->attributes['input_type'] = $value;
    }

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * @return BelongsTo<EventFormSection, $this>
     */
    public function section(): BelongsTo
    {
        return $this->belongsTo(EventFormSection::class, 'event_form_section_id');
    }

    /**
     * @return BelongsToMany<TicketType, $this>
     */
    public function ticketTypes(): BelongsToMany
    {
        return $this->belongsToMany(TicketType::class, 'event_form_field_ticket_type');
    }

    public function acceptsOptions(): bool
    {
        return in_array($this->field_type, self::OPTION_TYPES, true);
    }

    public function isPerAttendee(): bool
    {
        return $this->scope === 'attendee';
    }

    public function isPerOrder(): bool
    {
        return $this->scope !== 'attendee';
    }

    public function isMultiSelect(): bool
    {
        return $this->field_type === 'checkbox' && $this->normalizedOptions() !== [];
    }

    public function isBooleanCheckbox(): bool
    {
        return $this->field_type === 'checkbox' && $this->normalizedOptions() === [];
    }

    public function appliesToTicketType(?int $ticketTypeId): bool
    {
        $section = $this->relationLoaded('section') ? $this->section : null;

        if ($section instanceof EventFormSection && !$section->appliesToTicketType($ticketTypeId)) {
            return false;
        }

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

    /**
     * @param Builder<static> $query
     * @return Builder<static>
     */
    public function scopeApplicableToTicketType(Builder $query, ?int $ticketTypeId): Builder
    {
        return $query->where(static function (Builder $builder) use ($ticketTypeId): void {
            $builder->where('applies_to_all_ticket_types', true);

            if ($ticketTypeId !== null) {
                $builder->orWhereHas('ticketTypes', static fn(Builder $ticketTypes): Builder => $ticketTypes->whereKey(
                    $ticketTypeId,
                ));
            }
        });
    }

    /**
     * @return list<string>
     */
    public function normalizedOptions(): array
    {
        return self::normalizeOptions($this->options);
    }

    /**
     * @param mixed $options
     * @return list<string>
     */
    public static function normalizeOptions(mixed $options): array
    {
        $items = is_array($options) ? $options : (is_string($options) ? explode(',', $options) : []);
        $normalized = [];
        $seen = [];

        foreach ($items as $item) {
            if (!is_scalar($item)) {
                continue;
            }

            $value = trim((string) $item);

            if ($value === '') {
                continue;
            }

            $key = mb_strtolower($value);

            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $normalized[] = $value;
        }

        return $normalized;
    }
}
