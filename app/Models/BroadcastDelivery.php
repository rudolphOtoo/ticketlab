<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $broadcast_id
 * @property int $organization_id
 * @property string $channel
 * @property string $recipient
 * @property string|null $recipient_name
 * @property int|null $attendee_id
 * @property int|null $order_id
 * @property string $status
 * @property int $attempts
 * @property string $idempotency_key
 * @property string|null $provider_message_id
 * @property string|null $provider_status
 * @property string|null $error
 * @property CarbonImmutable|null $sent_at
 * @property CarbonImmutable|null $delivered_at
 * @property array<string, mixed>|null $meta
 */
class BroadcastDelivery extends Model
{
    use BelongsToOrganization;

    public const string STATUS_QUEUED = 'queued';

    public const string STATUS_SENDING = 'sending';

    public const string STATUS_SENT = 'sent';

    public const string STATUS_DELIVERED = 'delivered';

    public const string STATUS_FAILED = 'failed';

    public const string STATUS_SKIPPED = 'skipped';

    protected $fillable = [
        'broadcast_id',
        'organization_id',
        'channel',
        'recipient',
        'recipient_name',
        'attendee_id',
        'order_id',
        'status',
        'attempts',
        'idempotency_key',
        'provider_message_id',
        'provider_status',
        'error',
        'sent_at',
        'delivered_at',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'sent_at' => 'datetime',
            'delivered_at' => 'datetime',
            'meta' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Broadcast, $this>
     */
    public function broadcast(): BelongsTo
    {
        return $this->belongsTo(Broadcast::class);
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
