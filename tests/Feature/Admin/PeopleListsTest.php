<?php

declare(strict_types=1);

use App\Livewire\Admin\PaidPeople;
use App\Livewire\Admin\UnpaidPeople;
use App\Models\Order;
use App\Models\Organization;
use App\Models\Subdivision;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->org = Organization::factory()->create();
    $this->zoneA = Subdivision::factory()->create(['organization_id' => $this->org->id]);
    $this->zoneB = Subdivision::factory()->create(['organization_id' => $this->org->id]);

    Order::factory()
        ->paid()
        ->create([
            'organization_id' => $this->org->id,
            'subdivision_id' => $this->zoneA->id,
            'customer_name' => 'Alpha Paid',
        ]);
    Order::factory()
        ->paid()
        ->create([
            'organization_id' => $this->org->id,
            'subdivision_id' => $this->zoneB->id,
            'customer_name' => 'Beta Paid',
        ]);
    Order::factory()
        ->awaitingPayment()
        ->create([
            'organization_id' => $this->org->id,
            'subdivision_id' => $this->zoneA->id,
            'customer_name' => 'Alpha Unpaid',
        ]);
    Order::factory()
        ->awaitingPayment()
        ->create([
            'organization_id' => $this->org->id,
            'subdivision_id' => $this->zoneB->id,
            'customer_name' => 'Beta Unpaid',
        ]);
});

test('an organisation admin sees both zones on the paid and unpaid people pages', function (): void {
    $admin = User::factory()->create(['role' => 'admin'])->assignMembership('admin', $this->org->id);

    Livewire::actingAs($admin)->test(PaidPeople::class)->assertOk()->assertSee('Alpha Paid')->assertSee('Beta Paid');

    Livewire::actingAs($admin)
        ->test(UnpaidPeople::class)
        ->assertOk()
        ->assertSee('Alpha Unpaid')
        ->assertSee('Beta Unpaid');
});

test('a zone admin sees only their own zone on the paid and unpaid people pages', function (): void {
    $zoneAdmin = User::factory()->create([
        'role' => 'admin',
        'organization_id' => $this->org->id,
        'subdivision_id' => $this->zoneB->id,
    ]);

    Livewire::actingAs($zoneAdmin)
        ->test(PaidPeople::class)
        ->assertOk()
        ->assertSee('Beta Paid')
        ->assertDontSee('Alpha Paid');

    Livewire::actingAs($zoneAdmin)
        ->test(UnpaidPeople::class)
        ->assertOk()
        ->assertSee('Beta Unpaid')
        ->assertDontSee('Alpha Unpaid');
});
