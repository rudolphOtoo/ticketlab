<?php

declare(strict_types=1);

namespace App\Services\Sms;

use App\Enums\OrderStatus;
use App\Models\Event;
use App\Models\Order;
use App\Services\Sms\Contracts\SmsGatewayInterface;
use App\Support\PhoneNumber;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;

final readonly class OrderSmsNotifier
{
    public const string DEFAULT_PAY_LATER_TEMPLATE = "{{event_title}}\nReg No: {{reg_no}}\nStatus: UNPAID\nFee Due: {{currency}} {{fee}}\nPay by {{pay_deadline}}: {{link}}\nThank you.";

    public const string DEFAULT_PAID_TEMPLATE = "{{event_title}}\nReg No: {{reg_no}}\nStatus: PAID\nAmount: {{currency}} {{fee}}\nPasses: {{passes}}\nView pass: {{link}}\nThank you.";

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
        $usesPlatformSms = $order->organization->sms_uses_platform;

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

    public static function payLaterMessage(Order $order, ?string $eventTitle = null, ?Event $event = null): string
    {
        $template = self::template($event?->sms_pay_later_template, self::DEFAULT_PAY_LATER_TEMPLATE);
        $values = self::values($order, $eventTitle ?? self::eventTitle($order, $event));
        unset($values['passes']);

        return self::render($template, $values);
    }

    public static function paidMessage(Order $order, int $passCount, ?Event $event = null): string
    {
        $template = self::template($event?->sms_paid_template, self::DEFAULT_PAID_TEMPLATE);
        $values = self::values($order, self::eventTitle($order, $event), $passCount);
        unset($values['pay_deadline']);

        return self::render($template, $values);
    }

    /**
     * @return array<string, string>
     */
    public static function values(Order $order, string $eventTitle, ?int $passCount = null): array
    {
        $code = $order->verification_code ?? $order->reference;
        $currencyValue = $order->currency;
        $currency = strtoupper($currencyValue !== '' ? $currencyValue : 'GHS');
        $fee = number_format((float) $order->gross_amount, 2);
        $link = route('public.tickets.show', ['order' => $order->reference]);
        $deadlineDays = max(1, (int) config('payments.pay_later.stale_after_days', 30));
        $createdAt = $order->created_at ?? now();
        $payDeadline = (string) CarbonImmutable::parse($createdAt)->addDays($deadlineDays)->format('j M Y');

        return [
            'event_title' => trim($eventTitle) !== '' ? trim($eventTitle) : 'Event',
            'reg_no' => $code,
            'reference' => $order->reference,
            'currency' => $currency,
            'fee' => $fee,
            'pay_deadline' => $payDeadline,
            'link' => $link,
            'passes' => $passCount !== null ? $passCount . ' pass(es)' : '',
        ];
    }

    /**
     * @param array<string, string> $values
     */
    public static function render(string $template, array $values): string
    {
        $lines = [];

        foreach (preg_split('/\R/', $template) ?: [] as $line) {
            $hadEmptyPlaceholder = false;
            $rendered =
                preg_replace_callback(
                    '/\{\{\s*([A-Za-z0-9_]+)\s*\}\}/',
                    static function (array $match) use ($values, &$hadEmptyPlaceholder): string {
                        if (!array_key_exists($match[1], $values)) {
                            return $match[0];
                        }

                        if ($values[$match[1]] === '') {
                            $hadEmptyPlaceholder = true;
                        }

                        return $values[$match[1]];
                    },
                    $line,
                ) ?? $line;

            $trimmed = trim($rendered);

            // Drop only lines that an empty placeholder left empty or as a bare label.
            if ($hadEmptyPlaceholder && ($trimmed === '' || preg_match('/^[A-Za-z ]+:\s*$/', $trimmed) === 1)) {
                continue;
            }

            $lines[] = rtrim($rendered);
        }

        return trim(implode("\n", $lines));
    }

    public static function template(?string $template, string $default): string
    {
        $value = is_string($template) ? trim($template) : '';

        return $value !== '' ? $value : $default;
    }

    public static function eventTitle(Order $order, ?Event $event = null): string
    {
        $eventTitle = $event?->title;
        if (is_string($eventTitle) && trim($eventTitle) !== '') {
            return trim($eventTitle);
        }

        $metaTitle = $order->metadata['event_title'] ?? null;
        if (is_string($metaTitle) && trim($metaTitle) !== '') {
            return trim($metaTitle);
        }

        $loadedEventTitle = $order->attendees->first()?->ticketType?->event?->title;
        if (is_string($loadedEventTitle) && trim($loadedEventTitle) !== '') {
            return trim($loadedEventTitle);
        }

        $reservationTitle = $order->reservation?->ticketType?->event?->title;
        if (is_string($reservationTitle) && trim($reservationTitle) !== '') {
            return trim($reservationTitle);
        }

        $order->loadMissing('organization');
        $orgName = $order->organization->name;
        if (trim($orgName) !== '') {
            return trim($orgName);
        }

        return 'Event';
    }

    public static function canSendPayLater(Order $order): bool
    {
        return $order->payment_status === OrderStatus::AwaitingPayment;
    }
}
