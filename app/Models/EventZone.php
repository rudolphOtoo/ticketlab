<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Where (and optionally when) one zone of an event meets.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $event_id
 * @property int $subdivision_id
 * @property string|null $venue
 * @property string|null $address
 * @property string|null $areas
 * @property string|null $map_url
 * @property string|null $whatsapp_group_link
 * @property CarbonImmutable|null $start_at
 * @property CarbonImmutable|null $end_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Event $event
 * @property-read Subdivision $subdivision
 */
class EventZone extends Model
{
    use BelongsToOrganization;

    protected $fillable = [
        'organization_id',
        'event_id',
        'subdivision_id',
        'venue',
        'address',
        'areas',
        'map_url',
        'whatsapp_group_link',
        'start_at',
        'end_at',
    ];

    protected function casts(): array
    {
        return [
            'start_at' => 'datetime',
            'end_at' => 'datetime',
        ];
    }

    /**
     * @return list<string>
     */
    public static function normalizeAreas(?string $value): array
    {
        if ($value === null || trim($value) === '') {
            return [];
        }

        $parts = preg_split('/[\n,]+/', $value) ?: [];
        $areas = [];

        foreach ($parts as $part) {
            $area = trim($part);

            if ($area === '' || in_array($area, $areas, true)) {
                continue;
            }

            $areas[] = $area;
        }

        return $areas;
    }

    public static function normalizeAreasInput(?string $value): ?string
    {
        $areas = self::normalizeAreas($value);

        return $areas === [] ? null : implode(', ', $areas);
    }

    /**
     * @return list<string>
     */
    public function areasList(): array
    {
        return self::normalizeAreas($this->areas);
    }

    public function areasLabel(): ?string
    {
        $areas = $this->areasList();

        return $areas === [] ? null : implode(', ', $areas);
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
}
