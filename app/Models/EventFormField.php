<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Carbon\CarbonImmutable;
use Database\Factories\EventFormFieldFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $event_id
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
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Organization $organization
 * @property-read Event $event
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
    ];

    protected function casts(): array
    {
        return [
            'options' => 'array',
            'validation_rules' => 'array',
            'is_required' => 'boolean',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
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
