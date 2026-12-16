<?php

declare(strict_types=1);

namespace App\Services\Sms;

use App\Models\Broadcast;

final class MessageTemplate
{
    /**
     * @param array<string, string|null> $values
     */
    public static function render(string $template, array $values): string
    {
        $replacements = [];

        foreach ($values as $key => $value) {
            $replacements['{' . $key . '}'] = $value ?? '';
        }

        return trim(strtr($template, $replacements));
    }

    /**
     * @return array<string, string|null>
     */
    public static function valuesForRecipient(
        Broadcast $broadcast,
        string $recipientName,
        ?string $ticketCode = null,
        ?string $amountDue = null,
        ?string $payLink = null,
    ): array {
        $eventTitle = data_get($broadcast, 'event.title');
        $name = trim($recipientName);
        $parts = $name === '' ? [] : explode(' ', $name);
        $firstName = $parts[0] ?? '';
        $zoneName = $broadcast->subdivision?->name;

        return [
            'first_name' => $firstName !== '' ? $firstName : 'there',
            'event_title' => is_string($eventTitle) && $eventTitle !== '' ? $eventTitle : 'Your Event',
            'zone_name' => $zoneName,
            'ticket_code' => $ticketCode,
            'amount_due' => $amountDue,
            'pay_link' => $payLink,
            'organization_name' => $broadcast->organization->name ?? null,
        ];
    }
}
