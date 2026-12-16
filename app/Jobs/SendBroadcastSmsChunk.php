<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\OrderStatus;
use App\Models\Attendee;
use App\Models\Broadcast;
use App\Models\BroadcastDelivery;
use App\Models\Order;
use App\Services\Sms\Arkesel\ArkeselClient;
use App\Services\Sms\Arkesel\ArkeselConfig;
use App\Services\Sms\MessageTemplate;
use App\Services\Sms\SmsOptOutService;
use App\Services\Sms\SmsQuota;
use Illuminate\Bus\Batchable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class SendBroadcastSmsChunk implements ShouldQueue
{
    use Batchable;
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120, 300];

    /**
     * @param list<int> $deliveryIds
     */
    public function __construct(
        public int $broadcastId,
        public array $deliveryIds,
    ) {}

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [new RateLimited('arkesel-sms')];
    }

    public function handle(ArkeselClient $client, SmsQuota $quota, ?SmsOptOutService $optOuts = null): void
    {
        $optOuts ??= app(SmsOptOutService::class);

        if ($this->batch()?->cancelled()) {
            return;
        }

        $broadcast = Broadcast::query()->with(['event', 'organization', 'subdivision'])->find($this->broadcastId);

        if ($broadcast === null || !$broadcast->organization->isActive()) {
            return;
        }

        $deliveries = BroadcastDelivery::query()
            ->where('broadcast_id', $broadcast->id)
            ->whereIn('id', $this->deliveryIds)
            ->whereIn('status', [BroadcastDelivery::STATUS_QUEUED, BroadcastDelivery::STATUS_SENDING])
            ->get();

        if ($deliveries->isEmpty()) {
            return;
        }

        $config = ArkeselConfig::forOrganization($broadcast->organization);
        if ($config->configurationError !== null) {
            foreach ($deliveries as $delivery) {
                $delivery->forceFill([
                    'status' => BroadcastDelivery::STATUS_FAILED,
                    'error' => mb_substr($config->configurationError, 0, 500),
                ])->save();
            }

            return;
        }

        $callbackUrl = $config->isPlatform
            ? ($config->callbackUrl() !== '' ? $config->callbackUrl() : route('public.sms.arkesel.callback'))
            : route('public.sms.arkesel.callback.organization', ['organization' => $broadcast->organization->slug]);

        $attendeeOptedOut = Attendee::query()
            ->whereIn('id', $deliveries->pluck('attendee_id')->filter()->unique()->values()->all())
            ->whereNotNull('sms_opted_out_at')
            ->pluck('id')
            ->flip();
        $orderIds = $deliveries->pluck('order_id')->filter()->unique()->values()->all();
        $freshOrders = Order::query()
            ->whereIn('id', $orderIds)
            ->get(['id', 'reference', 'gross_amount', 'currency', 'payment_status'])
            ->keyBy('id');
        $usesPlatformSms = (bool) $broadcast->organization->sms_uses_platform;

        foreach ($deliveries as $delivery) {
            $skipReason = null;

            if (
                $optOuts->isOptedOut((string) $delivery->recipient, $broadcast->organization_id, $usesPlatformSms)
                || $delivery->attendee_id !== null && isset($attendeeOptedOut[$delivery->attendee_id])
            ) {
                $skipReason = 'Recipient opted out of SMS.';
            } elseif ($broadcast->audience === 'unpaid_registered') {
                $order = $delivery->order_id !== null ? $freshOrders->get($delivery->order_id) : null;
                if (!$order instanceof Order || $order->payment_status !== OrderStatus::AwaitingPayment) {
                    $skipReason = 'Order is no longer awaiting payment.';
                }
            }

            if ($skipReason !== null) {
                $delivery->forceFill([
                    'status' => BroadcastDelivery::STATUS_SKIPPED,
                    'error' => $skipReason,
                ])->save();
            }
        }

        $deliveries = $deliveries->where('status', '!=', BroadcastDelivery::STATUS_SKIPPED)->values();
        if ($deliveries->isEmpty()) {
            return;
        }

        $claimedIds = [];
        foreach ($deliveries as $delivery) {
            if (
                $delivery->status === BroadcastDelivery::STATUS_SENT
                || $delivery->status === BroadcastDelivery::STATUS_DELIVERED
            ) {
                continue;
            }

            if (!$quota->reserve($broadcast->organization_id)) {
                $delivery->forceFill([
                    'status' => BroadcastDelivery::STATUS_FAILED,
                    'error' => 'Daily SMS limit reached.',
                ])->save();
                $quota->recordFailure($broadcast->organization_id);
                continue;
            }

            $updated = BroadcastDelivery::query()
                ->whereKey($delivery->id)
                ->whereIn('status', [BroadcastDelivery::STATUS_QUEUED, BroadcastDelivery::STATUS_SENDING])
                ->update([
                    'status' => BroadcastDelivery::STATUS_SENDING,
                    'attempts' => DB::raw('attempts + 1'),
                    'updated_at' => now(),
                ]);

            if ($updated === 1) {
                $claimedIds[] = $delivery->id;
            } else {
                $quota->release($broadcast->organization_id);
            }
        }

        $claimed = BroadcastDelivery::query()
            ->with(['order:id,reference,gross_amount,currency'])
            ->whereIn('id', $claimedIds)
            ->get();
        if ($claimed->isEmpty()) {
            return;
        }

        $groups = $claimed->groupBy(static function (BroadcastDelivery $delivery) use (
            $broadcast,
            $freshOrders,
        ): string {
            $order = $delivery->order_id !== null ? $freshOrders->get($delivery->order_id) : null;
            if (!$order instanceof Order) {
                $order = $delivery->order;
            }
            $amountDue = $order !== null ? number_format((float) $order->gross_amount, 2) : null;
            $payLink = $order !== null ? route('public.tickets.show', ['order' => $order->reference]) : null;

            return MessageTemplate::render(
                $broadcast->sms_body ?? '',
                MessageTemplate::valuesForRecipient(
                    $broadcast,
                    (string) $delivery->recipient_name,
                    null,
                    $amountDue,
                    $payLink,
                ),
            );
        });

        $retry = false;
        $processedIds = [];

        foreach ($groups as $message => $group) {
            /** @var list<string> $recipients */
            $recipients = $group
                ->pluck('recipient')
                ->map(static fn(mixed $r): string => (string) $r)
                ->values()
                ->all();
            $result = $client->send($config, $message, $recipients, $callbackUrl);

            if ($result->successful) {
                foreach ($group as $delivery) {
                    $processedIds[] = $delivery->id;
                    $delivery->forceFill([
                        'status' => BroadcastDelivery::STATUS_SENT,
                        'provider_message_id' => $result->messageIdFor($delivery->recipient),
                        'provider_status' => $result->status,
                        'sent_at' => now(),
                        'error' => null,
                    ])->save();
                }

                continue;
            }

            foreach ($group as $delivery) {
                $processedIds[] = $delivery->id;
                $quota->release($broadcast->organization_id);
                $quota->recordFailure($broadcast->organization_id);

                $delivery->forceFill([
                    'status' => $result->retryable
                        ? BroadcastDelivery::STATUS_QUEUED
                        : BroadcastDelivery::STATUS_FAILED,
                    'provider_status' => $result->status,
                    'error' => mb_substr($result->message, 0, 500),
                ])->save();
            }

            if ($result->retryable) {
                $retry = true;
                Log::warning('Arkesel SMS chunk will be retried.', [
                    'broadcast_id' => $broadcast->id,
                    'status' => $result->statusCode,
                    'message' => $result->message,
                ]);
                break;
            }
        }

        if ($retry) {
            // Release quota and requeue any claimed deliveries not yet attempted.
            $remaining = $claimed->whereNotIn('id', $processedIds);
            foreach ($remaining as $delivery) {
                $quota->release($broadcast->organization_id);
                $delivery->forceFill([
                    'status' => BroadcastDelivery::STATUS_QUEUED,
                    'error' => 'Retry scheduled after temporary provider failure.',
                ])->save();
            }

            $this->release(60);
        }
    }

    /**
     * @param Throwable $exception
     */
    public function failed(Throwable $exception): void
    {
        BroadcastDelivery::query()
            ->where('broadcast_id', $this->broadcastId)
            ->whereIn('id', $this->deliveryIds)
            ->where('status', BroadcastDelivery::STATUS_SENDING)
            ->update([
                'status' => BroadcastDelivery::STATUS_FAILED,
                'error' => mb_substr($exception->getMessage(), 0, 500),
                'updated_at' => now(),
            ]);
    }
}
