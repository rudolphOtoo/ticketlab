<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Admin-entered zone invite links are rendered as hrefs, so only trusted WhatsApp hosts over https are emitted.
 */
final readonly class WhatsAppGroupLink
{
    private const array ALLOWED_HOSTS = [
        'chat.whatsapp.com',
        'www.chat.whatsapp.com',
        'wa.me',
        'www.wa.me',
        'api.whatsapp.com',
        'www.api.whatsapp.com',
    ];

    public static function sanitize(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $value = trim($value);

        if (!MediaUrl::isAcceptableLink($value)) {
            return null;
        }

        $parts = parse_url($value);

        if ($parts === false || !isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        $host = strtolower($parts['host']);

        if (
            strtolower($parts['scheme']) !== 'https'
            || !in_array($host, self::ALLOWED_HOSTS, true)
            || isset($parts['user'], $parts['pass'], $parts['port'])
        ) {
            return null;
        }

        return $value;
    }

    public static function isValid(mixed $value): bool
    {
        return self::sanitize($value) !== null;
    }
}
