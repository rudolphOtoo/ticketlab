<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DonationStatus;
use App\Models\Concerns\BelongsToOrganization;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Standalone donation ledger. Never linked to orders, reservations, attendees or check-in rosters.
 *
 * @property int $id
 * @property int $event_id
 * @property int $organization_id
 * @property string $reference
 * @property string|null $paystack_reference
 * @property string|null $paystack_subaccount_code
 * @property string|null $donor_name
 * @property string|null $donor_email
 * @property string $donor_phone
 * @property bool $is_anonymous
 * @property string|null $note
 * @property int $amount
 * @property string $currency
 * @property int $platform_fee
 * @property DonationStatus $status
 * @property CarbonImmutable|null $paid_at
 * @property CarbonImmutable|null $sms_queued_at
 * @property CarbonImmutable|null $sms_sent_at
 * @property array<string, mixed>|null $metadata
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Event $event
 * @property-read Organization $organization
 */
class Donation extends Model
{
    use BelongsToOrganization;

    protected $fillable = [
        'event_id',
        'organization_id',
        'reference',
        'paystack_reference',
        'paystack_subaccount_code',
        'donor_name',
        'donor_email',
        'donor_phone',
        'is_anonymous',
        'note',
        'amount',
        'currency',
        'platform_fee',
        'status',
        'paid_at',
        'sms_queued_at',
        'sms_sent_at',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'is_anonymous' => 'boolean',
            'amount' => 'integer',
            'platform_fee' => 'integer',
            'status' => DonationStatus::class,
            'paid_at' => 'datetime',
            'sms_queued_at' => 'datetime',
            'sms_sent_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    public function displayName(): string
    {
        return $this->is_anonymous || trim((string) $this->donor_name) === ''
            ? 'Anonymous'
            : trim((string) $this->donor_name);
    }

    public function formattedAmount(): string
    {
        return number_format($this->amount / 100, 2);
    }

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }
}
