<?php

declare(strict_types=1);

use App\Enums\OrderStatus;
use App\Models\Event;
use App\Models\Order;
use App\Models\Reservation;
use App\Models\TicketType;
use App\Services\Payment\PendingPaymentReconciler;

test('awaiting payment orders are not treated as expired holds', function (): void {
    $event = Event::factory()->create();
    $ticketType = TicketType::factory()->create([
        'event_id' => $event->id,
        'total_capacity' => 50,
        'available_quantity' => 50,
    ]);

    $order = Order::factory()
        ->awaitingPayment()
        ->create([
            'organization_id' => $event->organization_id,
            'subdivision_id' => null,
            'metadata' => ['ticket_type_id' => $ticketType->id, 'quantity' => 2],
        ]);

    $this->artisan('reservations:release-expired')->assertSuccessful();

    expect($order->fresh()->payment_status)
        ->toBe(OrderStatus::AwaitingPayment)
        ->and(Reservation::query()->count())
        ->toBe(0)
        ->and($ticketType->fresh()->available_quantity)
        ->toBe(50);
});

test('pending payment reconciliation ignores awaiting payment registrations', function (): void {
    $event = Event::factory()->create();
    $ticketType = TicketType::factory()->create([
        'event_id' => $event->id,
        'total_capacity' => 50,
        'available_quantity' => 50,
    ]);

    $awaiting = Order::factory()
        ->awaitingPayment()
        ->create([
            'organization_id' => $event->organization_id,
            'subdivision_id' => null,
            'metadata' => ['ticket_type_id' => $ticketType->id, 'quantity' => 2],
        ]);

    $this->travel(20)->minutes();

    expect(PendingPaymentReconciler::pending(10)->pluck('id')->all())->not->toContain($awaiting->id);
});
