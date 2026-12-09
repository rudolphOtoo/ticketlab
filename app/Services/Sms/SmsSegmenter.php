<?php

declare(strict_types=1);

namespace App\Services\Sms;

final class SmsSegmenter
{
    private const string GSM7_CHARS = "@£\$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞ ÆæßÉ !\"#¤%&'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà";

    private const string GSM7_EXTENDED = "^{}\\[~]|€";

    /**
     * @return array{encoding: 'GSM-7'|'Unicode', length: int, segments: int, remaining: int, max_per_segment: int, max_per_message: int}
     */
    public static function summarize(string $message): array
    {
        $encoding = self::isGsm7($message) ? 'GSM-7' : 'Unicode';
        $length = self::length($message, $encoding);
        $single = $encoding === 'GSM-7' ? 160 : 70;
        $multi = $encoding === 'GSM-7' ? 153 : 67;

        $segments = match (true) {
            $length === 0 => 1,
            $length <= $single => 1,
            default => (int) ceil($length / $multi),
        };

        $maxPerSegment = $segments === 1 ? $single : $multi;
        $usedInLast = $length === 0 ? 0 : (($length - 1) % $maxPerSegment) + 1;
        $remaining = $maxPerSegment - $usedInLast;

        return [
            'encoding' => $encoding,
            'length' => $length,
            'segments' => $segments,
            'remaining' => $remaining,
            'max_per_segment' => $maxPerSegment,
            'max_per_message' => $single,
        ];
    }

    public static function isGsm7(string $message): bool
    {
        $chars = preg_split('//u', $message, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        foreach ($chars as $char) {
            if (str_contains(self::GSM7_CHARS, $char) || str_contains(self::GSM7_EXTENDED, $char)) {
                continue;
            }

            return false;
        }

        return true;
    }

    private static function length(string $message, string $encoding): int
    {
        $chars = preg_split('//u', $message, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if ($encoding === 'Unicode') {
            return count($chars);
        }

        $length = 0;
        foreach ($chars as $char) {
            $length += str_contains(self::GSM7_EXTENDED, $char) ? 2 : 1;
        }

        return $length;
    }
}
