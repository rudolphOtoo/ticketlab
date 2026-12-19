<?php

declare(strict_types=1);

use App\Livewire\Public\EventShow;
use App\Models\Event;
use App\Models\Offer;
use App\Models\Organization;
use App\Models\Subdivision;
use App\Models\TicketType;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->organization = Organization::factory()->create([
        'subdivision_label' => 'Zone',
    ]);

    Subdivision::factory()->create([
        'organization_id' => $this->organization->id,
        'paystack_subaccount_code' => 'ACCT_zonea',
    ]);

    make_zones_payable($this->organization);

    $this->event = Event::factory()->create([
        'organization_id' => $this->organization->id,
        'status' => 'published',
    ]);

    TicketType::factory()->create([
        'event_id' => $this->event->id,
        'price' => 100.00,
        'total_capacity' => 100,
        'available_quantity' => 100,
    ]);
});

function discount_offer(Organization $organization, ?int $eventId, array $attributes = []): Offer
{
    return Offer::create([
        'organization_id' => $organization->id,
        'event_id' => $eventId,
        'code' => 'SAVE10',
        'name' => 'Save 10',
        'type' => 'percent',
        'value' => 10,
        'is_active' => true,
        ...$attributes,
    ]);
}

function public_event_page(Organization $organization, Event $event): Testable
{
    return Livewire::test(EventShow::class, [
        'org_slug' => $organization->slug,
        'event_slug' => $event->slug,
    ]);
}

test('the offer code field is hidden when the organisation has no offer codes', function (): void {
    public_event_page($this->organization, $this->event)->assertOk()->assertDontSee('Offer code');
});

test('the offer code field is hidden when only inactive, expired, used-up or other-event offers exist', function (): void {
    $otherEvent = Event::factory()->create([
        'organization_id' => $this->organization->id,
        'status' => 'published',
    ]);

    discount_offer($this->organization, null, ['code' => 'INACTIVE', 'is_active' => false]);
    discount_offer($this->organization, null, ['code' => 'EXPIRED', 'ends_at' => now()->subDay()]);
    discount_offer($this->organization, null, ['code' => 'USEDUP', 'max_uses' => 1, 'uses_count' => 1]);
    discount_offer($this->organization, $otherEvent->id, ['code' => 'OTHERONLY']);

    public_event_page($this->organization, $this->event)->assertOk()->assertDontSee('Offer code');
});

test('the offer code field shows when an active code exists for the event', function (): void {
    discount_offer($this->organization, $this->event->id);

    public_event_page($this->organization, $this->event)->assertOk()->assertSee('Offer code');
});

test('the offer code field shows when an active organisation-wide code exists', function (): void {
    discount_offer($this->organization, null);

    public_event_page($this->organization, $this->event)->assertOk()->assertSee('Offer code');
});
