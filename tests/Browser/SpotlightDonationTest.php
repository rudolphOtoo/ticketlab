<?php

declare(strict_types=1);

use App\Enums\DonationStatus;
use App\Models\Donation;
use App\Models\Event;
use App\Models\Organization;
use App\Models\TicketType;

beforeEach(function (): void {
    $this->org = Organization::factory()->create(['slug' => 'spotlight-org', 'name' => 'Spotlight Org']);
    payable_zone($this->org, 'Zone A');
    payable_zone($this->org, 'Zone B');
    $this->event = Event::factory()->create([
        'organization_id' => $this->org->id,
        'slug' => 'showcase',
        'status' => 'published',
        'start_at' => now()->addDays(5),
        'end_at' => now()->addDays(6),
        'donations_enabled' => true,
        'donation_paystack_subaccount_code' => 'ACCT_neutral123',
        'donation_min_amount' => 1000,
        'donation_suggested_amounts' => [20, 50, 100],
    ]);
    TicketType::factory()->create(['event_id' => $this->event->id, 'price' => 50]);
});

test('the spotlight shows Support beside Get Passes and opens the shared donation modal', function (): void {
    $page = visit('/')->resize(1440, 900)->assertNoJavaScriptErrors();

    $page
        ->assertVisible('[data-donate-open]')
        ->assertSeeIn('[data-donate-open]', 'Support')
        ->assertSee('Get Passes')
        ->assertMissing('[data-donation-modal]');

    $page->click('[data-donate-open]');

    $page
        ->assertVisible('[data-donation-modal]')
        ->assertVisible('[data-donate-submit]')
        ->assertVisible('[data-donation-presets]')
        ->assertVisible('[data-donation-custom-amount]');

    $page->keys('[data-donation-modal]', 'Escape');

    $page->assertMissing('[data-donation-modal]');
});

test('the spotlight hides Support when donations are disabled', function (): void {
    $this->event->update(['donations_enabled' => false]);

    visit('/')->assertNoJavaScriptErrors()->assertMissing('[data-donate-open]')->assertSee('Get Passes');
});

test('donating from the spotlight creates a pending neutral-subaccount donation', function (): void {
    $page = visit('/')->assertNoJavaScriptErrors();
    $page->script('window.PaystackPop = function () { return { resumeTransaction: function () {} }; };');

    $page->click('[data-donate-open]');
    $page->click('[data-donation-preset="5000"]');
    $page->type('[data-donor-name]', 'Ama Mensah');
    $page->type('[data-donor-phone]', '0244000000');
    $page->type('[data-donor-email]', 'ama@example.com');
    $page->click('[data-donate-submit]');

    $page->wait(0.5)->assertNoJavaScriptErrors();

    $donation = Donation::query()->sole();
    expect($donation->status)
        ->toBe(DonationStatus::Pending)
        ->and($donation->reference)
        ->toStartWith('DON-')
        ->and($donation->amount)
        ->toBe(5000)
        ->and($donation->paystack_subaccount_code)
        ->toBe('ACCT_neutral123')
        ->and($donation->donor_phone)
        ->toBe('233244000000');
});

test('directory cards show one scoped donation modal per event and a single Paystack listener', function (): void {
    $second = Event::factory()->create([
        'organization_id' => $this->org->id,
        'slug' => 'showcase-two',
        'status' => 'published',
        'start_at' => now()->addDays(6),
        'end_at' => now()->addDays(7),
        'donations_enabled' => true,
        'donation_paystack_subaccount_code' => 'ACCT_neutral456',
        'donation_min_amount' => 1000,
        'donation_suggested_amounts' => [20, 50, 100],
    ]);
    TicketType::factory()->count(5)->create(['event_id' => $second->id, 'price' => 40]);

    Livewire::test(\App\Livewire\Public\EventDirectory::class)
        ->assertSee('5 tiers')
        ->assertSee('Get Tickets')
        ->assertSee('data-donate-open', false);

    $page = visit('/events')->resize(1440, 900)->assertNoJavaScriptErrors();

    expect($page->script("document.querySelectorAll('[data-donate-open]').length"))
        ->toBe(2)
        ->and($page->script('window.__donationPaystackListenerRegistered'))
        ->toBe(true)
        ->and($page->script("document.querySelectorAll('[data-donation-modal]').length"))
        ->toBe(2);

    $page->script("document.querySelectorAll('[data-donate-open]')[0].click()");
    $page->wait(0.2);

    expect($page->script(
        "Array.from(document.querySelectorAll('[data-donation-modal]')).filter(el => getComputedStyle(el).display !== 'none').length",
    ))
        ->toBe(1);

    $page->script(
        "document.querySelectorAll('[data-donation-modal]')[0].querySelector('[aria-label=\"Close donation form\"]').click()",
    );
    $page->wait(0.2);
    $page->script("document.querySelectorAll('[data-donate-open]')[1].click()");
    $page->wait(0.2);

    expect($page->script(
        "Array.from(document.querySelectorAll('[data-donation-modal]')).filter(el => getComputedStyle(el).display !== 'none').length",
    ))
        ->toBe(1)
        ->and($page->script(
            "Array.from(document.querySelectorAll('[data-donation-modal]')).findIndex(el => getComputedStyle(el).display !== 'none')",
        ))
        ->toBe(1);

    $page->assertNoJavaScriptErrors();
});

test('directory cards hide Support when donations are disabled', function (): void {
    $this->event->update(['donations_enabled' => false]);

    visit('/events')->assertNoJavaScriptErrors()->assertSee('Get Tickets')->assertMissing('[data-donate-open]');
});
