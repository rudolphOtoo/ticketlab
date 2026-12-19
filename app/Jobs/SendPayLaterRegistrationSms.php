<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Services\Sms\Contracts\SmsGatewayInterface;
use App\Services\Sms\OrderSmsNotifier;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class SendPayLaterRegistrationSms implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 30;

    public function __construct(
        public int $orderId,
    ) {}

    public function handle(SmsGatewayInterface $sms, OrderSmsNotifier $notifier): void
    {
        $order = Order::query()->with(['organization'])->find($this->orderId);

        if ($order === null || $order->payment_status !== OrderStatus::AwaitingPayment) {
            return;
        }

        if (!$notifier->canSendToOrder($order)) {
            return;
        }

        $eventTitle = (string) data_get($order->metadata, 'event_title', 'Event');
        $message = OrderSmsNotifier::payLaterMessage($order, $eventTitle);

        $sent = $notifier->send($order, $message, $sms);

        if ($sent) {
            $metadata = is_array($order->metadata) ? $order->metadata : [];
            if (!isset($metadata['pay_later_sms_sent_at'])) {
                $order->forceFill(['metadata' => [
                    ...$metadata,
                    'pay_later_sms_sent_at' => now()->toIso8601String(),
                ]])->save();
            }

            return;
        }

        Log::info('Pay-later registration SMS skipped.', [
            'order_id' => $order->id,
            'order_reference' => $order->reference,
        ]);
    }
}
