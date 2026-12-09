<?php

declare(strict_types=1);

use App\Enums\OrderStatus;
use App\Livewire\Admin\ZonePayouts;
use App\Livewire\Public\EventShow;
use App\Livewire\Public\TicketShow;
use App\Models\Event;
use App\Models\Order;
use App\Models\Organization;
use App\Models\Subdivision;
use App\Models\TicketType;
use App\Models\User;
use App\Services\Payment\OrderFulfillmentService;
use Illuminate\Support\Facades\Log;
use Livewire\Livewire;

it('fulfills a free/discounted order without opening Paystack and keeps fees at zero', function (): void {
    $organization = Organization::factory()->create([
        'slug' => 'free-org',
        'name' => 'Free Org',
        'subdivision_label' => 'Zone',
    ]);
    $zone = Subdivision::factory()->create([
        'organization_id' => $organization->id,
        'name' => 'Main Zone',
        'paystack_subaccount_code' => null,
    ]);
    $event = Event::factory()->create([
        'organization_id' => $organization->id,
        'slug' => 'free-event',
        'title' => 'Free Event',
    ]);
    $ticket = TicketType::factory()->create([
        'event_id' => $event->id,
        'name' => 'Free',
        'price' => 0,
        'total_capacity' => 50,
        'available_quantity' => 50,
    ]);

    $component = Livewire::test(EventShow::class, ['org_slug' => $organization->slug, 'event_slug' => $event->slug])
        ->set('ticketTypeId', $ticket->id)
        ->set('quantity', 2)
        ->set('subdivisionId', $zone->id)
        ->set('clientTotalPesewas', 0)
        ->set('customerName', 'Free Buyer')
        ->set('customerEmail', 'free@example.com')
        ->set('customerPhone', '0240000000')
        ->call('startCheckout');

    $order = Order::query()->sole();
    $component->assertRedirect(route('public.tickets.show', ['order' => $order->reference]));

    expect($order->payment_status)
        ->toBe(OrderStatus::Paid)
        ->and($order->gross_pesewas)
        ->toBe(0)
        ->and((string) $order->subtotal_amount)
        ->toBe('0.00')
        ->and((string) $order->processing_fee_amount)
        ->toBe('0.00')
        ->and((string) $order->total_charged_amount)
        ->toBe('0.00')
        ->and((string) $order->fee_amount)
        ->toBe('0.00')
        ->and($order->metadata['payment_reference'] ?? null)
        ->toBe($order->reference);
});

it('persists actual Paystack fee/share columns and logs material fee variance without blocking settlement', function (): void {
    Log::spy();

    $organization = Organization::factory()->create(['slug' => 'fee-audit', 'name' => 'Fee Audit']);
    $zone = Subdivision::factory()->create([
        'organization_id' => $organization->id,
        'name' => 'Zone A',
        'paystack_subaccount_code' => 'ACCT_zoneA',
    ]);
    $event = Event::factory()->create(['organization_id' => $organization->id, 'slug' => 'fee-audit-event']);
    $ticket = TicketType::factory()->create([
        'event_id' => $event->id,
        'name' => 'Standard',
        'price' => 50,
        'total_capacity' => 10,
        'available_quantity' => 10,
    ]);
    $reservation = \App\Models\Reservation::factory()->create([
        'organization_id' => $organization->id,
        'ticket_type_id' => $ticket->id,
        'subdivision_id' => $zone->id,
        'quantity' => 1,
        'status' => \App\Enums\ReservationStatus::Active,
        'expires_at' => now()->addMinutes(10),
    ]);

    $order = Order::factory()->create([
        'organization_id' => $organization->id,
        'subdivision_id' => $zone->id,
        'reservation_id' => $reservation->id,
        'reference' => 'TKT-FEE-AUDIT',
        'gross_amount' => 51.53,
        'net_amount' => 50.00,
        'subtotal_amount' => 50.00,
        'processing_fee_amount' => 1.53,
        'fee_amount' => 1.53,
        'total_charged_amount' => 51.53,
        'currency' => 'GHS',
        'payment_status' => OrderStatus::Pending,
        'payout_subaccount_code' => 'ACCT_zoneA',
        'metadata' => [
            'ticket_type_id' => $ticket->id,
            'ticket_type_name' => $ticket->name,
            'quantity' => 1,
            'reservation_reference' => $reservation->reference,
            'paystack' => ['reference' => 'TKT-FEE-AUDIT'],
        ],
    ]);

    $payment = [
        'status' => 'success',
        'reference' => 'TKT-FEE-AUDIT',
        'amount' => 5153,
        'currency' => 'GHS',
        'channel' => 'mobile_money',
        'fees' => 170,
        'fees_split' => ['subaccount' => 5000, 'integration' => 153],
        'subaccount' => ['subaccount_code' => 'ACCT_zoneA'],
    ];

    $fulfilled = app(OrderFulfillmentService::class)->fulfill($order, $payment);

    expect($fulfilled->payment_status)
        ->toBe(OrderStatus::Paid)
        ->and($fulfilled->actual_paystack_fee_pesewas)
        ->toBe(170)
        ->and((string) $fulfilled->actual_paystack_fee_amount)
        ->toBe('1.70')
        ->and($fulfilled->actual_payout_share_pesewas)
        ->toBe(5000)
        ->and($fulfilled->actual_platform_share_pesewas)
        ->toBe(153)
        ->and($fulfilled->metadata['gateway_fee_pesewas'] ?? null)
        ->toBe(170);

    Log::shouldHaveReceived('warning')
        ->withArgs(function (string $message, array $context): bool {
            return (
                $message === 'Paystack actual fee differs from quoted processing fee.'
                && $context['quoted_processing_fee_pesewas'] === 153
                && $context['actual_paystack_fee_pesewas'] === 170
            );
        })
        ->once();
});

it('renders itemized fee breakdowns on checkout, ticket, and payout surfaces with legacy fallbacks', function (): void {
    $organization = Organization::factory()->create([
        'slug' => 'fee-ui',
        'name' => 'Fee UI',
        'subdivision_label' => 'Zone',
    ]);
    $zone = payable_zone($organization, 'Zone A');
    $event = Event::factory()->create([
        'organization_id' => $organization->id,
        'slug' => 'fee-event',
        'title' => 'Fee Event',
        'venue' => 'Hall',
    ]);
    $ticket = TicketType::factory()->create([
        'event_id' => $event->id,
        'name' => 'Standard',
        'price' => 50,
        'total_capacity' => 20,
        'available_quantity' => 20,
    ]);

    Livewire::test(EventShow::class, ['org_slug' => $organization->slug, 'event_slug' => $event->slug])
        ->set('ticketTypeId', $ticket->id)
        ->set('quantity', 1)
        ->assertSee('Ticket Subtotal')
        ->assertSee('Processing Fee')
        ->assertSee('Total Payable')
        ->assertSee('Processing fee covers Paystack charges so the organizer receives their ticket amount.');

    $legacyOrder = Order::factory()
        ->paid()
        ->create([
            'organization_id' => $organization->id,
            'subdivision_id' => $zone->id,
            'subtotal_amount' => null,
            'platform_fee_amount' => 0,
            'processing_fee_amount' => 1.00,
            'total_charged_amount' => null,
            'gross_amount' => 51.00,
            'net_amount' => 50.00,
            'fee_amount' => 1.00,
            'currency' => 'GHS',
        ]);
    $attendee = \App\Models\Attendee::factory()->create([
        'order_id' => $legacyOrder->id,
        'ticket_type_id' => $ticket->id,
        'name' => 'Legacy Buyer',
        'email' => 'legacy@example.com',
        'subdivision_id' => $zone->id,
    ]);

    Livewire::test(TicketShow::class, ['order' => $legacyOrder])
        ->assertSee('Payment summary')
        ->assertSee('Ticket subtotal')
        ->assertSee('Processing fee')
        ->assertSee('Total paid')
        ->assertSee('GHS 50.00')
        ->assertSee('GHS 1.00')
        ->assertSee('GHS 51.00');

    $owner = User::factory()->create(['organization_id' => $organization->id, 'subdivision_id' => null]);
    $owner->assignMembership('admin', $organization->id);
    $this->actingAs($owner);
    Livewire::test(ZonePayouts::class)
        ->assertSee('Zone Payouts')
        ->assertSee('Settled to subaccounts')
        ->assertSee('Owed to zones');

    expect($attendee->exists)->toBeTrue();
});
