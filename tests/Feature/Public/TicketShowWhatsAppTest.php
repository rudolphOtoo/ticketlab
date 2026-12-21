<?php

declare(strict_types=1);

use App\Models\Attendee;
use App\Models\Event;
use App\Models\EventZone;
use App\Models\Order;
use App\Models\Organization;
use App\Models\Subdivision;
use App\Models\TicketType;

beforeEach(function () {
    $this->org = Organization::factory()->create(['slug' => 'gmsu', 'subdivision_label' => 'Zone']);
    $this->zone = Subdivision::factory()->create(['organization_id' => $this->org->id, 'name' => 'Cape Coast']);
    $this->event = Event::factory()->create([
        'organization_id' => $this->org->id,
        'slug' => 'convention',
        'status' => 'published',
    ]);
    EventZone::query()->create([
        'organization_id' => $this->org->id,
        'event_id' => $this->event->id,
        'subdivision_id' => $this->zone->id,
        'whatsapp_group_link' => 'https://chat.whatsapp.com/testgroup',
    ]);
    $this->tier = TicketType::factory()->create(['event_id' => $this->event->id]);
    $this->order = Order::factory()
        ->paid()
        ->create(['organization_id' => $this->org->id, 'subdivision_id' => $this->zone->id]);
    Attendee::factory()->create([
        'organization_id' => $this->org->id,
        'order_id' => $this->order->id,
        'subdivision_id' => $this->zone->id,
        'ticket_type_id' => $this->tier->id,
    ]);
});

test('pass page shows whatsapp link when set', function () {
    $this
        ->get(route('public.tickets.show', ['order' => $this->order->reference]))
        ->assertOk()
        ->assertSee('chat.whatsapp.com/testgroup');
});

test('pass page omits whatsapp link when unset', function () {
    EventZone::query()->where('subdivision_id', $this->zone->id)->update(['whatsapp_group_link' => null]);
    $this
        ->get(route('public.tickets.show', ['order' => $this->order->reference]))
        ->assertOk()
        ->assertDontSee('chat.whatsapp.com/testgroup');
});

function awaiting_payment_order(Organization $org, TicketType $tier, array $attributes = []): Order
{
    return Order::factory()
        ->awaitingPayment()
        ->create(array_merge([
            'organization_id' => $org->id,
            'customer_name' => 'Ama Mensah',
            'customer_email' => 'ama@example.com',
            'customer_phone' => '0244000000',
            'gross_amount' => 100,
            'metadata' => [
                'ticket_type_id' => $tier->id,
                'ticket_type_name' => $tier->name,
                'quantity' => 1,
                'registration_mode' => 'pay_later',
            ],
        ], $attributes));
}

test('awaiting payment pass page joins the assigned zone whatsapp group without issuing a paid pass', function () {
    $order = awaiting_payment_order($this->org, $this->tier, ['subdivision_id' => $this->zone->id]);

    $response = $this
        ->get(route('public.tickets.show', ['order' => $order->reference]))
        ->assertOk()
        ->assertSee('Join Zone WhatsApp Group')
        ->assertSee('https://chat.whatsapp.com/testgroup', false)
        ->assertSee('rel="noopener noreferrer"', false)
        ->assertSee('no seat is reserved and no QR pass is issued until payment is completed')
        ->assertDontSee('Pass ID')
        ->assertDontSee('Scan at the gate')
        ->assertDontSee('Save as PDF')
        ->assertDontSee('Download all passes')
        ->assertDontSee('data-ticket-link');

    expect(Attendee::query()->where('order_id', $order->id)->count())->toBe(0);
});

test('awaiting payment pass page resolves the zone from order metadata', function () {
    $order = awaiting_payment_order($this->org, $this->tier, [
        'subdivision_id' => null,
        'metadata' => [
            'ticket_type_id' => $this->tier->id,
            'ticket_type_name' => $this->tier->name,
            'quantity' => 1,
            'registration_mode' => 'pay_later',
            'subdivision_id' => $this->zone->id,
        ],
    ]);

    $this
        ->get(route('public.tickets.show', ['order' => $order->reference]))
        ->assertOk()
        ->assertSee('Join Zone WhatsApp Group')
        ->assertSee('https://chat.whatsapp.com/testgroup', false);
});

test('awaiting payment pass page omits whatsapp card when zone or safe link is missing', function () {
    $order = awaiting_payment_order($this->org, $this->tier, ['subdivision_id' => $this->zone->id]);

    EventZone::query()->where('event_id', $this->event->id)->update(['whatsapp_group_link' => null]);
    $this
        ->get(route('public.tickets.show', ['order' => $order->reference]))
        ->assertOk()
        ->assertDontSee('Join Zone WhatsApp Group');

    foreach ([
        'http://chat.whatsapp.com/testgroup',
        'https://evil.test/chat.whatsapp.com',
        'javascript:alert(1)',
    ] as $unsafeUrl) {
        EventZone::query()->where('event_id', $this->event->id)->update(['whatsapp_group_link' => $unsafeUrl]);
        $this
            ->get(route('public.tickets.show', ['order' => $order->reference]))
            ->assertOk()
            ->assertDontSee('Join Zone WhatsApp Group')
            ->assertDontSee($unsafeUrl, false);
    }

    EventZone::query()->where('event_id', $this->event->id)->delete();
    $this
        ->get(route('public.tickets.show', ['order' => $order->reference]))
        ->assertOk()
        ->assertDontSee('Join Zone WhatsApp Group');
});

test('paid pass page keeps the safe zone whatsapp link', function () {
    $this
        ->get(route('public.tickets.show', ['order' => $this->order->reference]))
        ->assertOk()
        ->assertSee('chat.whatsapp.com/testgroup')
        ->assertSee('rel="noopener noreferrer"', false);
});
