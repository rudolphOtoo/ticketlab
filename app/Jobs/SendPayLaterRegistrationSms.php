<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\OrderStatus;
use App\Models\Event;
use App\Models\Order;
use App\Services\Sms\Contracts\SmsGatewayInterface;
use App\Services\Sms\OrderSmsNotifier;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class SendPayLaterRegistrationSms implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 30;

    public function __construct(
        public int $orderId,
    ) {}

    public function handle(SmsGatewayInterface $sms, ?OrderSmsNotifier $notifier = null): void
    {
        $notifier ??= app(OrderSmsNotifier::class);

        $order = Order::query()->with(['organization'])->find($this->orderId);

        if ($order === null || $order->payment_status !== OrderStatus::AwaitingPayment) {
            return;
        }

        if (!$notifier->canSendToOrder($order)) {
            return;
        }

        $event = $this->eventFor($order);
        $eventTitle = $event !== null ? $event->title : (string) data_get($order->metadata, 'event_title', 'Event');
        $message = OrderSmsNotifier::payLaterMessage($order, $eventTitle, $event);

        // Claim the send before calling the provider: a retry after a failed marker save must not send twice.
        $claimed = DB::transaction(static function () use ($order): bool {
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->first();

            if ($locked === null || $locked->payment_status !== OrderStatus::AwaitingPayment) {
                return false;
            }

            $metadata = is_array($locked->metadata) ? $locked->metadata : [];
            if (isset($metadata['pay_later_sms_sent_at'])) {
                return false;
            }

            $locked->forceFill([
                'metadata' => [
                    ...$metadata,
                    'pay_later_sms_sent_at' => now()->toIso8601String(),
                ],
            ])->save();

            return true;
        });

        if (!$claimed) {
            return;
        }

        $sent = $notifier->send($order, $message, $sms);

        if ($sent) {
            return;
        }

        Log::info('Pay-later registration SMS skipped after claim.', [
            'order_id' => $order->id,
            'order_reference' => $order->reference,
        ]);
    }

    private function eventFor(Order $order): ?Event
    {
        $eventId = data_get($order->metadata, 'event_id');
        if (!is_numeric($eventId)) {
            return null;
        }

        return Event::query()
            ->whereKey((int) $eventId)
            ->where('organization_id', $order->organization_id)
            ->first();
    }
}
