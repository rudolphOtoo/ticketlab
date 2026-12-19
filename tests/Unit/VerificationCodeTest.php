<?php

declare(strict_types=1);

use App\Models\Order;

test('order normalizes verification codes', function (): void {
    expect(Order::normalizeVerificationCode(' abcd-2345 '))
        ->toBe('ABCD2345')
        ->and(Order::normalizeVerificationCode('ab cd'))
        ->toBe('ABCD')
        ->and(Order::normalizeVerificationCode(''))
        ->toBeNull()
        ->and(Order::normalizeVerificationCode(null))
        ->toBeNull();
});
