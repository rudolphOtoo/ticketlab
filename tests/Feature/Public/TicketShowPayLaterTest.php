<?php

declare(strict_types=1);

use App\Enums\OrderStatus;
use App\Enums\ReservationStatus;
use App\Livewire\Public\TicketShow;
use App\Models\Attendee;
use App\Models\Event;
use App\Models\Offer;
use App\Models\OfferRedemption;
use App\Models\Order;
use App\Models\Organization;
use App\Models\Reservation;
use App\Models\TicketType;
use App\Services\Payment\OrderFulfillmentException;
use App\Services\Payment\PaystackGateway;
use App\Services\PaystackFeeCalculator;
use App\Services\Reservation\TicketReservationService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

/**
 * @return array{org: Organization, zone: App\Models\Subdivision, ticket: TicketType, order: Order}
 */
function make_pay_later_ticket_page(): array
{
    $org = Organization::factory()->create(['slug' => 'grace']);
    $zone = payable_zone($org, 'Main');
    $event = Event::factory()->create([
        'organization_id' => $org->id,
        'title' => 'Summit',
        'slug' => 'summit',
        'status' => 'published',
    ]);
    $ticket = TicketType::factory()->create([
        'event_id' => $event->id,
        'name' => 'Regular',
        'price' => 100,
        'total_capacity' => 50,
        'available_quantity' => 50,
    ]);
    $breakdown = PaystackFeeCalculator::breakdown(100.0, 0);
    $order = Order::factory()
        ->awaitingPayment()
        ->create([
            'organization_id' => $org->id,
            'subdivision_id' => $zone->id,
            'customer_name' => 'Ama Mensah',
            'customer_email' => 'ama@example.com',
            'customer_phone' => '0244000000',
            'gross_amount' => $breakdown['gross'],
            'fee_amount' => $breakdown['processing_fee'],
            'net_amount' => $breakdown['net'],
            'discount_amount' => 0,
            'original_gross_amount' => $breakdown['gross'],
            'metadata' => [
                'ticket_type_id' => $ticket->id,
                'ticket_type_name' => $ticket->name,
                'quantity' => 1,
                'registration_mode' => 'pay_later',
                'unit_price' => 100,
                'platform_fee' => 0,
                'discount_amount' => 0,
                'original_gross' => $breakdown['gross'],
            ],
        ]);

    return ['org' => $org, 'zone' => $zone, 'ticket' => $ticket, 'order' => $order];
}

function fake_paystack_checkout(?Closure $verify = null): void
{
    Http::fake([
        'api.paystack.co/transaction/verify/*' => $verify ?? static function (Request $request) {
            $reference = rawurldecode((string) basename((string) parse_url($request->url(), PHP_URL_PATH)));

            return Http::response([
                'status' => true,
                'data' => ['reference' => $reference, 'status' => 'abandoned'],
            ], 200);
        },
    ]);
}

function paystack_initialize_count(): int
{
    return Http::recorded(static fn(Request $request): bool => str_contains(
        $request->url(),
        '/transaction/initialize',
    ))->count();
}

function paystack_verify_count(): int
{
    return Http::recorded(static fn(Request $request): bool => str_contains(
        $request->url(),
        '/transaction/verify/',
    ))->count();
}

test('awaiting payment ticket page shows registration pending state and no pass', function (): void {
    $org = Organization::factory()->create(['slug' => 'grace']);
    $event = Event::factory()->create([
        'organization_id' => $org->id,
        'title' => 'Summit',
        'slug' => 'summit',
        'status' => 'published',
    ]);
    $ticket = TicketType::factory()->create(['event_id' => $event->id, 'name' => 'Regular', 'price' => 100]);

    $order = Order::factory()
        ->awaitingPayment()
        ->create([
            'organization_id' => $org->id,
            'customer_name' => 'Ama Mensah',
            'customer_email' => 'ama@example.com',
            'customer_phone' => '0244000000',
            'gross_amount' => 100,
            'metadata' => [
                'ticket_type_id' => $ticket->id,
                'ticket_type_name' => $ticket->name,
                'quantity' => 1,
                'registration_mode' => 'pay_later',
            ],
        ]);

    Livewire::test(TicketShow::class, ['order' => $order])
        ->assertSee('Registered — Payment Pending')
        ->assertSee('Pay now')
        ->assertDontSee('Your pass is ready')
        ->assertDontSee('Download all passes');

    expect(Attendee::query()->where('order_id', $order->id)->count())->toBe(0);
});

test('pay now moves awaiting payment order to pending and opens paystack', function (): void {
    Http::fake([
        'https://api.paystack.co/transaction/initialize' => Http::response([
            'status' => true,
            'data' => [
                'authorization_url' => 'https://checkout.paystack.com/test',
                'access_code' => 'access_test_123',
                'reference' => 'ref_test_123',
            ],
        ], 200),
    ]);

    $org = Organization::factory()->create(['slug' => 'grace']);
    $zone = payable_zone($org, 'Main');
    $event = Event::factory()->create([
        'organization_id' => $org->id,
        'title' => 'Summit',
        'slug' => 'summit',
        'status' => 'published',
    ]);
    $ticket = TicketType::factory()->create([
        'event_id' => $event->id,
        'name' => 'Regular',
        'price' => 100,
        'total_capacity' => 50,
        'available_quantity' => 50,
    ]);

    $order = Order::factory()
        ->awaitingPayment()
        ->create([
            'organization_id' => $org->id,
            'subdivision_id' => $zone->id,
            'customer_name' => 'Ama Mensah',
            'customer_email' => 'ama@example.com',
            'customer_phone' => '0244000000',
            'gross_amount' => PaystackFeeCalculator::gross(100.0),
            'fee_amount' => PaystackFeeCalculator::breakdown(100.0)['processing_fee'],
            'net_amount' => 100,
            'original_gross_amount' => PaystackFeeCalculator::gross(100.0),
            'metadata' => [
                'ticket_type_id' => $ticket->id,
                'ticket_type_name' => $ticket->name,
                'quantity' => 1,
                'registration_mode' => 'pay_later',
            ],
        ]);

    Livewire::test(TicketShow::class, ['order' => $order])->call('payNow')->assertDispatched('open-paystack');

    $order->refresh();
    expect($order->payment_status)
        ->toBe(OrderStatus::Pending)
        ->and($order->reservation_id)
        ->not->toBeNull()->and($order->metadata['paystack']['reference'] ?? null)
        ->not->toBeNull();

    expect(
        \App\Models\Reservation::query()
            ->where('ticket_type_id', $ticket->id)
            ->where('status', 'active')
            ->sum('quantity'),
    )
        ->toBe(1);
    expect(Attendee::query()->where('order_id', $order->id)->count())->toBe(0);
});

test('paystack callback on ticket page fulfills a pay later order', function (): void {
    Mail::fake();
    config()->set('sms.enabled', false);

    $org = Organization::factory()->create(['slug' => 'grace']);
    $zone = payable_zone($org, 'Main');
    $event = Event::factory()->create([
        'organization_id' => $org->id,
        'title' => 'Summit',
        'slug' => 'summit',
        'status' => 'published',
    ]);
    $ticket = TicketType::factory()->create([
        'event_id' => $event->id,
        'name' => 'Regular',
        'price' => 100,
        'total_capacity' => 50,
        'available_quantity' => 50,
    ]);
    $order = Order::factory()
        ->awaitingPayment()
        ->create([
            'organization_id' => $org->id,
            'subdivision_id' => $zone->id,
            'customer_name' => 'Ama Mensah',
            'customer_email' => 'ama@example.com',
            'customer_phone' => '0244000000',
            'gross_amount' => PaystackFeeCalculator::gross(100.0),
            'fee_amount' => PaystackFeeCalculator::breakdown(100.0)['processing_fee'],
            'net_amount' => 100,
            'original_gross_amount' => PaystackFeeCalculator::gross(100.0),
            'metadata' => [
                'ticket_type_id' => $ticket->id,
                'ticket_type_name' => $ticket->name,
                'quantity' => 1,
                'registration_mode' => 'pay_later',
            ],
        ]);

    Http::fake([
        'api.paystack.co/transaction/initialize' => Http::response([
            'status' => true,
            'data' => [
                'authorization_url' => 'https://checkout.paystack.com/test',
                'access_code' => 'access_test_callback',
                'reference' => 'ref_callback_123',
            ],
        ], 200),
        'api.paystack.co/transaction/verify/*' => static function () use ($order) {
            $fresh = $order->fresh();

            return Http::response([
                'status' => true,
                'data' => [
                    'reference' => $fresh->gatewayReference(),
                    'status' => 'success',
                    'amount' => $fresh->gross_pesewas,
                    'currency' => 'GHS',
                    'channel' => 'mobile_money',
                    ...paystack_routing($fresh),
                ],
            ], 200);
        },
    ]);

    Livewire::test(TicketShow::class, ['order' => $order])->call('payNow')->assertDispatched('open-paystack');

    $reference = $order->fresh()->gatewayReference();

    Livewire::test(TicketShow::class, ['order' => $order->fresh()])
        ->call('paymentCompleted', $reference)
        ->assertRedirect(route('public.tickets.show', ['order' => $order->reference]));

    $order->refresh();
    expect($order->payment_status)
        ->toBe(OrderStatus::Paid)
        ->and(Attendee::query()->where('order_id', $order->id)->count())
        ->toBe(1);
});

test('pay later retry after the seat hold expires starts a fresh attempt and keeps the order reference', function (): void {
    ['order' => $order, 'ticket' => $ticket] = make_pay_later_ticket_page();
    fake_paystack_checkout();

    Livewire::test(TicketShow::class, ['order' => $order])->call('payNow')->assertDispatched('open-paystack');

    $order->refresh();
    $orderReference = $order->reference;
    $oldHold = Reservation::query()->findOrFail($order->reservation_id);

    expect($order->payment_status)
        ->toBe(OrderStatus::Pending)
        ->and($order->metadata['paystack']['reference'] ?? null)
        ->toBe($orderReference)
        ->and($ticket->fresh()->available_quantity)
        ->toBe(49);

    $this->travel(16)->minutes();

    Livewire::test(TicketShow::class, ['order' => $order->fresh()])
        ->call('payNow')
        ->assertSet('paymentMessage', null)
        ->assertDispatched(
            'open-paystack',
            accessCode: 'ac_' . substr(sha1($orderReference . '.2'), 0, 12),
            reference: $orderReference . '.2',
        );

    $order->refresh();
    $newHold = Reservation::query()->findOrFail($order->reservation_id);

    expect($order->reference)
        ->toBe($orderReference)
        ->and($order->payment_status)
        ->toBe(OrderStatus::Pending)
        ->and($newHold->id)
        ->not
        ->toBe($oldHold->id)
        ->and($newHold->status)
        ->toBe(ReservationStatus::Active)
        ->and($oldHold->fresh()->status)
        ->toBe(ReservationStatus::Expired)
        ->and($order->metadata['paystack']['reference'] ?? null)
        ->toBe($orderReference . '.2')
        ->and((int) ($order->metadata['reservation_id'] ?? 0))
        ->toBe($newHold->id)
        ->and($ticket->fresh()->available_quantity)
        ->toBe(49)
        ->and(paystack_initialize_count())
        ->toBe(2)
        ->and(paystack_verify_count())
        ->toBe(1);
});

test('cancel then retry with a live hold reuses the transaction and keeps the order reference', function (): void {
    ['order' => $order, 'ticket' => $ticket] = make_pay_later_ticket_page();
    fake_paystack_checkout();

    $page = Livewire::test(TicketShow::class, ['order' => $order]);
    $page->call('payNow')->assertDispatched('open-paystack');

    $order->refresh();
    $orderReference = $order->reference;
    $reservationId = $order->reservation_id;
    $paystackReference = $order->metadata['paystack']['reference'] ?? null;
    $accessCode = $order->metadata['paystack']['access_code'] ?? null;

    $page
        ->call('paymentCancelled')
        ->assertSet('paymentMessage', 'Payment cancelled. Your registration is still saved. You can pay when ready.')
        ->call('payNow')
        ->assertSet('paymentMessage', null)
        ->assertDispatched('open-paystack', accessCode: $accessCode, reference: $paystackReference);

    $order->refresh();

    expect($order->reference)
        ->toBe($orderReference)
        ->and($order->payment_status)
        ->toBe(OrderStatus::Pending)
        ->and($order->reservation_id)
        ->toBe($reservationId)
        ->and($order->metadata['paystack']['reference'] ?? null)
        ->toBe($paystackReference)
        ->and(paystack_initialize_count())
        ->toBe(1)
        ->and($ticket->fresh()->available_quantity)
        ->toBe(49);
});

test('double click with a live hold reuses one Paystack transaction', function (): void {
    ['order' => $order, 'ticket' => $ticket] = make_pay_later_ticket_page();
    fake_paystack_checkout();

    $page = Livewire::test(TicketShow::class, ['order' => $order]);
    $page->call('payNow')->assertDispatched('open-paystack');

    $order->refresh();
    $reference = $order->metadata['paystack']['reference'] ?? null;
    $accessCode = $order->metadata['paystack']['access_code'] ?? null;

    $page->call('payNow')->assertDispatched('open-paystack', accessCode: $accessCode, reference: $reference);

    $order->refresh();

    expect(paystack_initialize_count())
        ->toBe(1)
        ->and($order->metadata['paystack']['access_code'] ?? null)
        ->toBe($accessCode)
        ->and(Reservation::query()->where('status', ReservationStatus::Active)->count())
        ->toBe(1)
        ->and($ticket->fresh()->available_quantity)
        ->toBe(49);
});

test('two pay-later registrations in one session get separate holds and do not change each other', function (): void {
    ['org' => $org, 'zone' => $firstZone, 'ticket' => $ticket, 'order' => $first] = make_pay_later_ticket_page();
    $secondZone = payable_zone($org, 'Second');
    $secondBreakdown = PaystackFeeCalculator::breakdown(200.0, 0);
    $second = Order::factory()
        ->awaitingPayment()
        ->create([
            'organization_id' => $org->id,
            'subdivision_id' => $secondZone->id,
            'customer_name' => 'Kofi Mensah',
            'customer_email' => 'kofi@example.com',
            'customer_phone' => '0244111111',
            'gross_amount' => $secondBreakdown['gross'],
            'fee_amount' => $secondBreakdown['processing_fee'],
            'net_amount' => $secondBreakdown['net'],
            'discount_amount' => 0,
            'original_gross_amount' => $secondBreakdown['gross'],
            'metadata' => [
                'ticket_type_id' => $ticket->id,
                'ticket_type_name' => $ticket->name,
                'quantity' => 2,
                'registration_mode' => 'pay_later',
                'unit_price' => 100,
                'platform_fee' => 0,
                'discount_amount' => 0,
                'original_gross' => $secondBreakdown['gross'],
            ],
        ]);
    fake_paystack_checkout();

    Livewire::test(TicketShow::class, ['order' => $first])->call('payNow')->assertDispatched('open-paystack');

    $first->refresh();
    $firstHold = Reservation::query()->findOrFail($first->reservation_id);
    $firstReference = $first->metadata['paystack']['reference'] ?? null;
    $firstGrossPesewas = $first->gross_pesewas;

    Livewire::test(TicketShow::class, ['order' => $second])->call('payNow')->assertDispatched('open-paystack');

    $first->refresh();
    $second->refresh();
    $secondHold = Reservation::query()->findOrFail($second->reservation_id);
    $initializes = collect(Http::recorded())
        ->map(static fn(array $pair) => $pair[0])
        ->filter(static fn(Request $request): bool => str_contains($request->url(), '/transaction/initialize'))
        ->values();

    expect($secondHold->id)
        ->not
        ->toBe($firstHold->id)
        ->and($firstHold->fresh()->quantity)
        ->toBe(1)
        ->and($firstHold->fresh()->subdivision_id)
        ->toBe($firstZone->id)
        ->and($firstHold->fresh()->status)
        ->toBe(ReservationStatus::Active)
        ->and($secondHold->status)
        ->toBe(ReservationStatus::Active)
        ->and($secondHold->quantity)
        ->toBe(2)
        ->and($secondHold->subdivision_id)
        ->toBe($secondZone->id)
        ->and($first->reservation_id)
        ->toBe($firstHold->id)
        ->and((int) ($first->metadata['quantity'] ?? 0))
        ->toBe(1)
        ->and((int) ($first->metadata['reservation_id'] ?? 0))
        ->toBe($firstHold->id)
        ->and($first->metadata['paystack']['reference'] ?? null)
        ->toBe($firstReference)
        ->and($first->gross_pesewas)
        ->toBe($firstGrossPesewas)
        ->and($ticket->fresh()->available_quantity)
        ->toBe(47)
        ->and($initializes)
        ->toHaveCount(2)
        ->and($initializes[0]['amount'])
        ->toBe($firstGrossPesewas)
        ->and($initializes[1]['amount'])
        ->toBe(PaystackFeeCalculator::toPesewas($secondBreakdown['gross']));
});

test('order-owned holds ignore session reuse and reuse only the same order hold', function (): void {
    ['org' => $org, 'zone' => $zone, 'ticket' => $ticket, 'order' => $first] = make_pay_later_ticket_page();
    $second = Order::factory()
        ->awaitingPayment()
        ->create([
            'organization_id' => $org->id,
            'subdivision_id' => $zone->id,
            'customer_name' => 'Kofi Mensah',
            'customer_email' => 'kofi@example.com',
            'customer_phone' => '0244111111',
            'gross_amount' => 200,
            'fee_amount' => 0,
            'net_amount' => 200,
            'metadata' => [
                'ticket_type_id' => $ticket->id,
                'ticket_type_name' => $ticket->name,
                'quantity' => 2,
                'registration_mode' => 'pay_later',
            ],
        ]);

    $reservations = app(TicketReservationService::class);
    $firstHold = $reservations->holdForOrder($first, $ticket, 1, 'shared-session', $zone->id);
    $secondHold = $reservations->holdForOrder($second, $ticket, 2, 'shared-session', $zone->id);
    $again = $reservations->holdForOrder($first->fresh(), $ticket, 1, 'shared-session', $zone->id);

    expect($firstHold->id)
        ->not
        ->toBe($secondHold->id)
        ->and($again->id)
        ->toBe($firstHold->id)
        ->and($first->fresh()->reservation_id)
        ->toBe($firstHold->id)
        ->and($second->fresh()->reservation_id)
        ->toBe($secondHold->id)
        ->and($ticket->fresh()->available_quantity)
        ->toBe(47);
});

test('pay-later price changes require confirmation before opening Paystack', function (float $newPrice): void {
    ['order' => $order, 'ticket' => $ticket] = make_pay_later_ticket_page();
    fake_paystack_checkout();
    $oldGross = (float) $order->gross_amount;
    $ticket->update(['price' => $newPrice]);
    $newGross = PaystackFeeCalculator::gross($newPrice, 0);
    $message = sprintf(
        'The total changed from GHS %s to GHS %s. Review the new total, then click Pay now again.',
        number_format($oldGross, 2),
        number_format($newGross, 2),
    );

    Livewire::test(TicketShow::class, ['order' => $order])
        ->call('payNow')
        ->assertSet('paymentMessage', $message)
        ->assertNotDispatched('open-paystack');

    $order->refresh();

    expect($order->payment_status)
        ->toBe(OrderStatus::AwaitingPayment)
        ->and($order->reservation_id)
        ->toBeNull()
        ->and((float) $order->gross_amount)
        ->toBe($newGross)
        ->and(paystack_initialize_count())
        ->toBe(0);

    Livewire::test(TicketShow::class, ['order' => $order->fresh()])
        ->call('payNow')
        ->assertSet('paymentMessage', null)
        ->assertDispatched('open-paystack');

    $request = collect(Http::recorded())
        ->map(static fn(array $pair) => $pair[0])
        ->first(static fn(Request $request): bool => str_contains($request->url(), '/transaction/initialize'));

    expect($order->fresh()->payment_status)
        ->toBe(OrderStatus::Pending)
        ->and($request['amount'])
        ->toBe(PaystackFeeCalculator::toPesewas($newGross));
})->with(['increase' => [120.0], 'decrease' => [80.0]]);

test('an expired, inactive, or maxed pay-later offer is dropped into a new quote for confirmation', function (array $offerChanges): void {
    ['org' => $org, 'order' => $order, 'ticket' => $ticket] = make_pay_later_ticket_page();
    $offer = Offer::create([
        'organization_id' => $org->id,
        'event_id' => $ticket->event_id,
        'code' => 'SAVE20',
        'name' => 'Save 20',
        'type' => 'percent',
        'value' => 20,
        'is_active' => true,
        'makes_free' => false,
    ]);
    $discounted = PaystackFeeCalculator::breakdown(80.0, 0);
    $originalGross = PaystackFeeCalculator::gross(100.0, 0);
    $order->forceFill([
        'offer_id' => $offer->id,
        'net_amount' => $discounted['net'],
        'fee_amount' => $discounted['processing_fee'],
        'gross_amount' => $discounted['gross'],
        'discount_amount' => 20,
        'original_gross_amount' => $originalGross,
        'metadata' => [
            ...($order->metadata ?? []),
            'discount_amount' => 20,
            'original_gross' => $originalGross,
        ],
    ])->save();
    fake_paystack_checkout();
    $oldGross = (float) $order->gross_amount;
    $newGross = $originalGross;
    $offer->update($offerChanges);
    $message = sprintf(
        'The total changed from GHS %s to GHS %s. Review the new total, then click Pay now again.',
        number_format($oldGross, 2),
        number_format($newGross, 2),
    );

    Livewire::test(TicketShow::class, ['order' => $order->fresh()])
        ->call('payNow')
        ->assertSet('paymentMessage', $message)
        ->assertNotDispatched('open-paystack');

    $order->refresh();

    expect($order->offer_id)
        ->toBeNull()
        ->and((float) $order->gross_amount)
        ->toBe($newGross)
        ->and((float) $order->discount_amount)
        ->toBe(0.0)
        ->and(paystack_initialize_count())
        ->toBe(0);

    Livewire::test(TicketShow::class, ['order' => $order->fresh()])->call('payNow')->assertDispatched('open-paystack');

    $request = collect(Http::recorded())
        ->map(static fn(array $pair) => $pair[0])
        ->first(static fn(Request $request): bool => str_contains($request->url(), '/transaction/initialize'));

    expect($request['amount'])->toBe(PaystackFeeCalculator::toPesewas($newGross));
})->with([
    'inactive' => [['is_active' => false]],
    'expired' => [['ends_at' => now()->subMinute()]],
    'maxed' => [['max_uses' => 1, 'uses_count' => 1]],
]);

test('an offer that becomes invalid before fulfilment flags review without over-redemption', function (): void {
    Mail::fake();
    config()->set('sms.enabled', false);

    ['org' => $org, 'order' => $order, 'ticket' => $ticket] = make_pay_later_ticket_page();
    $offer = Offer::create([
        'organization_id' => $org->id,
        'event_id' => $ticket->event_id,
        'code' => 'SAVE20',
        'name' => 'Save 20',
        'type' => 'percent',
        'value' => 20,
        'is_active' => true,
        'max_uses' => 5,
        'makes_free' => false,
    ]);
    $discounted = PaystackFeeCalculator::breakdown(80.0, 0);
    $originalGross = PaystackFeeCalculator::gross(100.0, 0);
    $order->forceFill([
        'offer_id' => $offer->id,
        'net_amount' => $discounted['net'],
        'fee_amount' => $discounted['processing_fee'],
        'gross_amount' => $discounted['gross'],
        'discount_amount' => 20,
        'original_gross_amount' => $originalGross,
        'metadata' => [
            ...($order->metadata ?? []),
            'discount_amount' => 20,
            'original_gross' => $originalGross,
        ],
    ])->save();
    fake_paystack_checkout();

    Livewire::test(TicketShow::class, ['order' => $order->fresh()])->call('payNow')->assertDispatched('open-paystack');

    $order->refresh();
    $offer->update(['is_active' => false]);

    expect(function () use ($order): void {
        app(PaystackGateway::class)->handleChargeSuccess([
            'reference' => $order->gatewayReference(),
            'status' => 'success',
            'amount' => $order->gross_pesewas,
            'currency' => 'GHS',
            'channel' => 'mobile_money',
            ...paystack_routing($order),
        ]);
    })->toThrow(OrderFulfillmentException::class);

    expect($order->fresh()->payment_status)
        ->toBe(OrderStatus::RequiresReview)
        ->and(Attendee::query()->where('order_id', $order->id)->count())
        ->toBe(0)
        ->and(OfferRedemption::query()->where('offer_id', $offer->id)->count())
        ->toBe(0)
        ->and($offer->fresh()->uses_count)
        ->toBe(0);
});

test('pending pay-later page shows payment not confirmed and a Pay now button', function (): void {
    ['order' => $order] = make_pay_later_ticket_page();
    fake_paystack_checkout();

    Livewire::test(TicketShow::class, ['order' => $order])->call('payNow')->assertDispatched('open-paystack');

    Livewire::test(TicketShow::class, ['order' => $order->fresh()])
        ->assertSee('We have not received payment confirmation yet.')
        ->assertSee('Pay now');
});

test('pending retry clears a missing hold column and releases the old active hold before a fresh attempt', function (): void {
    ['order' => $order, 'ticket' => $ticket] = make_pay_later_ticket_page();
    fake_paystack_checkout();

    Livewire::test(TicketShow::class, ['order' => $order])->call('payNow')->assertDispatched('open-paystack');

    $order->refresh();
    $oldHold = Reservation::query()->findOrFail($order->reservation_id);
    $order->forceFill(['reservation_id' => null])->save();

    Livewire::test(TicketShow::class, ['order' => $order->fresh()])->call('payNow')->assertDispatched('open-paystack');

    $order->refresh();
    $newHold = Reservation::query()->findOrFail($order->reservation_id);

    expect($newHold->id)
        ->not
        ->toBe($oldHold->id)
        ->and($oldHold->fresh()->status)
        ->toBe(ReservationStatus::Released)
        ->and($newHold->status)
        ->toBe(ReservationStatus::Active)
        ->and($ticket->fresh()->available_quantity)
        ->toBe(49);
});

test('pending retry is blocked while the old Paystack attempt is still ongoing', function (): void {
    ['order' => $order] = make_pay_later_ticket_page();
    fake_paystack_checkout(static function (Request $request) {
        $reference = rawurldecode((string) basename((string) parse_url($request->url(), PHP_URL_PATH)));

        return Http::response([
            'status' => true,
            'data' => ['reference' => $reference, 'status' => 'ongoing'],
        ], 200);
    });

    Livewire::test(TicketShow::class, ['order' => $order])->call('payNow')->assertDispatched('open-paystack');

    $order->refresh();
    $holdId = $order->reservation_id;
    $this->travel(16)->minutes();

    Livewire::test(TicketShow::class, ['order' => $order->fresh()])
        ->call('payNow')
        ->assertSet(
            'paymentMessage',
            'Your payment is still in progress. Do not pay again yet. Wait for Paystack to confirm it.',
        )
        ->assertNotDispatched('open-paystack');

    $order->refresh();

    expect($order->payment_status)
        ->toBe(OrderStatus::Pending)
        ->and($order->reservation_id)
        ->toBe($holdId)
        ->and($order->metadata['paystack']['reference'] ?? null)
        ->toBe($order->reference)
        ->and(paystack_initialize_count())
        ->toBe(1);
});

test('pending retry fulfils and redirects when the old attempt already succeeded', function (): void {
    Mail::fake();
    config()->set('sms.enabled', false);

    ['order' => $order] = make_pay_later_ticket_page();
    fake_paystack_checkout(static function (Request $request) use ($order) {
        $fresh = $order->fresh();
        $reference = rawurldecode((string) basename((string) parse_url($request->url(), PHP_URL_PATH)));

        return Http::response([
            'status' => true,
            'data' => [
                'reference' => $reference,
                'status' => 'success',
                'amount' => $fresh->gross_pesewas,
                'currency' => 'GHS',
                'channel' => 'mobile_money',
                ...paystack_routing($fresh),
            ],
        ], 200);
    });

    Livewire::test(TicketShow::class, ['order' => $order])->call('payNow')->assertDispatched('open-paystack');

    $order->refresh();
    $hold = Reservation::query()->findOrFail($order->reservation_id);
    $order->forceFill(['reservation_id' => null])->save();

    Livewire::test(TicketShow::class, ['order' => $order->fresh()])
        ->call('payNow')
        ->assertRedirect(route('public.tickets.show', ['order' => $order->reference]));

    $order->refresh();

    expect($order->payment_status)
        ->toBe(OrderStatus::Paid)
        ->and($order->attendees()->count())
        ->toBe(1)
        ->and($hold->fresh()->status)
        ->toBe(ReservationStatus::Fulfilled)
        ->and(paystack_initialize_count())
        ->toBe(1);
});

test('the cancelled message never says a terminal registration is saved', function (OrderStatus $status): void {
    ['order' => $order] = make_pay_later_ticket_page();
    $order->forceFill(['payment_status' => $status])->save();

    Livewire::test(TicketShow::class, ['order' => $order->fresh()])
        ->call('paymentCancelled')
        ->assertSet(
            'paymentMessage',
            'Payment cancelled. This registration is closed and cannot be paid on this page.',
        );
})->with([OrderStatus::Cancelled, OrderStatus::Failed]);
