<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Never reach the real Paystack account (or Cloudinary) from the suite, whatever keys the local .env holds.
 */
$paystackSandbox = function (): void {
    // Never reach Cloudinary either: every test gets a fresh in-memory fake (cloudinary() returns it).
    app()->instance(App\Services\Media\CloudinaryClient::class, new Tests\Support\FakeCloudinaryClient());

    config(['services.paystack.secret_key' => 'sk_test_suite', 'services.paystack.public_key' => 'pk_test_suite']);
    app()->instance('paystack.initialize.queue', new ArrayObject());
    Http::preventStrayRequests();
    Http::fake([
        'api.paystack.co/transaction/initialize' => static fn(Request $request) => paystack_initialized($request),
    ]);
};

pest()->extend(TestCase::class)->use(RefreshDatabase::class)->beforeEach($paystackSandbox)->in('Feature');

// Real Chromium against the app (pestphp/pest-plugin-browser). Run with `php artisan test --testsuite=Browser`.
pest()
    ->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->beforeEach(function () use ($paystackSandbox): void {
        // A stale Vite hot file makes the browser load assets from a dev server that is not running.
        $hot = public_path('hot');
        if (is_file($hot)) {
            \Illuminate\Support\Facades\File::delete($hot);
        }

        $paystackSandbox();
    })
    ->in('Browser');

/**
 * Script the next /transaction/initialize answers; once the queue is empty Paystack accepts every request.
 *
 * @param array<string, mixed> ...$bodies
 */
function paystack_initialize_responds(array ...$bodies): void
{
    $queue = app('paystack.initialize.queue');

    foreach ($bodies as $body) {
        $queue->append($body);
    }
}

/**
 * A successful /transaction/initialize answer echoing the requested reference.
 */
function paystack_initialized(Request $request): \GuzzleHttp\Promise\PromiseInterface
{
    $queue = app('paystack.initialize.queue');
    $pending = $queue->getArrayCopy();
    $scripted = array_shift($pending);
    $queue->exchangeArray($pending);

    if (is_array($scripted)) {
        return Http::response($scripted, ($scripted['status'] ?? false) === true ? 200 : 400);
    }

    $reference = (string) $request['reference'];

    return Http::response([
        'status' => true,
        'message' => 'Authorization URL created',
        'data' => [
            'authorization_url' => 'https://checkout.paystack.com/' . sha1($reference),
            'access_code' => 'ac_' . substr(sha1($reference), 0, 12),
            'reference' => $reference,
        ],
    ]);
}

/**
 * Paystack recognises these subaccount codes as active GHS subaccounts for the suite's key.
 *
 * Checkout and publishing verify every zone's code through the real resolver, so tests that are not about payout
 * verification mark their zones payable with this instead of bypassing the check.
 */
function paystack_accepts_subaccounts(string ...$codes): void
{
    $stubs = [];

    foreach ($codes as $code) {
        $stubs['api.paystack.co/subaccount/' . $code] = Http::response([
            'status' => true,
            'message' => 'Subaccount retrieved',
            'data' => ['subaccount_code' => $code, 'active' => true, 'currency' => 'GHS'],
        ]);
    }

    Http::fake($stubs);
}

/**
 * Every zone of the organisation has a payout subaccount verified under the suite's (test) key, stored the same
 * way saving a code in the admin does. Checkout reads that stored verification and never calls Paystack.
 */
function make_zones_payable(App\Models\Organization $organization): void
{
    $codes = [];

    foreach (App\Models\Subdivision::query()->where('organization_id', $organization->id)->get() as $zone) {
        if (blank($zone->paystack_subaccount_code)) {
            $zone->update(['paystack_subaccount_code' => 'ACCT_' . strtolower(Illuminate\Support\Str::random(12))]);
        }

        $codes[] = (string) $zone->paystack_subaccount_code;
        app(App\Services\Payment\PaystackSubaccountResolver::class)->markVerified($zone->refresh());
    }

    paystack_accepts_subaccounts(...$codes);
}

/**
 * A zone that can take payments: created with a subaccount code Paystack recognises.
 */
function payable_zone(App\Models\Organization $organization, string $name = 'Main Zone'): App\Models\Subdivision
{
    $zone = App\Models\Subdivision::factory()->create([
        'organization_id' => $organization->id,
        'name' => $name,
        'paystack_subaccount_code' => 'ACCT_' . strtolower(Illuminate\Support\Str::random(12)),
    ]);

    paystack_accepts_subaccounts((string) $zone->paystack_subaccount_code);
    app(App\Services\Payment\PaystackSubaccountResolver::class)->markVerified($zone);

    return $zone->refresh();
}

/**
 * The routing part of a successful Paystack charge for this order: settled into the zone subaccount that
 * checkout recorded, with the zone's share equal to the ticket value. Empty for unrouted (free or legacy) orders.
 *
 * @return array<string, mixed>
 */
function paystack_routing(App\Models\Order $order): array
{
    $code = $order->fresh()?->payout_subaccount_code;

    return (
        $code === null
            ? []
            : [
                'subaccount' => ['subaccount_code' => $code],
                'fees_split' => ['subaccount' => App\Services\PaystackFeeCalculator::toPesewas($order->net_amount)],
            ]
    );
}

/**
 * Presses Pay the way the event page does: the browser sends the total it showed the buyer
 * (EventShow::$clientTotalPesewas), worked out from the chosen tier, quantity and the organisation's platform fee.
 */
Livewire\Features\SupportTesting\Testable::macro('checkoutAsShown', function (): Livewire\Features\SupportTesting\Testable {
    /** @var Livewire\Features\SupportTesting\Testable $this */
    $tier = App\Models\TicketType::query()->with('event.organization')->find($this->get('ticketTypeId'));
    $net = $tier === null ? 0.0 : round((float) $tier->price * (int) $this->get('quantity'), 2);
    $platformFee = max(0.0, (float) ($tier?->event->organization->settings['platform_fee'] ?? 0));

    return $this->set('clientTotalPesewas', App\Services\PaystackFeeCalculator::grossPesewas($net, $platformFee))->call(
        'startCheckout',
    );
});

/**
 * The fake Cloudinary client bound for this test.
 */
function cloudinary(): Tests\Support\FakeCloudinaryClient
{
    $client = app(App\Services\Media\CloudinaryClient::class);

    return $client instanceof Tests\Support\FakeCloudinaryClient
        ? $client
        : throw new RuntimeException('The fake Cloudinary client is not bound.');
}

/**
 * Uploads an image to the fake Cloudinary the way the browser does (into the folder the component signs) and hands
 * the result to the component's acceptImageUpload().
 *
 * @param array{bytes?: int, format?: string} $image
 */
function upload_image(
    Livewire\Features\SupportTesting\Testable $component,
    string $field,
    array $image = [],
): Livewire\Features\SupportTesting\Testable {
    $signed = $component->instance()->signImageUpload($field);
    $result = cloudinary()->upload($signed['fields']['folder'], $image['bytes'] ?? 120_000, $image['format'] ?? 'jpg');

    return $component->call(
        'acceptImageUpload',
        $field,
        $result['public_id'],
        $result['version'],
        $result['signature'],
    );
}

/** Browser tests: Livewire update requests the page has sent so far. */
const LIVEWIRE_REQUESTS = "performance.getEntriesByType('resource').filter(e => /livewire[^/]*\\/update/.test(e.name)).length";
