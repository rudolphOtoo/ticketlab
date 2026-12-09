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
    ): array {
        $event = $broadcast->event;
        $name = trim($recipientName);
        $parts = $name === '' ? [] : explode(' ', $name);
        $firstName = $parts[0] ?? '';
        $zoneName = $broadcast->subdivision?->name;

        return [
            'first_name' => $firstName !== '' ? $firstName : 'there',
            'event_title' => $event->title,
            'zone_name' => $zoneName,
            'ticket_code' => $ticketCode,
            'organization_name' => $broadcast->organization->name ?? null,
        ];
    }
}
