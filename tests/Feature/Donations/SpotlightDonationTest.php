<?php

declare(strict_types=1);

use App\Enums\DonationStatus;
use App\Jobs\SendDonationAppreciationSms;
use App\Livewire\Public\SpotlightDonation;
use App\Models\Donation;
use App\Models\Event;
use App\Models\Order;
use App\Models\Organization;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

/**
 * @param array<string, mixed> $data
 */
function post_spotlight_donation_webhook(object $test, array $data): \Illuminate\Testing\TestResponse
{
    $body = (string) json_encode(['event' => 'charge.success', 'data' => $data]);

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
    $this->organization = Organization::factory()->create(['slug' => 'spotlight-org']);
    payable_zone($this->organization, 'Zone A');
    payable_zone($this->organization, 'Zone B');
    $this->event = Event::factory()->create([
        'organization_id' => $this->organization->id,
        'slug' => 'spotlight-summit',
        'status' => 'published',
        'donations_enabled' => true,
        'donation_paystack_subaccount_code' => 'ACCT_neutral123',
        'donation_min_amount' => 1000,
        'donation_suggested_amounts' => [20, 50, 100],
    ]);
});

test('landing spotlight hides the donate action when donations are disabled', function (): void {
    $this->event->update(['donations_enabled' => false]);

    $this
        ->get(route('home'))
        ->assertOk()
        ->assertSee('Get Passes')
        ->assertDontSee('data-donate-open', false)
        ->assertDontSee('Support');
});

test('landing spotlight shows the donate action beside Get Passes when donations are enabled', function (): void {
    $this
        ->get(route('home'))
        ->assertOk()
        ->assertSee('Get Passes')
        ->assertSee('data-donate-open', false)
        ->assertSee('Support');
});

test('landing donation creates a pending neutral-subaccount donation and sends one appreciation SMS on charge success', function (): void {
    config()->set('sms.enabled', true);
    Queue::fake();

    $seen = [];
    Http::fake([
        'api.paystack.co/transaction/initialize' => static function (Illuminate\Http\Client\Request $request) use (
            &$seen,
        ) {
            $seen = $request->data();

            return paystack_initialized($request);
        },
    ]);

    Livewire::test(SpotlightDonation::class, ['eventId' => $this->event->id])
        ->assertSee('data-donate-open', false)
        ->set('donationAmountPesewas', 5000)
        ->set('donorName', 'Ama Mensah')
        ->set('donorEmail', 'ama@example.com')
        ->set('donorPhone', '0244000000')
        ->set('donorNote', 'Blessings')
        ->call('initializeDonation')
        ->assertHasNoErrors()
        ->assertDispatched('open-donation-paystack');

    expect($seen['subaccount'] ?? null)->toBe('ACCT_neutral123');

    $donation = Donation::query()->sole();
    expect($donation->status)
        ->toBe(DonationStatus::Pending)
        ->and($donation->reference)
        ->toStartWith('DON-')
        ->toHaveLength(12)
        ->and($donation->paystack_subaccount_code)
        ->toBe('ACCT_neutral123')
        ->and($donation->donor_phone)
        ->toBe('233244000000')
        ->and(Order::query()->count())
        ->toBe(0);

    $data = [
        'reference' => $donation->paystack_reference,
        'status' => 'success',
        'amount' => $donation->amount,
        'currency' => $donation->currency,
        'channel' => 'mobile_money',
        'metadata' => ['type' => 'donation', 'donation_id' => $donation->id],
        'subaccount' => ['subaccount_code' => $donation->paystack_subaccount_code],
        'fees_split' => ['integration' => 150],
    ];

    Http::fake([
        'api.paystack.co/transaction/verify/*' => Http::response(['status' => true, 'data' => $data]),
    ]);

    post_spotlight_donation_webhook($this, $data)
        ->assertOk()
        ->assertJson(['status' => 'donation', 'donation' => $donation->reference]);

    Livewire::test(SpotlightDonation::class, ['eventId' => $this->event->id])
        ->dispatch('donation-payment-completed', reference: $donation->paystack_reference)
        ->assertSet(
            'donationFlashMessage',
            'Thank you for supporting this event. Your appreciation message is on its way.',
        );

    expect($donation->fresh()->status)->toBe(DonationStatus::Paid);
    Queue::assertPushed(SendDonationAppreciationSms::class, 1);
    Queue::assertPushedOn('transactional', SendDonationAppreciationSms::class);
});

test('direct landing donation submission against a disabled event is rejected server side', function (): void {
    $this->event->update(['donations_enabled' => false]);

    Livewire::test(SpotlightDonation::class, ['eventId' => $this->event->id])
        ->set('donationAmountPesewas', 5000)
        ->set('donorName', 'Ama Mensah')
        ->set('donorEmail', 'ama@example.com')
        ->set('donorPhone', '0244000000')
        ->call('initializeDonation')
        ->assertHasErrors('donationAmountPesewas')
        ->assertNotDispatched('open-donation-paystack');

    expect(Donation::query()->count())->toBe(0);
});

test('landing donation enforces the minimum amount and Ghanaian mobile validation', function (): void {
    Livewire::test(SpotlightDonation::class, ['eventId' => $this->event->id])
        ->set('donationAmountPesewas', 100)
        ->set('donorEmail', 'ama@example.com')
        ->set('donorPhone', '0244000000')
        ->call('initializeDonation')
        ->assertHasErrors('donationAmountPesewas');

    Livewire::test(SpotlightDonation::class, ['eventId' => $this->event->id])
        ->set('donationAmountPesewas', 5000)
        ->set('donorEmail', 'ama@example.com')
        ->set('donorPhone', '12345')
        ->call('initializeDonation')
        ->assertHasErrors('donorPhone');

    expect(Donation::query()->count())->toBe(0);
});
