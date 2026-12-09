<?php

declare(strict_types=1);

namespace App\Support;

final class PhoneNumber
{
    public static function normalize(?string $raw, string $defaultCountry = 'GH'): ?string
    {
        if ($raw === null) {
            return null;
        }

        $value = trim($raw);

        if ($value === '') {
            return null;
        }

        $value = preg_replace('/[\s\-\(\)\.]+/', '', $value) ?? '';
        $value = preg_replace('/[^\d+]/', '', $value) ?? '';

        if ($value === '' || $value === '+') {
            return null;
        }

        if (str_starts_with($value, '+')) {
            $digits = substr($value, 1);
        } elseif (str_starts_with($value, '00')) {
            $digits = substr($value, 2);
        } else {
            $digits = $value;
        }

        if ($digits === '' || preg_match('/^\d+$/', $digits) !== 1) {
            return null;
        }

        if (strtoupper($defaultCountry) === 'GH') {
            if (str_starts_with($digits, '0') && strlen($digits) === 10) {
                $digits = '233' . substr($digits, 1);
            }

            if (strlen($digits) === 9 && preg_match('/^[235][0-9]{8}$/', $digits) === 1) {
                $digits = '233' . $digits;
            }
        }

        if (!self::isValidE164Digits($digits)) {
            return null;
        }

        return $digits;
    }

    public static function isValidGhanaMobile(?string $normalized): bool
    {
        if ($normalized === null) {
            return false;
        }

        // Common Ghana mobile prefixes: 20,23,24,25,26,27,28,50,53,54,55,56,57,58,59.
        return preg_match('/^233(?:2[03456789]|5[03456789])[0-9]{7}$/', $normalized) === 1;
    }

    public static function isValidE164Digits(string $digits): bool
    {
        return preg_match('/^[1-9][0-9]{7,14}$/', $digits) === 1;
    }

    public static function display(?string $normalized): ?string
    {
        if ($normalized === null || $normalized === '') {
            return null;
        }

        return '+' . $normalized;
    }

    public static function dedupeKey(?string $normalized): ?string
    {
        return $normalized === null || $normalized === '' ? null : $normalized;
    }
}
