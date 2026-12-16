<?php

declare(strict_types=1);

namespace App\Services\Broadcast;

use App\Models\Broadcast;
use App\Services\Mail\BroadcastSender;
use App\Services\Sms\BroadcastSmsPlan;
use App\Services\Sms\BroadcastSmsSender;
use Illuminate\Support\Collection;

final readonly class BroadcastDispatcher
{
    public function __construct(
        private BroadcastSender $emailSender,
        private BroadcastSmsSender $smsSender,
    ) {}

    /**
     * @param Collection<int, array{email: string, name: string, phone: ?string, attendee_id: ?int, order_id: ?int, sms_opted_out?: bool}> $recipients
     * @return array{email: ?\App\Services\Mail\BroadcastSchedule, sms: ?BroadcastSmsPlan}
     */
    public function queue(Broadcast $broadcast, Collection $recipients): array
    {
        $email = null;
        $sms = null;

        if (in_array($broadcast->channel, ['email', 'both'], true)) {
            $emailRecipients = $recipients
                ->filter(static fn(array $recipient): bool => (string) $recipient['email'] !== '')
                ->map(static fn(array $recipient): array => [
                    'email' => (string) $recipient['email'],
                    'name' => (string) $recipient['name'],
                ])
                ->values();

            $email = $this->emailSender->queue($broadcast, $emailRecipients);
        }

        if (in_array($broadcast->channel, ['sms', 'both'], true)) {
            $sms = $this->smsSender->queue($broadcast, $recipients);
        }

        return ['email' => $email, 'sms' => $sms];
    }
}
