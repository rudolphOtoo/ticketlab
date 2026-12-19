<?php

declare(strict_types=1);

namespace App\Services\Sms;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Services\Sms\Contracts\SmsGatewayInterface;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\Log;

final readonly class OrderSmsNotifier
{
    public function __construct(
        private SmsOptOutService $optOuts,
    ) {}

    public function canSendToOrder(Order $order): bool
    {
        if (!(bool) config('sms.enabled', false) || blank($order->customer_phone)) {
            return false;
        }

        $normalized = PhoneNumber::normalize($order->customer_phone);

        if ($normalized === null || !PhoneNumber::isValidGhanaMobile($normalized)) {
            return false;
        }

        $order->loadMissing('organization');
        $usesPlatformSms = (bool) $order->organization->sms_uses_platform;

        if ($this->optOuts->isOptedOut($normalized, $order->organization_id, $usesPlatformSms)) {
            return false;
        }

        return true;
    }

    public function send(Order $order, string $message, SmsGatewayInterface $sms): bool
    {
        if (!$this->canSendToOrder($order)) {
            return false;
        }

        $normalized = PhoneNumber::normalize($order->customer_phone);
        if ($normalized === null) {
            return false;
        }

        $sent = $sms->send($normalized, $message, [
            'order_id' => $order->id,
            'order_reference' => $order->reference,
            'organization_id' => $order->organization_id,
            'organization' => $order->organization,
        ]);

        if (!$sent) {
            Log::warning('Order SMS was not delivered.', [
                'order_id' => $order->id,
                'order_reference' => $order->reference,
                'phone_last4' => substr($normalized, -4),
            ]);
        }

        return $sent;
    }

    public static function payLaterMessage(Order $order, string $eventTitle): string
    {
        $code = $order->verification_code ?? $order->reference;
        $amount = number_format((float) $order->gross_amount, 2);
        $link = route('public.tickets.show', ['order' => $order->reference]);

        return "TicketLab: {$eventTitle} reg {$code}. Pay GHS {$amount}. Pay here: {$link}";
    }

    public static function paidMessage(Order $order, int $passCount): string
    {
        $code = $order->verification_code ?? $order->reference;
        $passes = $passCount . ' pass(es)';
        $link = route('public.tickets.show', ['order' => $order->reference]);
        $eventTitle = self::eventTitle($order);

        return "Your {$eventTitle} pass {$code} (Ref {$order->reference}, {$passes}) is confirmed. View pass: {$link}";
    }

    private static function eventTitle(Order $order): string
    {
        $metaTitle = $order->metadata['event_title'] ?? null;
        if (is_string($metaTitle) && trim($metaTitle) !== '') {
            return trim($metaTitle);
        }

        $eventTitle = $order->attendees->first()?->ticketType?->event?->title;
        if (is_string($eventTitle) && trim($eventTitle) !== '') {
            return trim($eventTitle);
        }

        $reservationTitle = $order->reservation?->ticketType?->event?->title;
        if (is_string($reservationTitle) && trim($reservationTitle) !== '') {
            return trim($reservationTitle);
        }

        $orgName = $order->organization->name;
        if (trim($orgName) !== '') {
            return trim($orgName);
        }

        return 'ticket';
    }

    public static function canSendPayLater(Order $order): bool
    {
        return $order->payment_status === OrderStatus::AwaitingPayment;
    }
}
