<?php

declare(strict_types=1);

use App\Support\PhoneNumber;

it('normalizes Ghana local numbers to 233 format', function (): void {
    expect(PhoneNumber::normalize('0244123456'))
        ->toBe('233244123456')
        ->and(PhoneNumber::normalize('+233244123456'))
        ->toBe('233244123456')
        ->and(PhoneNumber::normalize('00233244123456'))
        ->toBe('233244123456')
        ->and(PhoneNumber::normalize('233244123456'))
        ->toBe('233244123456')
        ->and(PhoneNumber::normalize('(024) 412-3456'))
        ->toBe('233244123456');
});

it('rejects invalid or missing numbers', function (): void {
    expect(PhoneNumber::normalize(null))
        ->toBeNull()
        ->and(PhoneNumber::normalize(''))
        ->toBeNull()
        ->and(PhoneNumber::normalize('abc'))
        ->toBeNull()
        ->and(PhoneNumber::normalize('12345'))
        ->toBeNull();
});

it('validates Ghana mobile numbers', function (): void {
    expect(PhoneNumber::isValidGhanaMobile('233244123456'))
        ->toBeTrue()
        ->and(PhoneNumber::isValidGhanaMobile('233501234567'))
        ->toBeTrue()
        ->and(PhoneNumber::isValidGhanaMobile('233201234567'))
        ->toBeTrue()
        ->and(PhoneNumber::isValidGhanaMobile('233211234567'))
        ->toBeFalse()
        ->and(PhoneNumber::isValidGhanaMobile(null))
        ->toBeFalse();
});
