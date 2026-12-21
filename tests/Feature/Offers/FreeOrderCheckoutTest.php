<?php

use App\Enums\OrderStatus;
use App\Livewire\Public\EventShow;
use App\Models\Event;
use App\Models\Offer;
use App\Models\Organization;
use App\Models\Subdivision;
use App\Models\TicketType;
use Livewire\Livewire;

beforeEach(function () {
    $this->organization = Organization::factory()->create([
        'name' => 'Grace Chapel',
        'slug' => 'grace-chapel-' . uniqid(),
        'subdivision_label' => 'Zone',
    ]);

    $this->zoneA = Subdivision::factory()->create([
        'organization_id' => $this->organization->id,
        'name' => 'Zone A',
        'slug' => 'zone-a-' . uniqid(),
        'paystack_subaccount_code' => 'ACCT_zonea',
    ]);

    make_zones_payable($this->organization);

    $this->event = Event::factory()->create([
        'organization_id' => $this->organization->id,
        'title' => 'Kingdom Summit 2026',
        'slug' => 'kingdom-summit-' . uniqid(),
        'status' => 'published',
    ]);

    $this->regularTicket = TicketType::factory()->create([
        'event_id' => $this->event->id,
        'name' => 'Regular Pass',
        'price' => 100.00,
        'total_capacity' => 100,
        'available_quantity' => 100,
    ]);

    $this->offer = Offer::create([
        'organization_id' => $this->organization->id,
        'event_id' => $this->event->id,
        'code' => 'FREE100',
        'name' => 'Free',
        'type' => 'percent',
        'value' => 100,
        'is_active' => true,
        'makes_free' => true,
    ]);
});

test('a 100% offer produces a free order and issues tickets without paystack', function () {
    Livewire::test(EventShow::class, [
        'org_slug' => $this->organization->slug,
        'event_slug' => $this->event->slug,
    ])
        ->set('ticketTypeId', $this->regularTicket->id)
        ->set('quantity', 1)
        ->set('subdivisionId', $this->zoneA->id)
        ->set('customerName', 'Ama Mensah')
        ->set('customerEmail', 'ama@example.com')
        ->set('customerPhone', '0244000000')
        ->set('customerPhoneConfirmation', '0244000000')
        ->set('offerCode', 'FREE100')
        ->call('applyOffer')
        ->assertHasNoErrors()
        ->set('clientTotalPesewas', 0)
        ->call('startCheckout')
        ->assertHasNoErrors();

    $order = \App\Models\Order::query()->latest('id')->first();

    expect($order)
        ->not
        ->toBeNull()
        ->and($order->payment_status)
        ->toBe(OrderStatus::Paid)
        ->and((float) $order->gross_amount)
        ->toBe(0.0)
        ->and($order->offer_id)
        ->toBe($this->offer->id);
});
