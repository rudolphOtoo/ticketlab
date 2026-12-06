<?php

declare(strict_types=1);

use App\Enums\OrderStatus;
use App\Livewire\Admin\ZonePayouts;
use App\Livewire\Platform\OnboardOrganization;
use App\Models\AuditLog;
use App\Models\Order;
use App\Models\Organization;
use App\Models\Subdivision;
use App\Models\User;
use App\Services\Payment\OrganizationPaystackManager;
use App\Services\Payment\PaystackConfig;
use App\Services\Payment\PaystackSubaccountResolver;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function (): void {
    config([
        'services.paystack.secret_key' => 'sk_test_suite',
        'services.paystack.public_key' => 'pk_test_suite',
        'services.paystack.mode' => null,
        'services.paystack.base_url' => 'https://api.paystack.co',
    ]);
});

/**
 * @param array<string, mixed> $overrides
 */
function tenant_paystack_org(array $overrides = []): Organization
{
    $organization = Organization::factory()->create();
    $organization->forceFill([
        'paystack_uses_platform' => false,
        'paystack_secret_key' => 'sk_test_tenantdefault',
        'paystack_public_key' => 'pk_test_tenantdefault',
        'paystack_mode' => 'test',
        ...$overrides,
    ])->save();

    return $organization->refresh();
}

test('an organisation with its own keys overrides the platform account while others fall back', function (): void {
    $own = tenant_paystack_org([
        'paystack_secret_key' => 'sk_live_ownkey1234',
        'paystack_public_key' => 'pk_live_ownkey1234',
        'paystack_mode' => 'live',
    ]);
    $platform = Organization::factory()->create();
    $config = app(PaystackConfig::class);

    expect($config->secretKey($own))
        ->toBe('sk_live_ownkey1234')
        ->and($config->publicKey($own))
        ->toBe('pk_live_ownkey1234')
        ->and($config->mode($own))
        ->toBe('live')
        ->and($config->expectedMode($own))
        ->toBe('live')
        ->and($config->resolvesToPlatform($own))
        ->toBeFalse()
        ->and($config->keyFingerprint($own))
        ->toBe(hash('sha256', 'sk_live_ownkey1234'))
        ->and($config->secretKey($platform))
        ->toBe('sk_test_suite')
        ->and($config->mode($platform))
        ->toBe('test')
        ->and($config->resolvesToPlatform($platform))
        ->toBeTrue();
});

test('an organisation secret is encrypted at rest, hidden from arrays, and masked for display', function (): void {
    $secret = 'sk_live_supersecret9876';
    $organization = tenant_paystack_org(['paystack_secret_key' => $secret]);

    $stored = DB::table('organizations')->where('id', $organization->id)->value('paystack_secret_key');
    $fresh = $organization->fresh();

    expect($stored)
        ->not->toBe($secret)->and($stored)
        ->not->toContain('supersecret')->and($fresh?->paystack_secret_key)->toBe($secret)->and($fresh?->toArray())
        ->not->toHaveKey('paystack_secret_key')->and($fresh?->maskedPaystackSecretKey())->toBe(
            'sk_live_' . str_repeat('•', strlen('supersecret9876') - 4) . '9876',
        );
});

test('credential validation rejects malformed and mismatched keys before calling Paystack', function (): void {
    Http::fake();
    $config = app(PaystackConfig::class);

    $malformed = $config->validateCredentials('not-a-paystack-key');
    $mismatch = $config->validateCredentials('sk_test_abc123', 'pk_live_abc123');

    expect($malformed['valid'])
        ->toBeFalse()
        ->and($malformed['status'])
        ->toBe('malformed')
        ->and($malformed['field'])
        ->toBe('paystackSecretKey')
        ->and($mismatch['valid'])
        ->toBeFalse()
        ->and($mismatch['status'])
        ->toBe('mismatch')
        ->and($mismatch['field'])
        ->toBe('paystackPublicKey');
    Http::assertNothingSent();
});

test('a Paystack rejection makes a candidate key invalid', function (): void {
    Http::fake([
        'api.paystack.co/subaccount*' => Http::response(['status' => false, 'message' => 'Invalid key'], 401),
    ]);

    $result = app(PaystackConfig::class)->validateCredentials('sk_test_rejected1234');

    expect($result['valid'])
        ->toBeFalse()
        ->and($result['status'])
        ->toBe('invalid')
        ->and($result['http_status'])
        ->toBe(401);
});

test('a server error is retryable and never treated as a rejected key', function (): void {
    Http::fake([
        'api.paystack.co/subaccount*' => Http::response(['status' => false], 503),
    ]);

    $result = app(PaystackConfig::class)->validateCredentials('sk_test_unreachable1234');

    expect($result['valid'])
        ->toBeFalse()
        ->and($result['status'])
        ->toBe('unreachable')
        ->and($result['http_status'])
        ->toBe(503);
});

test('saving an own key encrypts it, records its mode, and invalidates every zone verification', function (): void {
    $organization = Organization::factory()->create();
    $zone = Subdivision::factory()->create([
        'organization_id' => $organization->id,
        'paystack_subaccount_code' => 'ACCT_tenantzone1',
    ]);
    app(PaystackSubaccountResolver::class)->markVerified($zone);
    $admin = User::factory()->create()->assignMembership('admin', $organization->id);

    Http::fake([
        'api.paystack.co/subaccount*' => Http::response(['status' => true, 'data' => []]),
    ]);

    app(OrganizationPaystackManager::class)->updateGateway(
        $organization,
        $admin,
        false,
        'sk_live_orgkey1234',
        'pk_live_orgkey1234',
    );

    $organization->refresh();
    $zone->refresh();

    expect($organization->paystack_uses_platform)
        ->toBeFalse()
        ->and($organization->paystack_secret_key)
        ->toBe('sk_live_orgkey1234')
        ->and($organization->paystack_public_key)
        ->toBe('pk_live_orgkey1234')
        ->and($organization->paystack_mode)
        ->toBe('live')
        ->and($organization->usesOwnPaystack())
        ->toBeTrue()
        ->and($zone->paystack_subaccount_code)
        ->toBe('ACCT_tenantzone1')
        ->and($zone->payout_verified_code)
        ->toBeNull()
        ->and($zone->payout_verified_key)
        ->toBeNull()
        ->and(
            AuditLog::query()
                ->where('organization_id', $organization->id)
                ->where('action', 'organization.paystack_updated')
                ->exists(),
        )
        ->toBeTrue();
});

test('a transient Paystack failure leaves the platform configuration and zone verification untouched', function (): void {
    $organization = Organization::factory()->create();
    $zone = Subdivision::factory()->create([
        'organization_id' => $organization->id,
        'paystack_subaccount_code' => 'ACCT_tenantzone2',
    ]);
    app(PaystackSubaccountResolver::class)->markVerified($zone);
    $admin = User::factory()->create()->assignMembership('admin', $organization->id);

    Http::fake([
        'api.paystack.co/subaccount*' => Http::response(['status' => false], 500),
    ]);

    try {
        app(OrganizationPaystackManager::class)->updateGateway($organization, $admin, false, 'sk_live_newkey1234');

        $this->fail('The manager persisted a key Paystack could not confirm.');
    } catch (ValidationException $exception) {
        expect($exception->errors()['paystackSecretKey'][0] ?? null)->toContain('could not be reached');
    }

    $organization->refresh();
    $zone->refresh();

    expect($organization->paystack_uses_platform)
        ->toBeTrue()
        ->and($organization->paystack_secret_key)
        ->toBeNull()
        ->and($zone->payout_verified_code)
        ->toBe('ACCT_tenantzone2')
        ->and($zone->payout_verified_key)
        ->not->toBeNull();
});

test('the platform lock blocks organisation admins but never the superadmin', function (): void {
    $organization = Organization::factory()->create();
    $admin = User::factory()->create()->assignMembership('admin', $organization->id);
    $superAdmin = User::factory()->create()->assignMembership('super_admin', null);
    $manager = app(OrganizationPaystackManager::class);

    $manager->setLocked($organization, $superAdmin, true);
    $organization->refresh();

    expect($organization->isPaystackLocked())
        ->toBeTrue()
        ->and($organization->paystack_locked_by)
        ->toBe($superAdmin->id)
        ->and($organization->canManagePaystackConfig($admin))
        ->toBeFalse();

    try {
        $manager->updateGateway($organization, $admin, true);

        $this->fail('A locked organisation admin changed Paystack settings.');
    } catch (AuthorizationException $exception) {
        expect($exception->getMessage())->toBe(OrganizationPaystackManager::LOCKED_MESSAGE);
    }

    // The platform administrator is not blocked by the lock they set.
    $manager->updateGateway($organization->refresh(), $superAdmin, true);
    expect($organization->refresh()->paystack_uses_platform)->toBeTrue();
});

test('an organisation admin can save its own Paystack account from payout settings', function (): void {
    $organization = Organization::factory()->create();
    $admin = User::factory()->create()->assignMembership('admin', $organization->id);

    Http::fake([
        'api.paystack.co/subaccount*' => Http::response(['status' => true, 'data' => []]),
    ]);

    Livewire::actingAs($admin)
        ->test(ZonePayouts::class)
        ->set('paystackUsesPlatform', false)
        ->set('paystackSecretKey', 'sk_live_uikey1234')
        ->set('paystackPublicKey', 'pk_live_uikey1234')
        ->call('savePaystackGateway')
        ->assertHasNoErrors()
        ->assertSet('paystackSecretKey', '')
        ->assertSee('Own account');

    $organization->refresh();

    expect($organization->paystack_uses_platform)
        ->toBeFalse()
        ->and($organization->paystack_secret_key)
        ->toBe('sk_live_uikey1234')
        ->and($organization->paystack_mode)
        ->toBe('live');
});

test('a locked organisation sees read-only payout settings and every mutation is forbidden', function (): void {
    $organization = Organization::factory()->create();
    $zone = Subdivision::factory()->create(['organization_id' => $organization->id]);
    $admin = User::factory()->create()->assignMembership('admin', $organization->id);
    $superAdmin = User::factory()->create()->assignMembership('super_admin', null);
    app(OrganizationPaystackManager::class)->setLocked($organization, $superAdmin, true);

    Livewire::actingAs($admin)
        ->test(ZonePayouts::class)
        ->assertSee(OrganizationPaystackManager::LOCKED_MESSAGE)
        ->assertSee('Read-only')
        ->assertDontSee('Save Paystack settings');

    Livewire::actingAs($admin)->test(ZonePayouts::class)->call('editZone', $zone->id)->assertForbidden();

    Livewire::actingAs($admin)->test(ZonePayouts::class)->call('saveZone')->assertForbidden();
});

test('the scoped webhook verifies with the organisation key and ignores another tenant order', function (): void {
    $organizationA = tenant_paystack_org(['paystack_secret_key' => 'sk_test_tenant_a']);
    $organizationB = tenant_paystack_org(['paystack_secret_key' => 'sk_test_tenant_b']);
    $zoneA = Subdivision::factory()->create(['organization_id' => $organizationA->id]);
    $order = Order::factory()->create([
        'organization_id' => $organizationA->id,
        'subdivision_id' => $zoneA->id,
    ]);
    $body = (string) json_encode([
        'event' => 'charge.success',
        'data' => ['reference' => $order->reference, 'status' => 'success'],
    ]);
    $url = route('public.paystack.webhook.organization', $organizationB);

    $wrongKey = $this->call(
        'POST',
        $url,
        [],
        [],
        [],
        [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_PAYSTACK_SIGNATURE' => hash_hmac('sha512', $body, 'sk_test_tenant_a'),
        ],
        $body,
    );

    $wrongKey->assertStatus(401);

    Log::spy();

    $rightKey = $this->call(
        'POST',
        $url,
        [],
        [],
        [],
        [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_PAYSTACK_SIGNATURE' => hash_hmac('sha512', $body, 'sk_test_tenant_b'),
        ],
        $body,
    );

    $rightKey->assertOk()->assertJson(['status' => 'ignored']);
    expect($order->refresh()->payment_status)->toBe(OrderStatus::Pending);
    Log::shouldHaveReceived('critical')
        ->withArgs(
            static fn(string $message, array $context): bool => (
                str_contains($message, "another organisation's order")
                && $context['webhook_organization_id'] === $organizationB->id
                && $context['order_organization_id'] === $organizationA->id
            ),
        )
        ->once();
});

test('onboarding can create an organisation on its own Paystack account and lock it', function (): void {
    Notification::fake();
    $superAdmin = User::factory()->create()->assignMembership('super_admin', null);

    Http::fake([
        'api.paystack.co/subaccount/ACCT_ownzone1' => Http::response([
            'status' => true,
            'data' => ['active' => true, 'currency' => 'GHS'],
        ]),
        'api.paystack.co/subaccount*' => Http::response(['status' => true, 'data' => []]),
    ]);

    Livewire::actingAs($superAdmin)
        ->test(OnboardOrganization::class)
        ->set('name', 'Own Paystack Organisation')
        ->set('contactEmail', 'owner@example.test')
        ->set('zones', [['name' => 'Main', 'subaccount' => 'ACCT_ownzone1']])
        ->set('adminName', 'Owner Admin')
        ->set('adminEmail', 'owner-admin@example.test')
        ->set('paystackUsesPlatform', false)
        ->set('paystackSecretKey', 'sk_live_onboard1234')
        ->set('paystackPublicKey', 'pk_live_onboard1234')
        ->set('paystackLocked', true)
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('platform.organizations'));

    $organization = Organization::query()->where('slug', 'own-paystack-organisation')->sole();
    $zone = $organization->subdivisions()->sole();

    expect($organization->paystack_uses_platform)
        ->toBeFalse()
        ->and($organization->paystack_secret_key)
        ->toBe('sk_live_onboard1234')
        ->and($organization->paystack_public_key)
        ->toBe('pk_live_onboard1234')
        ->and($organization->paystack_mode)
        ->toBe('live')
        ->and($organization->isPaystackLocked())
        ->toBeTrue()
        ->and($organization->paystack_locked_by)
        ->toBe($superAdmin->id)
        ->and($zone->payout_verified_code)
        ->toBe('ACCT_ownzone1')
        ->and($zone->payout_verified_mode)
        ->toBe('live')
        ->and($zone->payout_verified_key)
        ->toBe(hash('sha256', 'sk_live_onboard1234'));
});
