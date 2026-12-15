<?php

declare(strict_types=1);

use App\Enums\OrderStatus;
use App\Livewire\Public\TicketShow;
use App\Models\Attendee;
use App\Models\Event;
use App\Models\Order;
use App\Models\Organization;
use App\Models\TicketType;
use App\Services\Reservation\TicketReservationService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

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
            'gross_amount' => 100,
            'fee_amount' => 0,
            'net_amount' => 100,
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
            'gross_amount' => 100,
            'fee_amount' => 0,
            'net_amount' => 100,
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
