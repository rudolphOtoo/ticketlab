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
    $tier = TicketType::factory()->create(['event_id' => $this->event->id]);
    $this->order = Order::factory()
        ->paid()
        ->create(['organization_id' => $this->org->id, 'subdivision_id' => $this->zone->id]);
    Attendee::factory()->create([
        'organization_id' => $this->org->id,
        'order_id' => $this->order->id,
        'subdivision_id' => $this->zone->id,
        'ticket_type_id' => $tier->id,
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
