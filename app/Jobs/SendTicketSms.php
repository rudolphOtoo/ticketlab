<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Order;
use App\Services\Sms\Contracts\SmsGatewayInterface;
use App\Services\Sms\OrderSmsNotifier;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Queued SMS notification dispatched upon ticket order fulfillment.
 */
class SendTicketSms implements ShouldQueue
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

        if (!$sms->isEnabled()) {
            return;
        }

        $order = Order::query()
            ->with(['attendees.ticketType.event', 'reservation.ticketType.event', 'organization'])
            ->find($this->orderId);

        if ($order === null || blank($order->customer_phone)) {
            return;
        }

        $attendeeCount = $order->attendees->count();
        if ($attendeeCount === 0) {
            return;
        }

        if (!$notifier->canSendToOrder($order)) {
            return;
        }

        $event = $order->attendees->first()?->ticketType->event ?? $order->reservation?->ticketType->event;
        $message = OrderSmsNotifier::paidMessage($order, $attendeeCount, $event);
        $sent = $notifier->send($order, $message, $sms);

        if (!$sent) {
            Log::warning('SendTicketSms dispatch was skipped or failed.', [
                'order_id' => $order->id,
                'order_reference' => $order->reference,
            ]);
        }
    }
}
