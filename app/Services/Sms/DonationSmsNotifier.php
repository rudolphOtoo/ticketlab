<?php

declare(strict_types=1);

namespace App\Services\Sms;

use App\Models\Donation;
use App\Models\Event;
use App\Services\Sms\Contracts\SmsGatewayInterface;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\Log;

final readonly class DonationSmsNotifier
{
    public const string DEFAULT_TEMPLATE = 'Thank you {{donor_name}} for your {{currency}} {{amount}} donation to {{event_title}}. Ref: {{reference}}.';

    public function __construct(
        private SmsOptOutService $optOuts,
    ) {}

    public function canSend(Donation $donation): bool
    {
        if (!(bool) config('sms.enabled', false) || blank($donation->donor_phone)) {
            return false;
        }

        $normalized = PhoneNumber::normalize($donation->donor_phone);

        if ($normalized === null || !PhoneNumber::isValidGhanaMobile($normalized)) {
            return false;
        }

        $donation->loadMissing('organization');
        $usesPlatformSms = $donation->organization->sms_uses_platform;

        return !$this->optOuts->isOptedOut($normalized, $donation->organization_id, $usesPlatformSms);
    }

    public function send(Donation $donation, string $message, SmsGatewayInterface $sms): bool
    {
        if (!$this->canSend($donation)) {
            return false;
        }

        $normalized = PhoneNumber::normalize($donation->donor_phone);
        if ($normalized === null) {
            return false;
        }

        $sent = $sms->send($normalized, $message, [
            'donation_id' => $donation->id,
            'donation_reference' => $donation->reference,
            'organization_id' => $donation->organization_id,
            'organization' => $donation->organization,
        ]);

        if (!$sent) {
            Log::warning('Donation appreciation SMS was not delivered.', [
                'donation_id' => $donation->id,
                'donation_reference' => $donation->reference,
                'phone_last4' => substr($normalized, -4),
            ]);
        }

        return $sent;
    }

    public static function message(Donation $donation, ?Event $event = null): string
    {
        $event ??= $donation->relationLoaded('event') ? $donation->getRelation('event') : null;
        $template = OrderSmsNotifier::template($event?->donation_sms_template, self::DEFAULT_TEMPLATE);

        return OrderSmsNotifier::render($template, self::values($donation, $event?->title));
    }

    /**
     * @return array<string, string>
     */
    public static function values(Donation $donation, ?string $eventTitle = null): array
    {
        $donorName = $donation->is_anonymous || trim((string) $donation->donor_name) === ''
            ? 'Friend'
            : trim((string) $donation->donor_name);
        $currency = strtoupper($donation->currency !== '' ? $donation->currency : 'GHS');

        $title = trim($eventTitle ?? '');

        return [
            'event_title' => $title !== '' ? $title : 'Event',
            'donor_name' => $donorName,
            'amount' => number_format($donation->amount / 100, 2),
            'currency' => $currency,
            'reference' => $donation->reference,
        ];
    }
}
