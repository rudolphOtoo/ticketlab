<?php

declare(strict_types=1);

use App\Enums\OrderStatus;
use App\Livewire\Ops\ScannerTerminal;
use App\Models\Attendee;
use App\Models\Event;
use App\Models\Order;
use App\Models\Organization;
use App\Models\TicketType;
use App\Models\User;
use Livewire\Livewire;

test('manual code lookup finds paid attendee by verification code', function (): void {
    $org = Organization::factory()->create(['slug' => 'org-a', 'name' => 'Org A']);
    $zone = payable_zone($org, 'Zone A');
    $event = Event::factory()->create(['organization_id' => $org->id, 'status' => 'published']);
    $tier = TicketType::factory()->create(['event_id' => $event->id]);
    $order = Order::factory()
        ->paid()
        ->create([
            'organization_id' => $org->id,
            'subdivision_id' => $zone->id,
            'verification_code' => 'PAIDCODE1',
            'metadata' => ['event_id' => $event->id, 'ticket_type_name' => $tier->name, 'quantity' => 1],
        ]);
    Attendee::factory()->create([
        'organization_id' => $org->id,
        'order_id' => $order->id,
        'ticket_type_id' => $tier->id,
        'subdivision_id' => $zone->id,
        'name' => 'Ama Paid',
    ]);

    $user = User::factory()->create(['organization_id' => $org->id, 'subdivision_id' => $zone->id]);
    $this->actingAs($user);

    Livewire::test(ScannerTerminal::class, ['eventId' => $event->id])
        ->set('manualSearch', 'PAIDCODE1')
        ->call('lookupManualCode')
        ->assertSet('scanState', 'found_paid')
        ->assertSet('scanResult.status', 'PAID')
        ->assertSet('scanResult.name', 'Ama Paid');
});

test('manual code lookup shows awaiting payment order and does not check in', function (): void {
    $org = Organization::factory()->create();
    $zone = payable_zone($org, 'Zone A');
    $event = Event::factory()->create(['organization_id' => $org->id, 'status' => 'published']);
    $tier = TicketType::factory()->create(['event_id' => $event->id]);
    $order = Order::factory()
        ->awaitingPayment()
        ->create([
            'organization_id' => $org->id,
            'subdivision_id' => $zone->id,
            'verification_code' => 'UNPAID123',
            'customer_name' => 'Kojo Unpaid',
            'gross_amount' => 120,
            'metadata' => ['event_id' => $event->id, 'ticket_type_name' => $tier->name, 'quantity' => 2],
        ]);

    $user = User::factory()->create(['organization_id' => $org->id, 'subdivision_id' => $zone->id]);
    $this->actingAs($user);

    Livewire::test(ScannerTerminal::class, ['eventId' => $event->id])
        ->set('manualSearch', 'unpaid-123')
        ->call('lookupManualCode')
        ->assertSet('scanState', 'unpaid')
        ->assertSet('scanResult.status', 'AWAITING PAYMENT')
        ->assertSet('scanResult.name', 'Kojo Unpaid')
        ->assertSet('scanResult.payment_status', OrderStatus::AwaitingPayment->value);

    expect(Attendee::query()->count())->toBe(0);
    expect($order->fresh()->payment_status)->toBe(OrderStatus::AwaitingPayment);
});

test('manual code lookup is org scoped and unknown returns not found', function (): void {
    $orgA = Organization::factory()->create(['slug' => 'a']);
    $orgB = Organization::factory()->create(['slug' => 'b']);
    $zoneA = payable_zone($orgA, 'A');
    $zoneB = payable_zone($orgB, 'B');
    $eventA = Event::factory()->create(['organization_id' => $orgA->id, 'status' => 'published']);
    $eventB = Event::factory()->create(['organization_id' => $orgB->id, 'status' => 'published']);
    $tierB = TicketType::factory()->create(['event_id' => $eventB->id]);
    Order::factory()
        ->awaitingPayment()
        ->create([
            'organization_id' => $orgB->id,
            'subdivision_id' => $zoneB->id,
            'verification_code' => 'CROSS001',
            'metadata' => ['event_id' => $eventB->id, 'ticket_type_name' => $tierB->name, 'quantity' => 1],
        ]);

    $user = User::factory()->create(['organization_id' => $orgA->id, 'subdivision_id' => $zoneA->id]);
    $this->actingAs($user);

    Livewire::test(ScannerTerminal::class, ['eventId' => $eventA->id])
        ->set('manualSearch', 'CROSS001')
        ->call('lookupManualCode')
        ->assertSet('scanState', 'invalid')
        ->assertSet('scanResult.status', 'NOT FOUND');
});
