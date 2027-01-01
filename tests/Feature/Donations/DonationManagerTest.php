<?php

declare(strict_types=1);

use App\Enums\DonationStatus;
use App\Livewire\Admin\DonationManager;
use App\Models\Donation;
use App\Models\Event;
use App\Models\Organization;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->organization = Organization::factory()->create(['slug' => 'donation-ledger-org']);
    $this->zone = payable_zone($this->organization, 'Zone A');
    $this->admin = User::factory()->create([
        'role' => 'admin',
        'organization_id' => $this->organization->id,
        'subdivision_id' => null,
    ]);
    $this->event = Event::factory()->create([
        'organization_id' => $this->organization->id,
        'status' => 'published',
        'donations_enabled' => true,
    ]);
});

test('org-wide admin sees the standalone donation ledger with payout and SMS status', function (): void {
    $paid = Donation::query()->create([
        'event_id' => $this->event->id,
        'organization_id' => $this->organization->id,
        'reference' => 'DON-PAID1234567890',
        'paystack_reference' => 'PSK-PAID123',
        'donor_name' => 'Ama Mensah',
        'donor_email' => 'ama@example.com',
        'donor_phone' => '233244000000',
        'amount' => 5000,
        'currency' => 'GHS',
        'status' => DonationStatus::Paid,
        'paid_at' => now(),
        'sms_queued_at' => now(),
        'sms_sent_at' => now(),
        'paystack_subaccount_code' => 'ACCT_neutral123',
    ]);

    $pending = Donation::query()->create([
        'event_id' => $this->event->id,
        'organization_id' => $this->organization->id,
        'reference' => 'DON-PENDING123456',
        'donor_name' => null,
        'is_anonymous' => true,
        'donor_email' => 'anon@example.com',
        'donor_phone' => '233244000000',
        'amount' => 2000,
        'currency' => 'GHS',
        'status' => DonationStatus::Pending,
    ]);

    Livewire::actingAs($this->admin)
        ->test(DonationManager::class)
        ->assertSee('GHS 50.00')
        ->assertSee('DON-PAID1234567890')
        ->assertSee('ACCT_neutral123')
        ->assertSee('Ama Mensah')
        ->assertSee('Anonymous')
        ->assertSee('DON-PENDING123456')
        ->assertSee('Sent')
        ->assertDontSee((string) $this->zone->paystack_subaccount_code);

    expect($paid->status)->toBe(DonationStatus::Paid)->and($pending->status)->toBe(DonationStatus::Pending);
});

test('zone admins cannot open the donation ledger', function (): void {
    $zoneAdmin = User::factory()->create([
        'role' => 'admin',
        'organization_id' => $this->organization->id,
        'subdivision_id' => $this->zone->id,
    ]);

    $this->actingAs($zoneAdmin)->get(route('admin.donations'))->assertForbidden();
    Livewire::actingAs($zoneAdmin)->test(DonationManager::class)->assertForbidden();
});

test('donation ledger never includes another organisation rows', function (): void {
    $other = Organization::factory()->create();
    $otherEvent = Event::factory()->create(['organization_id' => $other->id]);
    Donation::query()->create([
        'event_id' => $otherEvent->id,
        'organization_id' => $other->id,
        'reference' => 'DON-OTHERORG12345',
        'donor_email' => 'other@example.com',
        'donor_phone' => '233244000000',
        'amount' => 9000,
        'currency' => 'GHS',
        'status' => DonationStatus::Paid,
        'paid_at' => now(),
    ]);

    Livewire::actingAs($this->admin)->test(DonationManager::class)->assertDontSee('DON-OTHERORG12345');
});
