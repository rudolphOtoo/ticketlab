<?php

declare(strict_types=1);

use App\Enums\OrderStatus;

test('order status supports awaiting payment state', function (): void {
    expect(OrderStatus::AwaitingPayment->value)
        ->toBe('awaiting_payment')
        ->and(OrderStatus::AwaitingPayment->isAwaitingPayment())
        ->toBeTrue()
        ->and(OrderStatus::AwaitingPayment->isPaid())
        ->toBeFalse()
        ->and(OrderStatus::Pending->isAwaitingPayment())
        ->toBeFalse();
});
