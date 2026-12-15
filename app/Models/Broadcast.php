<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Batch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Bus;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $event_id
 * @property int|null $subdivision_id
 * @property int|null $user_id
 * @property string $subject
 * @property string $body
 * @property string|null $sms_body
 * @property string $audience
 * @property string $channel
 * @property int $recipients_count
 * @property int $sms_recipients_count
 * @property int $sms_skipped_count
 * @property string|null $batch_id
 * @property string|null $email_batch_id
 * @property string|null $sms_batch_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Organization $organization
 * @property-read Event|null $event
 * @property-read User|null $sender
 * @property-read Subdivision|null $subdivision
 */
class Broadcast extends Model
{
    use BelongsToOrganization;

    public const array AUDIENCES = ['all', 'checked_in', 'pending', 'unpaid_registered'];
    public const array CHANNELS = ['email', 'sms', 'both'];

    protected $fillable = [
        'organization_id',
        'event_id',
        'subdivision_id',
        'user_id',
        'subject',
        'body',
        'sms_body',
        'audience',
        'channel',
        'recipients_count',
        'sms_recipients_count',
        'sms_skipped_count',
        'batch_id',
        'email_batch_id',
        'sms_batch_id',
    ];

    protected function casts(): array
    {
        return [
            'recipients_count' => 'integer',
            'sms_recipients_count' => 'integer',
            'sms_skipped_count' => 'integer',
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
     * @return BelongsTo<User, $this>
     */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return BelongsTo<Subdivision, $this>
     */
    public function subdivision(): BelongsTo
    {
        return $this->belongsTo(Subdivision::class);
    }

    /**
     * @return HasMany<BroadcastDelivery, $this>
     */
    public function deliveries(): HasMany
    {
        return $this->hasMany(BroadcastDelivery::class);
    }

    public function batch(): ?Batch
    {
        return $this->emailBatch();
    }

    public function emailBatch(): ?Batch
    {
        $id = $this->email_batch_id ?? $this->batch_id;

        return $id === null ? null : Bus::findBatch($id);
    }

    public function smsBatch(): ?Batch
    {
        return $this->sms_batch_id === null ? null : Bus::findBatch($this->sms_batch_id);
    }
}
