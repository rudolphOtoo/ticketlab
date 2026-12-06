<?php

declare(strict_types=1);

use App\Enums\OfferingCategory;
use App\Enums\PaymentMethod;
use App\Models\Attendee;
use App\Models\Event;
use App\Models\Order;
use App\Models\Organization;
use App\Models\Subdivision;
use App\Models\TicketType;
use App\Models\User;
use App\Models\ZoneOffering;
use App\Reports\EventFinancials;
use Carbon\CarbonImmutable;

beforeEach(function (): void {
    $this->org = Organization::factory()->create();
    $this->event = Event::factory()->create([
        'organization_id' => $this->org->id,
        'start_at' => now()->startOfDay(),
        'end_at' => now()->startOfDay(),
    ]);
    $this->tier = TicketType::factory()->create(['event_id' => $this->event->id]);
    $this->zoneA = Subdivision::factory()->create(['organization_id' => $this->org->id, 'name' => 'Zone A']);
    $this->zoneB = Subdivision::factory()->create(['organization_id' => $this->org->id, 'name' => 'Zone B']);
    $this->recorder = User::factory()->create()->assignMembership('admin', $this->org->id);

    $online = Order::factory()
        ->paid()
        ->create([
            'organization_id' => $this->org->id,
            'subdivision_id' => $this->zoneA->id,
            'gross_amount' => 100.0,
            'net_amount' => 100.0,
            'payment_method' => PaymentMethod::MobileMoney,
        ]);

    Attendee::factory()->create([
        'order_id' => $online->id,
        'organization_id' => $this->org->id,
        'subdivision_id' => $this->zoneA->id,
        'ticket_type_id' => $this->tier->id,
    ]);

    $cash = Order::factory()
        ->paid()
        ->create([
            'organization_id' => $this->org->id,
            'subdivision_id' => $this->zoneB->id,
            'gross_amount' => 40.0,
            'net_amount' => 40.0,
            'payment_method' => PaymentMethod::PhysicalCash,
        ]);

    Attendee::factory()
        ->checkedIn()
        ->create([
            'order_id' => $cash->id,
            'organization_id' => $this->org->id,
            'subdivision_id' => $this->zoneB->id,
            'ticket_type_id' => $this->tier->id,
        ]);

    record_offering(OfferingCategory::Offering, $this->zoneA->id, 25.0);
    record_offering(OfferingCategory::Seed, $this->zoneB->id, 15.0);
    record_offering(OfferingCategory::Other, null, 5.0);
});

function record_offering(OfferingCategory $category, ?int $zoneId, float $amount): void
{
    ZoneOffering::factory()->create([
        'organization_id' => test()->org->id,
        'event_id' => test()->event->id,
        'subdivision_id' => $zoneId,
        'recorded_by' => test()->recorder->id,
        'collection_date' => now()->toDateString(),
        'category' => $category,
        'amount' => $amount,
    ]);
}

test('it buckets ticket and offering money without double counting', function (): void {
    $financials = EventFinancials::for($this->org->id, $this->event->id);

    expect($financials->online())
        ->toBe(100.0)
        ->and($financials->cash())
        ->toBe(40.0)
        ->and($financials->offerings())
        ->toBe(25.0)
        ->and($financials->seeds())
        ->toBe(15.0)
        ->and($financials->other())
        ->toBe(5.0)
        ->and($financials->offeringsTotal())
        ->toBe(45.0)
        ->and($financials->grandTotal())
        ->toBe(185.0)
        ->and($financials->passes())
        ->toBe(2)
        ->and($financials->checkedIn())
        ->toBe(1)
        ->and($financials->pending())
        ->toBe(1)
        ->and($financials->turnout())
        ->toBe(0.5);

    expect($financials->buckets())->toMatchArray([
        ['key' => 'online', 'label' => 'Online Paystack Tickets', 'amount' => 100.0],
        ['key' => 'cash', 'label' => 'Gate Cash Tickets', 'amount' => 40.0],
        ['key' => 'offerings', 'label' => 'Offerings & Seeds', 'amount' => 45.0],
    ]);
});

test('zone rows carry every bucket and the total, including unzoned collections', function (): void {
    $rows = collect(EventFinancials::for($this->org->id, $this->event->id)->zoneRows)->keyBy('name');

    expect($rows->keys()->all())
        ->toBe(['Zone A', 'Zone B', 'No zone'])
        ->and($rows['Zone A']['ticket_online'])
        ->toBe(100.0)
        ->and($rows['Zone A']['offerings_total'])
        ->toBe(25.0)
        ->and($rows['Zone A']['grand_total'])
        ->toBe(125.0)
        ->and($rows['Zone B']['ticket_cash'])
        ->toBe(40.0)
        ->and($rows['Zone B']['offerings_total'])
        ->toBe(15.0)
        ->and($rows['Zone B']['grand_total'])
        ->toBe(55.0)
        ->and($rows['Zone B']['checked_in'])
        ->toBe(1)
        ->and($rows['No zone']['other'])
        ->toBe(5.0)
        ->and($rows['No zone']['grand_total'])
        ->toBe(5.0);
});

test('a zone scope only reports that zone while an explicit date narrows every bucket', function (): void {
    $zone = EventFinancials::for($this->org->id, $this->event->id, $this->zoneA->id);

    expect($zone->online())
        ->toBe(100.0)
        ->and($zone->cash())
        ->toBe(0.0)
        ->and($zone->offeringsTotal())
        ->toBe(25.0)
        ->and($zone->grandTotal())
        ->toBe(125.0)
        ->and($zone->zoneRows)
        ->toHaveCount(1)
        ->and($zone->zoneRows[0]['name'])
        ->toBe('Zone A');

    $today = EventFinancials::for($this->org->id, $this->event->id, null, CarbonImmutable::now());
    $empty = EventFinancials::for($this->org->id, $this->event->id, null, CarbonImmutable::now()->subDay());

    expect($today->grandTotal())
        ->toBe(185.0)
        ->and($today->dailyRows)
        ->toHaveCount(1)
        ->and($today->dailyRows[0]['total'])
        ->toBe(185.0)
        ->and($today->dailyRows[0]['passes'])
        ->toBe(2)
        ->and($today->dailyRows[0]['checked_in'])
        ->toBe(1)
        ->and($empty->grandTotal())
        ->toBe(0.0)
        ->and($empty->dailyRows)
        ->toHaveCount(1)
        ->and($empty->dailyRows[0]['total'])
        ->toBe(0.0);
});
