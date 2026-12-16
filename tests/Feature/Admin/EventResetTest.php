<?php

declare(strict_types=1);

use App\Livewire\Admin\EventReset;
use App\Models\Attendee;
use App\Models\AuditLog;
use App\Models\Event;
use App\Models\Order;
use App\Models\Organization;
use App\Models\Reservation;
use App\Models\SessionLedger;
use App\Models\Subdivision;
use App\Models\TicketType;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;

beforeEach(function () {
    $this->org = Organization::factory()->create();
    $this->zone = Subdivision::factory()->create(['organization_id' => $this->org->id, 'name' => 'Main']);
    $this->event = Event::factory()->create(['organization_id' => $this->org->id, 'title' => 'Reset Me']);
    $this->tier = TicketType::factory()->create(['event_id' => $this->event->id]);

    $this->admin = User::factory()->create([
        'organization_id' => $this->org->id,
        'role' => 'admin',
        'subdivision_id' => null,
    ]);
    $this->zoneAdmin = User::factory()->create([
        'organization_id' => $this->org->id,
        'role' => 'admin',
        'subdivision_id' => $this->zone->id,
    ]);

    $this->actingAs($this->admin);
});

test('zone admin gets 403', function () {
    $this->actingAs($this->zoneAdmin);
    $this->get(route('admin.events.reset', ['event' => $this->event->id]))->assertForbidden();
});

test('org admin can open reset screen', function () {
    $this->get(route('admin.events.reset', ['event' => $this->event->id]))->assertOk();
});

test('reset blocked by unpaid pending order', function () {
    Order::factory()->create(['organization_id' => $this->org->id, 'payment_status' => 'pending']);
    // attach attendee to event tier
    $order = Order::query()->latest('id')->first();
    Attendee::factory()->create([
        'organization_id' => $this->org->id,
        'order_id' => $order->id,
        'ticket_type_id' => $this->tier->id,
    ]);

    Livewire::test(EventReset::class, ['event' => $this->event->id])
        ->set('resetAttendees', true)
        ->set('exportConfirmed', true)
        ->set('typedTitle', $this->event->title)
        ->call('resetEvent')
        ->assertSet('flashError', 'Reset blocked: live unpaid payment attempts exist for this event.');
});

test('reset requires export checkbox and typed title', function () {
    Livewire::test(EventReset::class, ['event' => $this->event->id])
        ->set('resetAttendees', true)
        ->call('resetEvent')
        ->assertSet('flashError', "Confirm that you have exported this event's data first.");

    Livewire::test(EventReset::class, ['event' => $this->event->id])
        ->set('resetAttendees', true)
        ->set('exportConfirmed', true)
        ->set('typedTitle', 'wrong')
        ->call('resetEvent')
        ->assertSet('flashError', 'Type the event title exactly to confirm.');
});

test('reset deletes selected items and keeps event and ticket types', function () {
    $order = Order::factory()->paid()->create(['organization_id' => $this->org->id]);
    $attendee = Attendee::factory()->create([
        'organization_id' => $this->org->id,
        'order_id' => $order->id,
        'ticket_type_id' => $this->tier->id,
        'checked_in_at' => now(),
    ]);

    SessionLedger::query()->create([
        'organization_id' => $this->org->id,
        'session_name' => 'S1',
        'opened_at' => now(),
        'total_online_momo' => 0,
        'total_cash' => 0,
        'total_attendees' => 1,
        'snapshot' => ['event_id' => $this->event->id],
    ]);

    $reservation = Reservation::factory()->create([
        'organization_id' => $this->org->id,
        'ticket_type_id' => $this->tier->id,
        'status' => 'expired',
        'expires_at' => now()->subMinute(),
    ]);

    Livewire::test(EventReset::class, ['event' => $this->event->id])
        ->set('resetOrders', true)
        ->set('resetAttendees', true)
        ->set('resetCheckins', true)
        ->set('resetLedger', true)
        ->set('resetReservations', true)
        ->set('exportConfirmed', true)
        ->set('typedTitle', $this->event->title)
        ->call('resetEvent')
        ->assertSet('flashMessage', 'Reset complete.');

    expect(Order::query()->count())->toBe(0);
    expect(Attendee::query()->count())->toBe(0);
    expect(SessionLedger::query()->count())->toBe(0);
    expect(Reservation::query()->count())->toBe(0);
    expect(TicketType::query()->where('event_id', $this->event->id)->count())->toBe(1);
    expect(Event::query()->whereKey($this->event->id)->exists())->toBeTrue();
    expect(AuditLog::query()->where('action', 'event.reset')->count())->toBe(1);
});

test('reset only deletes ledger rows of this event', function () {
    $otherEvent = Event::factory()->create(['organization_id' => $this->org->id, 'title' => 'Other']);

    foreach ([$this->event, $otherEvent] as $ledgerEvent) {
        SessionLedger::query()->create([
            'organization_id' => $this->org->id,
            'session_name' => 'S-' . $ledgerEvent->id,
            'opened_at' => now(),
            'total_online_momo' => 0,
            'total_cash' => 0,
            'total_attendees' => 0,
            'snapshot' => ['event_id' => $ledgerEvent->id],
        ]);
    }

    Livewire::test(EventReset::class, ['event' => $this->event->id])
        ->set('resetLedger', true)
        ->set('exportConfirmed', true)
        ->set('typedTitle', $this->event->title)
        ->call('resetEvent')
        ->assertSet('flashMessage', 'Reset complete.');

    expect(SessionLedger::query()->count())->toBe(1);
    expect(SessionLedger::query()->first()->session_name)->toBe('S-' . $otherEvent->id);
});

test('reset deletes awaiting payment orders when Orders and payments is selected', function (): void {
    $awaiting = Order::factory()
        ->awaitingPayment()
        ->create([
            'organization_id' => $this->org->id,
            'metadata' => ['ticket_type_id' => $this->tier->id, 'quantity' => 1],
        ]);
    $otherEvent = Event::factory()->create(['organization_id' => $this->org->id, 'title' => 'Other']);
    $otherTier = TicketType::factory()->create(['event_id' => $otherEvent->id]);
    $otherAwaiting = Order::factory()
        ->awaitingPayment()
        ->create([
            'organization_id' => $this->org->id,
            'metadata' => ['ticket_type_id' => $otherTier->id, 'quantity' => 1],
        ]);

    Livewire::test(EventReset::class, ['event' => $this->event->id])
        ->set('resetOrders', true)
        ->set('exportConfirmed', true)
        ->set('typedTitle', $this->event->title)
        ->call('resetEvent')
        ->assertSet('flashMessage', 'Reset complete.');

    expect(Order::query()->whereKey($awaiting->id)->exists())
        ->toBeFalse()
        ->and(Order::query()->whereKey($otherAwaiting->id)->exists())
        ->toBeTrue()
        ->and(AuditLog::query()->where('action', 'event.reset')->firstOrFail()->details['counts']['awaiting_orders'])
        ->toBe(1);
});

test('reset leaves awaiting payment orders when Orders and payments is not selected', function (): void {
    $awaiting = Order::factory()
        ->awaitingPayment()
        ->create([
            'organization_id' => $this->org->id,
            'metadata' => ['ticket_type_id' => $this->tier->id, 'quantity' => 1],
        ]);

    Livewire::test(EventReset::class, ['event' => $this->event->id])
        ->set('resetAttendees', true)
        ->set('exportConfirmed', true)
        ->set('typedTitle', $this->event->title)
        ->call('resetEvent')
        ->assertSet('flashMessage', 'Reset complete.');

    expect(Order::query()->whereKey($awaiting->id)->exists())->toBeTrue();
});

test('reset is still blocked by live payment attempts', function (string $status): void {
    Order::factory()->create([
        'organization_id' => $this->org->id,
        'payment_status' => $status,
        'metadata' => ['ticket_type_id' => $this->tier->id, 'quantity' => 1],
    ]);

    Livewire::test(EventReset::class, ['event' => $this->event->id])
        ->set('resetOrders', true)
        ->set('exportConfirmed', true)
        ->set('typedTitle', $this->event->title)
        ->call('resetEvent')
        ->assertSet('flashError', 'Reset blocked: live unpaid payment attempts exist for this event.');
})->with(['pending', 'requires_review']);

test('reset is still blocked by an active reservation', function (): void {
    Reservation::factory()->create([
        'organization_id' => $this->org->id,
        'ticket_type_id' => $this->tier->id,
        'status' => 'active',
        'expires_at' => now()->addMinutes(10),
    ]);

    Livewire::test(EventReset::class, ['event' => $this->event->id])
        ->set('resetReservations', true)
        ->set('exportConfirmed', true)
        ->set('typedTitle', $this->event->title)
        ->call('resetEvent')
        ->assertSet('flashError', 'Reset blocked: active reservations exist for this event.');
});
