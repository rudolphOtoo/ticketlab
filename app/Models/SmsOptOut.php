<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\SmsOptOutFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int|null $organization_id
 * @property string $phone
 * @property CarbonImmutable $opted_out_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Organization|null $organization
 */
class SmsOptOut extends Model
{
    /** @use HasFactory<SmsOptOutFactory> */
    use HasFactory;

    protected $fillable = [
        'organization_id',
        'phone',
        'opted_out_at',
    ];

    protected function casts(): array
    {
        return [
            'opted_out_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
