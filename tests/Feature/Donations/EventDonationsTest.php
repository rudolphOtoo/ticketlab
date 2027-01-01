<?php

declare(strict_types=1);

use App\Enums\DonationStatus;
use App\Jobs\SendDonationAppreciationSms;
use App\Livewire\Admin\EventCustomizer;
use App\Livewire\Public\EventShow;
use App\Models\Donation;
use App\Models\Event;
use App\Models\Order;
use App\Models\Organization;
use App\Models\Subdivision;
use App\Models\User;
use App\Services\Payment\DonationCheckout;
use App\Services\Sms\Contracts\SmsGatewayInterface;
use App\Services\Sms\DonationSmsNotifier;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

function donation_admin_for(Organization $organization): User
{
    return User::factory()->create([
        'role' => 'admin',
        'organization_id' => $organization->id,
        'subdivision_id' => null,
    ]);
}

/**
 * @param array<string, mixed> $overrides
 *
 * @return array<string, mixed>
 */
function donation_charge_data(Donation $donation, array $overrides = []): array
{
    return [
        'reference' => $donation->paystack_reference,
        'status' => 'success',
        'amount' => $donation->amount,
        'currency' => $donation->currency,
        'channel' => 'mobile_money',
        'metadata' => ['type' => 'donation', 'donation_id' => $donation->id],
        'subaccount' => $donation->paystack_subaccount_code === null
            ? null
            : ['subaccount_code' => $donation->paystack_subaccount_code],
        'fees_split' => ['integration' => 150],
        ...$overrides,
    ];
}

/**
 * @param array<string, mixed> $data
 */
function post_donation_webhook(object $test, array $data): \Illuminate\Testing\TestResponse
{
    $payload = ['event' => 'charge.success', 'data' => $data];
    $body = (string) json_encode($payload);

    return $test->call(
        'POST',
        '/api/paystack/webhook',
        [],
        [],
        [],
        [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_PAYSTACK_SIGNATURE' => hash_hmac('sha512', $body, (string) config('services.paystack.secret_key')),
        ],
        $body,
    );
}

beforeEach(function (): void {
    $this->organization = Organization::factory()->create(['slug' => 'donation-org']);
    $this->zoneA = payable_zone($this->organization, 'Zone A');
    $this->zoneB = payable_zone($this->organization, 'Zone B');
    $this->admin = donation_admin_for($this->organization);
    $this->event = Event::factory()->create([
        'organization_id' => $this->organization->id,
        'slug' => 'donation-summit',
        'status' => 'published',
        'donations_enabled' => true,
        'donation_paystack_subaccount_code' => 'ACCT_neutral123',
        'donation_min_amount' => 1000,
        'donation_suggested_amounts' => [20, 50, 100],
    ]);
});

test('org admin can configure neutral donation payout, amounts and appreciation SMS template', function (): void {
    Livewire::actingAs($this->admin)
        ->test(EventCustomizer::class, ['eventId' => $this->event->id])
        ->assertSet('activeTab', 'brand')
        ->call('$set', 'activeTab', 'donations')
        ->assertSee('Neutral Paystack Subaccount / Payout Account')
        ->assertSee('data-donation-sms-studio', false)
        ->assertSee('data-sms-chip-group="donation"', false)
        ->set('donations_enabled', true)
        ->set('donation_paystack_subaccount_code', 'ACCT_donation456')
        ->set('donation_min_amount_ghs', '2.50')
        ->set('donation_suggested_amounts_ghs', '10, 25, 50')
        ->set('donation_goal_amount_ghs', '1000.00')
        ->set(
            'donation_sms_template',
            'Thanks {{donor_name}} for {{currency}} {{amount}} to {{event_title}} ({{reference}}).',
        )
        ->call('saveDonations')
        ->assertHasNoErrors();

    $event = $this->event->fresh();
    expect($event->donations_enabled)
        ->toBeTrue()
        ->and($event->donation_paystack_subaccount_code)
        ->toBe('ACCT_donation456')
        ->and($event->donation_min_amount)
        ->toBe(250)
        ->and($event->donation_suggested_amounts)
        ->toBe([10, 25, 50])
        ->and($event->donation_goal_amount)
        ->toBe(100000)
        ->and($event->donation_sms_template)
        ->toBe('Thanks {{donor_name}} for {{currency}} {{amount}} to {{event_title}} ({{reference}}).');
});

test('donation settings reject invalid subaccount codes and malformed suggested amounts', function (): void {
    Livewire::actingAs($this->admin)
        ->test(EventCustomizer::class, ['eventId' => $this->event->id])
        ->set('donation_paystack_subaccount_code', 'ACCT_ZoneA_SHOULD_NOT_BE_USED')
        ->set('donation_suggested_amounts_ghs', '10; 20; oops')
        ->call('saveDonations')
        ->assertHasErrors(['donation_paystack_subaccount_code', 'donation_suggested_amounts_ghs']);

    expect($this->event->fresh()->donation_paystack_subaccount_code)->toBe('ACCT_neutral123');
});

test('disabled donations hide the public CTA and reject a direct checkout call', function (): void {
    $this->event->update(['donations_enabled' => false]);

    Livewire::test(EventShow::class, ['org_slug' => $this->organization->slug, 'event_slug' => $this->event->slug])
        ->assertDontSee('data-donate-open')
        ->set('donationAmountPesewas', 5000)
        ->set('donorName', 'Ama Mensah')
        ->set('donorEmail', 'ama@example.com')
        ->set('donorPhone', '0244000000')
        ->call('initializeDonation')
        ->assertHasErrors('donationAmountPesewas');

    expect(Donation::query()->count())->toBe(0);
});

test('donations initialize with the neutral subaccount and never touch zone subaccounts or orders', function (): void {
    $seen = [];
    Http::fake([
        'api.paystack.co/transaction/initialize' => static function (Request $request) use (&$seen) {
            $seen = $request->data();

            return paystack_initialized($request);
        },
    ]);

    Livewire::test(EventShow::class, ['org_slug' => $this->organization->slug, 'event_slug' => $this->event->slug])
        ->assertSee('data-donate-open')
        ->set('donationAmountPesewas', 5000)
        ->set('donorName', 'Ama Mensah')
        ->set('donorEmail', 'ama@example.com')
        ->set('donorPhone', '0244000000')
        ->set('donorNote', 'Blessings')
        ->set('donationAnonymous', false)
        ->call('initializeDonation')
        ->assertHasNoErrors()
        ->assertDispatched('open-donation-paystack');

    expect($seen['subaccount'] ?? null)
        ->toBe('ACCT_neutral123')
        ->and($seen['amount'])
        ->toBe(5000)
        ->and($seen['currency'])
        ->toBe('GHS')
        ->and($seen['metadata']['type'])
        ->toBe('donation');

    $donation = Donation::query()->sole();
    expect($donation->donor_phone)
        ->toBe('233244000000')
        ->and($donation->paystack_subaccount_code)
        ->toBe('ACCT_neutral123')
        ->and($donation->status)
        ->toBe(DonationStatus::Pending)
        ->and($donation->reference)
        ->toStartWith('DON-')
        ->toHaveLength(12);

    expect(Order::query()->count())->toBe(0);
    expect(\App\Models\Attendee::query()->count())->toBe(0);
    expect(\App\Models\Reservation::query()->count())->toBe(0);
});

test('blank neutral subaccount settles into the resolved main Paystack account', function (): void {
    $this->event->update(['donation_paystack_subaccount_code' => null]);

    $seen = [];
    Http::fake([
        'api.paystack.co/transaction/initialize' => static function (Request $request) use (&$seen) {
            $seen = $request->data();

            return paystack_initialized($request);
        },
    ]);

    Livewire::test(EventShow::class, ['org_slug' => $this->organization->slug, 'event_slug' => $this->event->slug])
        ->set('donationAmountPesewas', 2000)
        ->set('donorName', 'Kofi')
        ->set('donorEmail', 'kofi@example.com')
        ->set('donorPhone', '0551234567')
        ->call('initializeDonation')
        ->assertHasNoErrors();

    expect(array_key_exists('subaccount', $seen))
        ->toBeFalse()
        ->and(Donation::query()->sole()->paystack_subaccount_code)
        ->toBeNull();
});

test('verified webhook and browser callback settle a donation once and send one appreciation SMS', function (): void {
    config()->set('sms.enabled', true);
    Queue::fake();

    Livewire::test(EventShow::class, ['org_slug' => $this->organization->slug, 'event_slug' => $this->event->slug])
        ->set('donationAmountPesewas', 5000)
        ->set('donorName', 'Ama Mensah')
        ->set('donorEmail', 'ama@example.com')
        ->set('donorPhone', '0244000000')
        ->call('initializeDonation')
        ->assertHasNoErrors();

    $donation = Donation::query()->sole();
    $data = donation_charge_data($donation);

    Http::fake([
        'api.paystack.co/transaction/verify/*' => Http::response(['status' => true, 'data' => $data]),
    ]);

    post_donation_webhook($this, $data)
        ->assertOk()
        ->assertJson(['status' => 'donation', 'donation' => $donation->reference]);

    post_donation_webhook($this, $data)
        ->assertOk()
        ->assertJson(['status' => 'donation', 'donation' => $donation->reference]);

    Livewire::test(EventShow::class, ['org_slug' => $this->organization->slug, 'event_slug' => $this->event->slug])
        ->dispatch('donation-payment-completed', reference: $donation->paystack_reference)
        ->assertSet(
            'donationFlashMessage',
            'Thank you for supporting this event. Your appreciation message is on its way.',
        );

    expect($donation->fresh()->status)
        ->toBe(DonationStatus::Paid)
        ->and($donation->fresh()->paid_at)
        ->not->toBeNull()->and($donation->fresh()->sms_queued_at)
        ->not->toBeNull()->and($donation->fresh()->sms_sent_at)->toBeNull()->and($donation->fresh()->platform_fee)->toBe(
            150,
        );

    Queue::assertPushed(SendDonationAppreciationSms::class, 1);
    Queue::assertPushedOn('transactional', SendDonationAppreciationSms::class);
    expect(Order::query()->count())->toBe(0);
});

test('amount, currency and payout account mismatches refuse to mark a donation paid', function (): void {
    Livewire::test(EventShow::class, ['org_slug' => $this->organization->slug, 'event_slug' => $this->event->slug])
        ->set('donationAmountPesewas', 5000)
        ->set('donorName', 'Ama Mensah')
        ->set('donorEmail', 'ama@example.com')
        ->set('donorPhone', '0244000000')
        ->call('initializeDonation')
        ->assertHasNoErrors();

    $donation = Donation::query()->sole();
    $cases = [
        donation_charge_data($donation, ['amount' => 4000]),
        donation_charge_data($donation, ['currency' => 'USD']),
        donation_charge_data($donation, ['subaccount' => ['subaccount_code' => 'ACCT_some_other_account']]),
    ];

    foreach ($cases as $payload) {
        Http::fake([
            'api.paystack.co/transaction/verify/*' => Http::response(['status' => true, 'data' => $payload]),
        ]);

        post_donation_webhook($this, $payload)->assertOk()->assertJson(['status' => 'ignored']);
    }

    expect($donation->fresh()->status)
        ->toBe(DonationStatus::Pending)
        ->and($donation->fresh()->sms_queued_at)
        ->toBeNull();
});

test('appreciation SMS uses custom or default template, normalises phone, and never sends twice', function (): void {
    config()->set('sms.enabled', true);
    Queue::fake();
    $this->event->update([
        'donation_sms_template' => 'Gracias {{donor_name}}: {{currency}} {{amount}} for {{event_title}} ({{reference}}).',
    ]);

    Livewire::test(EventShow::class, ['org_slug' => $this->organization->slug, 'event_slug' => $this->event->slug])
        ->set('donationAmountPesewas', 5000)
        ->set('donorName', 'Ama Mensah')
        ->set('donorEmail', 'ama@example.com')
        ->set('donorPhone', '0244000000')
        ->call('initializeDonation')
        ->assertHasNoErrors();

    $donation = Donation::query()->sole();
    $data = donation_charge_data($donation);
    Http::fake(['api.paystack.co/transaction/verify/*' => Http::response(['status' => true, 'data' => $data])]);
    app(DonationCheckout::class)->settle($donation->paystack_reference);

    $gateway = Mockery::mock(SmsGatewayInterface::class);
    $gateway->shouldReceive('isEnabled')->andReturn(true);
    $gateway
        ->shouldReceive('send')
        ->once()
        ->withArgs(
            static fn(string $phone, string $body): bool => (
                $phone === '233244000000'
                && str_contains($body, 'Gracias Ama Mensah: GHS 50.00 for')
                && str_contains($body, '(' . $donation->reference . ').')
            ),
        )
        ->andReturn(true);
    app()->instance(SmsGatewayInterface::class, $gateway);

    $job = new SendDonationAppreciationSms($donation->id);
    $job->handle($gateway, app(DonationSmsNotifier::class));
    $job->handle($gateway, app(DonationSmsNotifier::class));

    expect($donation->fresh()->sms_sent_at)->not->toBeNull();
});

test('blank custom template falls back to safe default and anonymous donors are addressed as Friend', function (): void {
    config()->set('sms.enabled', true);
    Queue::fake();
    $this->event->update(['donation_sms_template' => '   ']);

    Livewire::test(EventShow::class, ['org_slug' => $this->organization->slug, 'event_slug' => $this->event->slug])
        ->set('donationAmountPesewas', 2000)
        ->set('donorName', 'Secret Donor')
        ->set('donorEmail', 'secret@example.com')
        ->set('donorPhone', '0244000000')
        ->set('donationAnonymous', true)
        ->call('initializeDonation')
        ->assertHasNoErrors();

    $donation = Donation::query()->sole();
    expect($donation->displayName())->toBe('Anonymous');

    $data = donation_charge_data($donation);
    Http::fake(['api.paystack.co/transaction/verify/*' => Http::response(['status' => true, 'data' => $data])]);
    app(DonationCheckout::class)->settle($donation->paystack_reference);

    $gateway = Mockery::mock(SmsGatewayInterface::class);
    $gateway->shouldReceive('isEnabled')->andReturn(true);
    $gateway
        ->shouldReceive('send')
        ->once()
        ->withArgs(
            static fn(string $phone, string $body): bool => (
                $phone === '233244000000'
                && str_contains($body, 'Thank you Friend for your GHS 20.00 donation to')
                && str_contains($body, 'Ref: ' . $donation->reference)
            ),
        )
        ->andReturn(true);
    app()->instance(SmsGatewayInterface::class, $gateway);

    new SendDonationAppreciationSms($donation->id)->handle($gateway, app(DonationSmsNotifier::class));
});

test('invalid Ghanaian mobile numbers are rejected before creating a donation', function (): void {
    Livewire::test(EventShow::class, ['org_slug' => $this->organization->slug, 'event_slug' => $this->event->slug])
        ->set('donationAmountPesewas', 5000)
        ->set('donorEmail', 'ama@example.com')
        ->set('donorPhone', '+1-555-0100')
        ->call('initializeDonation')
        ->assertHasErrors('donorPhone');

    expect(Donation::query()->count())->toBe(0);
});
