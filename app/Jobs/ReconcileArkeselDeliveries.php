<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\BroadcastDelivery;
use App\Services\Sms\Arkesel\ArkeselConfig;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ReconcileArkeselDeliveries implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function handle(): void
    {
        $config = ArkeselConfig::resolve(null);
        if ($config->apiKey === '' || $config->dryRun()) {
            return;
        }

        $ids = BroadcastDelivery::query()
            ->where('channel', 'sms')
            ->whereNotNull('provider_message_id')
            ->whereIn('status', [BroadcastDelivery::STATUS_SENT, BroadcastDelivery::STATUS_SENDING])
            ->where('updated_at', '<=', now()->subMinutes(15))
            ->limit(200)
            ->pluck('provider_message_id')
            ->filter()
            ->values()
            ->all();

        if ($ids === []) {
            return;
        }

        $response = Http::baseUrl($config->baseUrl())
            ->acceptJson()
            ->asJson()
            ->withHeaders(['api-key' => $config->apiKey])
            ->timeout($config->timeout())
            ->post('/sms/message-reports', ['msg_ids' => $ids]);

        if (!$response->successful()) {
            Log::warning('Arkesel delivery reconciliation failed.', [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);
            return;
        }

        $data = $response->json('data');
        if (!is_array($data)) {
            return;
        }

        foreach ($data as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = is_string($row['ID'] ?? null) ? $row['ID'] : null;
            $status = is_string($row['status'] ?? null) ? strtoupper($row['status']) : null;
            if ($id === null || $status === null) {
                continue;
            }

            $mapped = match ($status) {
                'DELIVERED' => BroadcastDelivery::STATUS_DELIVERED,
                'SUBMITTED', 'QUEUED' => BroadcastDelivery::STATUS_SENT,
                'NOT_DELIVERED', 'PROHIBITED', 'EXPIRED', 'FAILED', 'REJECTED' => BroadcastDelivery::STATUS_FAILED,
                default => null,
            };

            $delivery = BroadcastDelivery::query()->where('provider_message_id', $id)->first();
            if ($delivery === null || $mapped === null) {
                continue;
            }

            $delivery->forceFill([
                'provider_status' => $status,
                'status' => $mapped,
                'delivered_at' => $mapped === BroadcastDelivery::STATUS_DELIVERED ? now() : $delivery->delivered_at,
                'error' => $mapped === BroadcastDelivery::STATUS_FAILED
                    ? 'Provider status: ' . $status
                    : $delivery->error,
            ])->save();
        }
    }
}
