<?php

declare(strict_types=1);

use App\Livewire\Public\EventDirectory;
use App\Models\Event;
use App\Models\Organization;
use App\Models\TicketType;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->organization = Organization::factory()->create(['slug' => 'directory-org']);
    $this->event = Event::factory()->create([
        'organization_id' => $this->organization->id,
        'slug' => 'directory-summit',
        'title' => 'Directory Summit',
        'status' => 'published',
        'is_public' => true,
        'donations_enabled' => true,
        'donation_paystack_subaccount_code' => 'ACCT_neutral123',
        'donation_min_amount' => 1000,
        'donation_suggested_amounts' => [20, 50, 100],
    ]);
    TicketType::factory()->count(5)->create(['event_id' => $this->event->id, 'price' => 50]);
});

test('directory card hides the donate action when donations are disabled', function (): void {
    $this->event->update(['donations_enabled' => false]);

    Livewire::test(EventDirectory::class)
        ->assertSee('Get Tickets')
        ->assertSee('5 tiers')
        ->assertDontSee('data-donate-open', false)
        ->assertDontSee('Support');
});

test('directory card shows the donate action beside Get Tickets when donations are enabled', function (): void {
    Livewire::test(EventDirectory::class)
        ->assertSee('Get Tickets')
        ->assertSee('5 tiers')
        ->assertSee('data-donate-open', false)
        ->assertSee('Support')
        ->assertSeeHtml('wire:id');
});

test('multiple donation-enabled directory cards mount isolated modals and one idempotent Paystack listener', function (): void {
    $second = Event::factory()->create([
        'organization_id' => $this->organization->id,
        'slug' => 'directory-gala',
        'title' => 'Directory Gala',
        'status' => 'published',
        'is_public' => true,
        'donations_enabled' => true,
        'donation_paystack_subaccount_code' => 'ACCT_neutral456',
    ]);
    $disabled = Event::factory()->create([
        'organization_id' => $this->organization->id,
        'slug' => 'directory-closed',
        'title' => 'Directory Closed',
        'status' => 'published',
        'is_public' => true,
        'donations_enabled' => false,
    ]);

    $html = Livewire::test(EventDirectory::class)
        ->assertSee('Get Tickets')
        ->assertDontSee('data-donate-open="false"', false)
        ->html();

    expect(substr_count($html, 'data-donate-open'))
        ->toBe(2)
        ->and(substr_count($html, 'data-donation-modal'))
        ->toBe(2)
        ->and(substr_count($html, 'if (!window.__donationPaystackListenerRegistered)'))
        ->toBe(2)
        ->and(substr_count($html, 'donationOpen: false'))
        ->toBe(2);

    Livewire::test(EventDirectory::class)->assertSee('Directory Closed');
});
