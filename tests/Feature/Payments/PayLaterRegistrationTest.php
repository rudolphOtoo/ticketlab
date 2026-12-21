<?php

declare(strict_types=1);

use App\Enums\OrderStatus;
use App\Livewire\Public\EventShow;
use App\Models\Attendee;
use App\Models\Event;
use App\Models\Order;
use App\Models\Organization;
use App\Models\Subdivision;
use App\Models\TicketType;
use App\Services\PaystackFeeCalculator;
use App\Services\Reservation\TicketReservationService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->org = Organization::factory()->create(['slug' => 'grace', 'subdivision_label' => 'Zone']);
    $this->zone = payable_zone($this->org, 'Main Hall');
    $this->event = Event::factory()->create([
        'organization_id' => $this->org->id,
        'slug' => 'summit',
        'status' => 'published',
        'pay_later_enabled' => true,
    ]);
    $this->ticket = TicketType::factory()->create([
        'event_id' => $this->event->id,
        'name' => 'Regular',
        'price' => 100,
        'total_capacity' => 50,
        'available_quantity' => 50,
    ]);
});

test('buyer can register now and pay later without holding seats or issuing tickets', function (): void {
    Mail::fake();
    Http::fake();
    config()->set('sms.enabled', false);

    Livewire::test(EventShow::class, ['org_slug' => $this->org->slug, 'event_slug' => $this->event->slug])
        ->set('ticketTypeId', $this->ticket->id)
        ->set('subdivisionId', $this->zone->id)
        ->set('quantity', 2)
        ->set('customerName', 'Ama Mensah')
        ->set('customerEmail', 'ama@example.com')
        ->set('customerPhone', '0244000000')
        ->set('customerPhoneConfirmation', '0244000000')
        ->set('clientTotalPesewas', PaystackFeeCalculator::grossPesewas(200.0))
        ->call('registerWithoutPaying')
        ->assertHasNoErrors()
        ->assertRedirect(route('public.tickets.show', ['order' => Order::query()->sole()->reference]));

    $order = Order::query()->sole();
    expect($order->payment_status)
        ->toBe(OrderStatus::AwaitingPayment)
        ->and($order->pay_later_fingerprint)
        ->not
        ->toBeNull()
        ->and($order->metadata['pay_later_fingerprint'] ?? null)
        ->toBe($order->pay_later_fingerprint)
        ->and($order->reservation_id)
        ->toBeNull()
        ->and((float) $order->gross_amount)
        ->toBeGreaterThan(0)
        ->and($order->metadata['registration_mode'] ?? null)
        ->toBe('pay_later')
        ->and($order->metadata['quantity'] ?? null)
        ->toBe(2)
        ->and($order->subdivision_id)
        ->toBe($this->zone->id)
        ->and($order->metadata['subdivision_id'] ?? null)
        ->toBe($this->zone->id);

    expect(Attendee::query()->count())->toBe(0);
    expect(
        \App\Models\Reservation::query()
            ->where('ticket_type_id', $this->ticket->id)
            ->where('status', 'active')
            ->count(),
    )
        ->toBe(0);
    Http::assertNothingSent();
    Mail::assertNothingOutgoing();
});

test('pay later registration rejects mismatched or empty mobile number confirmation', function (): void {
    Mail::fake();
    Http::fake();

    $component = Livewire::test(EventShow::class, [
        'org_slug' => $this->org->slug,
        'event_slug' => $this->event->slug,
    ])
        ->set('ticketTypeId', $this->ticket->id)
        ->set('subdivisionId', $this->zone->id)
        ->set('quantity', 1)
        ->set('customerName', 'Ama Mensah')
        ->set('customerEmail', 'ama@example.com')
        ->set('customerPhone', '0244000000')
        ->set('clientTotalPesewas', PaystackFeeCalculator::grossPesewas(100.0));

    $component
        ->set('customerPhoneConfirmation', '')
        ->call('registerWithoutPaying')
        ->assertHasErrors(['customerPhoneConfirmation' => 'Mobile numbers do not match.']);

    $component
        ->set('customerPhoneConfirmation', '0244000001')
        ->call('registerWithoutPaying')
        ->assertHasErrors(['customerPhoneConfirmation' => 'Mobile numbers do not match.']);

    expect(Order::query()->count())->toBe(0);
});

test('pay later registration accepts a matching confirmation in another format and stores the entered phone', function (): void {
    Mail::fake();
    Http::fake();
    config()->set('sms.enabled', false);

    Livewire::test(EventShow::class, ['org_slug' => $this->org->slug, 'event_slug' => $this->event->slug])
        ->set('ticketTypeId', $this->ticket->id)
        ->set('subdivisionId', $this->zone->id)
        ->set('quantity', 1)
        ->set('customerName', 'Ama Mensah')
        ->set('customerEmail', 'ama@example.com')
        ->set('customerPhone', '0244000000')
        ->set('customerPhoneConfirmation', '+233 24 400 0000')
        ->set('clientTotalPesewas', PaystackFeeCalculator::grossPesewas(100.0))
        ->call('registerWithoutPaying')
        ->assertHasNoErrors()
        ->assertRedirect();

    $order = Order::query()->sole();
    expect($order->customer_phone)->toBe('0244000000')->and($order->payment_status)->toBe(OrderStatus::AwaitingPayment);
});

test('event with pay-later disabled hides option and rejects direct registration', function (): void {
    $this->event->update(['pay_later_enabled' => false]);

    Livewire::test(EventShow::class, [
        'org_slug' => $this->org->slug,
        'event_slug' => $this->event->slug,
    ])->assertDontSee('data-register-pay-later', false);

    Livewire::test(EventShow::class, ['org_slug' => $this->org->slug, 'event_slug' => $this->event->slug])
        ->set('ticketTypeId', $this->ticket->id)
        ->set('subdivisionId', $this->zone->id)
        ->set('quantity', 1)
        ->set('customerName', 'Ama Mensah')
        ->set('customerEmail', 'ama@example.com')
        ->set('customerPhone', '0244000000')
        ->set('customerPhoneConfirmation', '0244000000')
        ->set('clientTotalPesewas', PaystackFeeCalculator::grossPesewas(100.0))
        ->call('registerWithoutPaying')
        ->assertHasErrors(['payment']);

    expect(Order::query()->count())->toBe(0);
});

test('pay-later button disappears after admin unchecks it in event customizer', function (): void {
    $admin = \App\Models\User::factory()->create([
        'organization_id' => $this->org->id,
        'role' => 'admin',
        'email_verified_at' => now(),
    ]);

    $this->actingAs($admin);
    \Livewire\Livewire::test(\App\Livewire\Admin\EventCustomizer::class, ['eventId' => $this->event->id])
        ->assertSet('pay_later_enabled', true)
        ->set('pay_later_enabled', false)
        ->call('saveBrandAndHero')
        ->assertHasNoErrors();

    $this->event->refresh()->load('organization');

    \Livewire\Livewire::test(EventShow::class, [
        'org_slug' => $this->org->slug,
        'event_slug' => $this->event->slug,
    ])->assertDontSeeHtml('data-register-pay-later');
});
test('existing awaiting payment order remains viewable when event later disables pay-later', function (): void {
    $order = Order::factory()
        ->awaitingPayment()
        ->create([
            'organization_id' => $this->org->id,
            'subdivision_id' => $this->zone->id,
            'customer_name' => 'Ama Mensah',
            'customer_email' => 'ama@example.com',
            'customer_phone' => '0244000000',
            'gross_amount' => 100,
            'verification_code' => 'ABC12345',
            'metadata' => [
                'event_id' => $this->event->id,
                'ticket_type_id' => $this->ticket->id,
                'ticket_type_name' => $this->ticket->name,
                'quantity' => 1,
                'registration_mode' => 'pay_later',
            ],
        ]);

    $this->event->update(['pay_later_enabled' => false]);

    $this
        ->get(route('public.tickets.show', ['order' => $order->reference]))
        ->assertOk()
        ->assertSee('ABC12345')
        ->assertSee('Registered — Payment Pending');
});

test('pay later registration rejects free orders', function (): void {
    $free = TicketType::factory()->create([
        'event_id' => $this->event->id,
        'name' => 'Free',
        'price' => 0,
        'total_capacity' => 10,
        'available_quantity' => 10,
    ]);

    Livewire::test(EventShow::class, ['org_slug' => $this->org->slug, 'event_slug' => $this->event->slug])
        ->set('ticketTypeId', $free->id)
        ->set('subdivisionId', $this->zone->id)
        ->set('quantity', 1)
        ->set('customerName', 'Ama Mensah')
        ->set('customerEmail', 'ama@example.com')
        ->set('customerPhone', '0244000000')
        ->set('customerPhoneConfirmation', '0244000000')
        ->set('clientTotalPesewas', 0)
        ->call('registerWithoutPaying')
        ->assertHasErrors(['payment']);

    expect(Order::query()->count())->toBe(0);
});

test('duplicate pay later submit reuses the same awaiting payment order', function (): void {
    Mail::fake();
    Http::fake();

    $component = Livewire::test(EventShow::class, [
        'org_slug' => $this->org->slug,
        'event_slug' => $this->event->slug,
    ])
        ->set('ticketTypeId', $this->ticket->id)
        ->set('subdivisionId', $this->zone->id)
        ->set('quantity', 2)
        ->set('customerName', 'Ama Mensah')
        ->set('customerEmail', 'ama@example.com')
        ->set('customerPhone', '0244000000')
        ->set('customerPhoneConfirmation', '0244000000')
        ->set('clientTotalPesewas', PaystackFeeCalculator::grossPesewas(200.0))
        ->call('registerWithoutPaying')
        ->assertHasNoErrors();

    $order = Order::query()->sole();
    $component->call('registerWithoutPaying')->assertHasNoErrors();

    expect(Order::query()->count())->toBe(1)->and(Order::query()->sole()->id)->toBe($order->id);
});

test('pay later registration requires the shown total', function (): void {
    Mail::fake();
    Http::fake();

    Livewire::test(EventShow::class, ['org_slug' => $this->org->slug, 'event_slug' => $this->event->slug])
        ->set('ticketTypeId', $this->ticket->id)
        ->set('subdivisionId', $this->zone->id)
        ->set('quantity', 1)
        ->set('customerName', 'Ama Mensah')
        ->set('customerEmail', 'ama@example.com')
        ->set('customerPhone', '0244000000')
        ->set('customerPhoneConfirmation', '0244000000')
        ->call('registerWithoutPaying')
        ->assertHasErrors(['clientTotalPesewas' => 'required']);

    expect(Order::query()->count())->toBe(0);
});

test('pay later registration rejects a stale total and returns the current checkout', function (): void {
    Mail::fake();
    Http::fake();
    $oldTotal = PaystackFeeCalculator::grossPesewas(200.0);
    $component = Livewire::test(EventShow::class, [
        'org_slug' => $this->org->slug,
        'event_slug' => $this->event->slug,
    ])
        ->set('ticketTypeId', $this->ticket->id)
        ->set('subdivisionId', $this->zone->id)
        ->set('quantity', 2)
        ->set('customerName', 'Ama Mensah')
        ->set('customerEmail', 'ama@example.com')
        ->set('customerPhone', '0244000000')
        ->set('customerPhoneConfirmation', '0244000000')
        ->set('clientTotalPesewas', $oldTotal);

    $this->ticket->update(['price' => 120]);

    $component
        ->call('registerWithoutPaying')
        ->assertHasErrors(['clientTotalPesewas' => EventShow::CHANGED_MESSAGE])
        ->assertDispatched(
            'checkout-refreshed',
            static fn(string $name, array $params): bool => (
                collect($params['config']['tiers'])->firstWhere('name', 'Regular')['price'] === 12_000
            ),
        );

    expect(Order::query()->count())->toBe(0);

    $component
        ->set('clientTotalPesewas', PaystackFeeCalculator::grossPesewas(240.0))
        ->call('registerWithoutPaying')
        ->assertHasNoErrors()
        ->assertRedirect(route('public.tickets.show', ['order' => Order::query()->sole()->reference]));

    expect((float) Order::query()->sole()->gross_amount)->toBe(PaystackFeeCalculator::gross(240.0));
});

test('the database rejects a second active order with the same pay-later fingerprint', function (): void {
    $active = Order::factory()
        ->awaitingPayment()
        ->create([
            'organization_id' => $this->org->id,
            'subdivision_id' => $this->zone->id,
            'pay_later_fingerprint' => 'fingerprint-db',
            'metadata' => ['registration_mode' => 'pay_later'],
        ]);

    expect(fn() => Order::factory()->create([
        'organization_id' => $this->org->id,
        'subdivision_id' => $this->zone->id,
        'payment_status' => OrderStatus::Pending,
        'pay_later_fingerprint' => 'fingerprint-db',
    ]))
        ->toThrow(UniqueConstraintViolationException::class);

    $terminal = Order::factory()->create([
        'organization_id' => $this->org->id,
        'subdivision_id' => $this->zone->id,
        'payment_status' => OrderStatus::Cancelled,
        'pay_later_fingerprint' => 'fingerprint-db',
    ]);

    expect($terminal->pay_later_fingerprint)
        ->toBe($active->pay_later_fingerprint)
        ->and(Order::query()->where('pay_later_fingerprint', 'fingerprint-db')->count())
        ->toBe(2);
});

test('a pay-later submit while the existing order is pending reuses that order', function (): void {
    Mail::fake();
    Http::fake();
    $component = Livewire::test(EventShow::class, [
        'org_slug' => $this->org->slug,
        'event_slug' => $this->event->slug,
    ])
        ->set('ticketTypeId', $this->ticket->id)
        ->set('subdivisionId', $this->zone->id)
        ->set('quantity', 1)
        ->set('customerName', 'Ama Mensah')
        ->set('customerEmail', 'ama@example.com')
        ->set('customerPhone', '0244000000')
        ->set('customerPhoneConfirmation', '0244000000')
        ->set('clientTotalPesewas', PaystackFeeCalculator::grossPesewas(100.0))
        ->call('registerWithoutPaying')
        ->assertHasNoErrors();
    $order = Order::query()->sole();
    $order->update(['payment_status' => OrderStatus::Pending]);

    $component->call('registerWithoutPaying')->assertHasNoErrors();

    expect(Order::query()->count())
        ->toBe(1)
        ->and(Order::query()->sole()->id)
        ->toBe($order->id)
        ->and(Order::query()->sole()->payment_status)
        ->toBe(OrderStatus::Pending);
});

test('a later pay-later registration can be created after the previous one closes', function (): void {
    Mail::fake();
    Http::fake();
    $component = Livewire::test(EventShow::class, [
        'org_slug' => $this->org->slug,
        'event_slug' => $this->event->slug,
    ])
        ->set('ticketTypeId', $this->ticket->id)
        ->set('subdivisionId', $this->zone->id)
        ->set('quantity', 1)
        ->set('customerName', 'Ama Mensah')
        ->set('customerEmail', 'ama@example.com')
        ->set('customerPhone', '0244000000')
        ->set('customerPhoneConfirmation', '0244000000')
        ->set('clientTotalPesewas', PaystackFeeCalculator::grossPesewas(100.0))
        ->call('registerWithoutPaying')
        ->assertHasNoErrors();
    $first = Order::query()->sole();
    $first->update(['payment_status' => OrderStatus::Cancelled]);

    $component->call('registerWithoutPaying')->assertHasNoErrors();

    expect(Order::query()->count())->toBe(2);
    $second = Order::query()->whereKeyNot($first->id)->sole();

    expect($second->pay_later_fingerprint)->toBe($first->pay_later_fingerprint);
});

test('pay-later registration queues confirmation sms with code amount and link when enabled', function (): void {
    config()->set('sms.enabled', true);
    \Illuminate\Support\Facades\Queue::fake();
    $this->event->update(['title' => 'Summit 2026']);

    Livewire::test(EventShow::class, ['org_slug' => $this->org->slug, 'event_slug' => $this->event->slug])
        ->set('ticketTypeId', $this->ticket->id)
        ->set('subdivisionId', $this->zone->id)
        ->set('quantity', 2)
        ->set('customerName', 'Ama Mensah')
        ->set('customerEmail', 'ama@example.com')
        ->set('customerPhone', '0244000000')
        ->set('customerPhoneConfirmation', '0244000000')
        ->set('clientTotalPesewas', PaystackFeeCalculator::grossPesewas(200.0))
        ->call('registerWithoutPaying')
        ->assertHasNoErrors();

    $order = Order::query()->sole();
    expect($order->verification_code)->not->toBeNull();

    \Illuminate\Support\Facades\Queue::assertPushed(
        \App\Jobs\SendPayLaterRegistrationSms::class,
        static fn(\App\Jobs\SendPayLaterRegistrationSms $job): bool => $job->orderId === $order->id,
    );
    expect($order->fresh()->metadata['pay_later_sms_queued_at'] ?? null)->not->toBeNull();
});

test('pay-later registration does not queue sms for invalid or opted out phone', function (): void {
    config()->set('sms.enabled', true);
    \Illuminate\Support\Facades\Queue::fake();
    \App\Models\SmsOptOut::query()->create([
        'organization_id' => $this->org->id,
        'phone' => '233244000000',
        'opted_out_at' => now(),
    ]);

    Livewire::test(EventShow::class, ['org_slug' => $this->org->slug, 'event_slug' => $this->event->slug])
        ->set('ticketTypeId', $this->ticket->id)
        ->set('subdivisionId', $this->zone->id)
        ->set('quantity', 1)
        ->set('customerName', 'Ama Mensah')
        ->set('customerEmail', 'ama@example.com')
        ->set('customerPhone', '0244000000')
        ->set('customerPhoneConfirmation', '0244000000')
        ->set('clientTotalPesewas', PaystackFeeCalculator::grossPesewas(100.0))
        ->call('registerWithoutPaying')
        ->assertHasNoErrors();

    \Illuminate\Support\Facades\Queue::assertNotPushed(\App\Jobs\SendPayLaterRegistrationSms::class);

    \Illuminate\Support\Facades\Queue::fake();
    Livewire::test(EventShow::class, ['org_slug' => $this->org->slug, 'event_slug' => $this->event->slug])
        ->set('ticketTypeId', $this->ticket->id)
        ->set('subdivisionId', $this->zone->id)
        ->set('quantity', 1)
        ->set('customerName', 'Ama Mensah')
        ->set('customerEmail', 'ama2@example.com')
        ->set('customerPhone', 'not-a-phone')
        ->set('customerPhoneConfirmation', 'not-a-phone')
        ->set('clientTotalPesewas', PaystackFeeCalculator::grossPesewas(100.0))
        ->call('registerWithoutPaying')
        ->assertHasNoErrors();

    \Illuminate\Support\Facades\Queue::assertNotPushed(\App\Jobs\SendPayLaterRegistrationSms::class);
});

test('pay-later registration sms failure does not block registration', function (): void {
    config()->set('sms.enabled', true);
    \Illuminate\Support\Facades\Queue::shouldReceive('connection')->andThrow(new RuntimeException('queue down'));

    Livewire::test(EventShow::class, ['org_slug' => $this->org->slug, 'event_slug' => $this->event->slug])
        ->set('ticketTypeId', $this->ticket->id)
        ->set('subdivisionId', $this->zone->id)
        ->set('quantity', 1)
        ->set('customerName', 'Ama Mensah')
        ->set('customerEmail', 'ama@example.com')
        ->set('customerPhone', '0244000000')
        ->set('customerPhoneConfirmation', '0244000000')
        ->set('clientTotalPesewas', PaystackFeeCalculator::grossPesewas(100.0))
        ->call('registerWithoutPaying')
        ->assertHasNoErrors()
        ->assertRedirect();

    expect(Order::query()->count())->toBe(1);
});

test('pay-later registration stores verification code', function (): void {
    Mail::fake();
    Http::fake();

    Livewire::test(EventShow::class, ['org_slug' => $this->org->slug, 'event_slug' => $this->event->slug])
        ->set('ticketTypeId', $this->ticket->id)
        ->set('subdivisionId', $this->zone->id)
        ->set('quantity', 1)
        ->set('customerName', 'Ama Mensah')
        ->set('customerEmail', 'ama@example.com')
        ->set('customerPhone', '0244000000')
        ->set('customerPhoneConfirmation', '0244000000')
        ->set('clientTotalPesewas', PaystackFeeCalculator::grossPesewas(100.0))
        ->call('registerWithoutPaying')
        ->assertHasNoErrors();

    expect(Order::query()->sole()->verification_code)->toMatch('/^[23456789ABCDEFGHJKLMNPQRSTUVWXYZ]{8}$/');
});
