<?php

declare(strict_types=1);

namespace App\Services\Sms;

use App\Jobs\SendBroadcastSmsChunk;
use App\Models\Broadcast;
use App\Models\BroadcastDelivery;
use App\Services\Sms\Arkesel\ArkeselConfig;
use App\Support\PhoneNumber;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Bus;
use RuntimeException;

final readonly class BroadcastSmsSender
{
    public function __construct() {}

    /**
     * @param Collection<int, array{email: string, name: string, phone: ?string, attendee_id: ?int, order_id: ?int, sms_opted_out?: bool}> $recipients
     */
    public function queue(Broadcast $broadcast, Collection $recipients): BroadcastSmsPlan
    {
        $broadcast->loadMissing('organization');
        $config = ArkeselConfig::forOrganization($broadcast->organization);
        if ($config->configurationError !== null) {
            throw new RuntimeException($config->configurationError);
        }
        $seen = [];
        $deliveries = [];
        $skipped = 0;
        $suppressed = app(SmsOptOutService::class)->suppressedPhoneLookup(
            $broadcast->organization_id,
            (bool) $broadcast->organization->sms_uses_platform,
        );

        foreach ($recipients as $recipient) {
            $normalized = PhoneNumber::normalize(is_string($recipient['phone'] ?? null) ? $recipient['phone'] : null);

            if ($normalized === null || !PhoneNumber::isValidGhanaMobile($normalized)) {
                $skipped++;
                continue;
            }

            if (($recipient['sms_opted_out'] ?? false) === true || isset($suppressed[$normalized])) {
                $skipped++;
                continue;
            }

            if (isset($seen[$normalized])) {
                $skipped++;
                continue;
            }

            $seen[$normalized] = true;
            $deliveries[] = [
                'broadcast_id' => $broadcast->id,
                'organization_id' => $broadcast->organization_id,
                'channel' => 'sms',
                'recipient' => $normalized,
                'recipient_name' => (string) $recipient['name'],
                'attendee_id' => isset($recipient['attendee_id']) ? (int) $recipient['attendee_id'] : null,
                'order_id' => isset($recipient['order_id']) ? (int) $recipient['order_id'] : null,
                'status' => BroadcastDelivery::STATUS_QUEUED,
                'attempts' => 0,
                'idempotency_key' => hash('sha256', $broadcast->id . '|sms|' . $normalized),
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        foreach (array_chunk($deliveries, 500) as $chunk) {
            BroadcastDelivery::query()->upsert(
                $chunk,
                ['idempotency_key'],
                ['recipient_name', 'attendee_id', 'order_id', 'updated_at'],
            );
        }

        $queuedIds = BroadcastDelivery::query()
            ->where('broadcast_id', $broadcast->id)
            ->where('channel', 'sms')
            ->where('status', BroadcastDelivery::STATUS_QUEUED)
            ->orderBy('id')
            ->pluck('id')
            ->all();

        $chunkSize = max(1, min(1000, (int) config('sms.arkesel.chunk_size', 100)));
        $jobs = [];

        foreach (array_chunk($queuedIds, $chunkSize) as $ids) {
            $jobs[] = new SendBroadcastSmsChunk($broadcast->id, array_map('intval', $ids))->onQueue('broadcasts');
        }

        if ($jobs !== []) {
            $batch = Bus::batch($jobs)->name("SMS Broadcast: {$broadcast->subject}")->allowFailures()->dispatch();
            $broadcast->forceFill(['sms_batch_id' => $batch->id])->save();
        }

        $broadcast->forceFill([
            'sms_recipients_count' => count($queuedIds),
            'sms_skipped_count' => $skipped,
        ])->save();

        return new BroadcastSmsPlan(count($queuedIds), $skipped, count($jobs));
    }
}
