<?php

declare(strict_types=1);

use App\Jobs\ReconcileArkeselDeliveries;
use App\Jobs\SendBroadcastSmsChunk;
use App\Jobs\SendTicketSms;
use App\Livewire\Admin\BroadcastHub;
use App\Livewire\Admin\ZonePayouts;
use App\Livewire\Platform\EditOrganization;
use App\Models\Attendee;
use App\Models\AuditLog;
use App\Models\Broadcast;
use App\Models\BroadcastDelivery;
use App\Models\Event;
use App\Models\Order;
use App\Models\Organization;
use App\Models\PlatformAuditLog;
use App\Models\Subdivision;
use App\Models\TicketType;
use App\Models\User;
use App\Services\Sms\Arkesel\ArkeselClient;
use App\Services\Sms\Arkesel\ArkeselConfig;
use App\Services\Sms\OrganizationSmsManager;
use App\Services\Sms\SmsQuota;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function (): void {
    config([
        'sms.enabled' => true,
        'sms.default' => 'arkesel',
        'sms.arkesel.api_key' => 'platform-ark-key-9999',
        'sms.arkesel.sender_id' => 'TicketLab',
        'sms.arkesel.base_url' => 'https://sms.arkesel.com/api/v2',
        'sms.arkesel.webhook_secret' => 'platform-webhook-secret',
        'sms.arkesel.dry_run' => false,
    ]);
});

/**
 * @param array<string, mixed> $overrides
 */
function tenant_arkesel_org(array $overrides = []): Organization
{
    $org = Organization::factory()->create();
    $org->forceFill([
        'sms_uses_platform' => false,
        'sms_api_key' => 'org-ark-key-secret1234',
        'sms_sender_id' => 'OrgSender',
        'sms_webhook_secret' => 'org-webhook-secret-9876',
        ...$overrides,
    ])->save();

    return $org->refresh();
}

test('organization arkesel credentials override platform while others fall back and fail closed when incomplete', function (): void {
    $orgA = tenant_arkesel_org([
        'sms_api_key' => 'ark_live_orgA_1111',
        'sms_sender_id' => 'AlphaOrg',
        'sms_webhook_secret' => 'whsec_orgA_1111',
    ]);
    $orgB = Organization::factory()->create(['sms_uses_platform' => true, 'sms_sender_id' => null]);
    $brokenCustom = Organization::factory()->create();
    $brokenCustom->forceFill([
        'sms_uses_platform' => false,
        'sms_api_key' => null,
        'sms_sender_id' => 'TooLongSender12',
    ])->save();

    $configA = ArkeselConfig::forOrganization($orgA);
    $configB = ArkeselConfig::forOrganization($orgB);
    $configBroken = ArkeselConfig::forOrganization($brokenCustom);

    expect($configA->isPlatform)
        ->toBeFalse()
        ->and($configA->apiKey)
        ->toBe('ark_live_orgA_1111')
        ->and($configA->senderId)
        ->toBe('AlphaOrg')
        ->and($configA->webhookSecret)
        ->toBe('whsec_orgA_1111')
        ->and($configA->callbackUrl())
        ->toBe(route('public.sms.arkesel.callback.organization', ['organization' => $orgA->slug]))
        ->and($configA->isConfigured())
        ->toBeTrue()
        ->and($configA->configurationError)
        ->toBeNull();

    expect($configB->isPlatform)
        ->toBeTrue()
        ->and($configB->apiKey)
        ->toBe('platform-ark-key-9999')
        ->and($configB->senderId)
        ->toBe('TicketLab')
        ->and($configB->webhookSecret)
        ->toBe('platform-webhook-secret')
        ->and($configB->isConfigured())
        ->toBeTrue();

    expect($configBroken->isPlatform)
        ->toBeFalse()
        ->and($configBroken->isConfigured())
        ->toBeFalse()
        ->and($configBroken->configurationError)
        ->not->toBeNull();

    // Fail closed even when dry_run is enabled
    config()->set('sms.arkesel.dry_run', true);
    $failResult = app(ArkeselClient::class)->send(
        ArkeselConfig::forOrganization($brokenCustom),
        'Hello',
        ['0244123456'],
    );
    expect($failResult->successful)->toBeFalse()->and($failResult->statusCode)->toBe(422);
});

test('organization sms secrets are encrypted at rest, hidden from serialization, and masked for display', function (): void {
    $apiKey = 'ark_live_supersecret_4321';
    $webhookSecret = 'whsec_supersecret_8765';
    $org = tenant_arkesel_org([
        'sms_api_key' => $apiKey,
        'sms_webhook_secret' => $webhookSecret,
    ]);

    $rawKey = DB::table('organizations')->where('id', $org->id)->value('sms_api_key');
    $rawWebhook = DB::table('organizations')->where('id', $org->id)->value('sms_webhook_secret');
    $fresh = $org->fresh();

    expect($rawKey)
        ->not->toBe($apiKey)->and($rawKey)
        ->not->toContain('supersecret')->and($rawWebhook)
        ->not->toBe($webhookSecret)->and($rawWebhook)
        ->not->toContain('supersecret')->and($fresh?->sms_api_key)->toBe(
            $apiKey,
        )->and($fresh?->sms_webhook_secret)->toBe($webhookSecret)->and($fresh?->toArray())
        ->not->toHaveKey('sms_api_key')->and($fresh?->toArray())
        ->not->toHaveKey('sms_webhook_secret')->and($fresh?->maskedSmsApiKey())->toBe(
            str_repeat('•', strlen($apiKey) - 4) . '4321',
        )->and($fresh?->maskedSmsWebhookSecret())->toBe(str_repeat('•', strlen($webhookSecret) - 4) . '8765');
});

test('broadcast chunks and transactional ticket sms isolate org A vs org B credentials', function (): void {
    $orgA = tenant_arkesel_org([
        'slug' => 'org-alpha',
        'sms_api_key' => 'key-tenant-alpha',
        'sms_sender_id' => 'AlphaSMS',
    ]);
    $orgB = Organization::factory()->create([
        'slug' => 'org-beta',
        'sms_uses_platform' => true,
        'sms_sender_id' => null,
    ]);

    $eventA = Event::factory()->create(['organization_id' => $orgA->id]);
    $broadcastA = Broadcast::query()->create([
        'organization_id' => $orgA->id,
        'event_id' => $eventA->id,
        'subject' => 'SMS',
        'body' => 'SMS',
        'sms_body' => 'Hello {first_name}',
        'channel' => 'sms',
        'audience' => 'all',
    ]);
    $deliveryA = BroadcastDelivery::query()->create([
        'broadcast_id' => $broadcastA->id,
        'organization_id' => $orgA->id,
        'channel' => 'sms',
        'recipient' => '233244111111',
        'recipient_name' => 'Ama',
        'status' => BroadcastDelivery::STATUS_QUEUED,
        'idempotency_key' => 'iso_a_1',
    ]);

    $tierB = TicketType::factory()->create([
        'event_id' => Event::factory()->create(['organization_id' => $orgB->id])->id,
    ]);
    $orderB = Order::factory()->create([
        'organization_id' => $orgB->id,
        'customer_phone' => '0244222222',
        'reference' => 'TL-B-001',
    ]);
    Attendee::factory()->create([
        'organization_id' => $orgB->id,
        'order_id' => $orderB->id,
        'ticket_type_id' => $tierB->id,
    ]);

    $tierA = TicketType::factory()->create(['event_id' => $eventA->id]);
    $orderA = Order::factory()->create([
        'organization_id' => $orgA->id,
        'customer_phone' => '0244333333',
        'reference' => 'TL-A-001',
    ]);
    Attendee::factory()->create([
        'organization_id' => $orgA->id,
        'order_id' => $orderA->id,
        'ticket_type_id' => $tierA->id,
    ]);

    Http::fake([
        'https://sms.arkesel.com/api/v2/sms/send' => Http::response([
            'status' => 'success',
            'data' => [
                ['recipient' => '233244111111', 'id' => 'msg_a_1'],
                ['recipient' => '233244222222', 'id' => 'msg_b_1'],
                ['recipient' => '233244333333', 'id' => 'msg_a_2'],
            ],
        ], 200),
    ]);

    new SendBroadcastSmsChunk($broadcastA->id, [
        $deliveryA->id,
    ])->handle(app(ArkeselClient::class), app(SmsQuota::class));

    new SendTicketSms($orderB->id)->handle(app(\App\Services\Sms\Contracts\SmsGatewayInterface::class));
    new SendTicketSms($orderA->id)->handle(app(\App\Services\Sms\Contracts\SmsGatewayInterface::class));

    Http::assertSent(
        static fn(\Illuminate\Http\Client\Request $request): bool => (
            $request->url() === 'https://sms.arkesel.com/api/v2/sms/send'
            && $request->hasHeader('api-key', 'key-tenant-alpha')
            && $request['sender'] === 'AlphaSMS'
            && $request['recipients'] === ['233244111111']
            // The org callback route resolves to a loopback host in tests, so it is omitted rather than rejected.
            && !array_key_exists('callback_url', $request->data())
        ),
    );

    Http::assertSent(
        static fn(\Illuminate\Http\Client\Request $request): bool => (
            $request->url() === 'https://sms.arkesel.com/api/v2/sms/send'
            && $request->hasHeader('api-key', 'platform-ark-key-9999')
            && $request['sender'] === 'TicketLab'
            && $request['recipients'] === ['233244222222']
        ),
    );

    Http::assertSent(
        static fn(\Illuminate\Http\Client\Request $request): bool => (
            $request->url() === 'https://sms.arkesel.com/api/v2/sms/send'
            && $request->hasHeader('api-key', 'key-tenant-alpha')
            && $request['sender'] === 'AlphaSMS'
            && $request['recipients'] === ['233244333333']
            && !array_key_exists('callback_url', $request->data())
        ),
    );
});

test('ArkeselClient verifyCredentials calls balance-details and OrganizationSmsManager manages verification fingerprints', function (): void {
    $org = Organization::factory()->create();
    $admin = User::factory()->create()->assignMembership('admin', $org->id);
    $manager = app(OrganizationSmsManager::class);

    Http::fake([
        'https://sms.arkesel.com/api/v2/clients/balance-details' => Http::sequence()
            ->push(['status' => 'success', 'data' => ['sms_balance' => 1450, 'main_balance' => 'GHS 72.50']], 200)
            ->push(['status' => 'error', 'message' => 'Invalid API key'], 401),
    ]);

    $result = $manager->verifyCredentials($org, $admin, 'ark_valid_key_1234', 'VerifyOrg', 'whsec_test_1');
    $org->refresh();

    expect($result['valid'])
        ->toBeTrue()
        ->and($result['sms_balance'])
        ->toBe('1450')
        ->and($result['main_balance'])
        ->toBe('GHS 72.50')
        ->and($org->sms_uses_platform)
        ->toBeFalse()
        ->and($org->sms_verified_key)
        ->toBe($org->computeSmsKeyFingerprint('ark_valid_key_1234', 'VerifyOrg'))
        ->and($org->sms_verified_at)
        ->not
        ->toBeNull()
        ->and($org->isSmsVerified())
        ->toBeTrue();

    $audit = AuditLog::query()
        ->where('organization_id', $org->id)
        ->where('action', 'organization.sms_verified')
        ->sole();
    expect(json_encode($audit->details))->not->toContain('ark_valid_key_1234');

    // Editing sender ID invalidates verification
    $manager->updateConfig($org, $admin, false, ['sender_id' => 'EditedOrg']);
    $org->refresh();

    expect($org->sms_sender_id)
        ->toBe('EditedOrg')
        ->and($org->sms_api_key)
        ->toBe('ark_valid_key_1234')
        ->and($org->sms_verified_key)
        ->toBeNull()
        ->and($org->isSmsVerified())
        ->toBeFalse();

    // Failed verification does not verify and clears stale verification
    $bad = $manager->verifyCredentials($org, $admin, 'ark_bad_key', 'EditedOrg');
    expect($bad['valid'])
        ->toBeFalse()
        ->and($bad['status'])
        ->toBe('invalid')
        ->and($org->fresh()?->isSmsVerified())
        ->toBeFalse();
});

test('zonal admins are denied sms config access and locked org admins cannot mutate settings', function (): void {
    $org = Organization::factory()->create();
    $zone = Subdivision::factory()->create(['organization_id' => $org->id]);
    $zoneAdmin = User::factory()->create()->assignMembership('admin', $org->id, $zone->id);
    $orgAdmin = User::factory()->create()->assignMembership('admin', $org->id);
    $superAdmin = User::factory()->create()->assignMembership('super_admin', null);

    expect($org->canManageSmsConfig($zoneAdmin))
        ->toBeFalse()
        ->and($org->canManageSmsConfig($orgAdmin))
        ->toBeTrue()
        ->and($org->canManageSmsConfig($superAdmin))
        ->toBeTrue();

    Livewire::actingAs($zoneAdmin)->test(ZonePayouts::class)->assertForbidden();

    $manager = app(OrganizationSmsManager::class);
    expect(fn() => $manager->updateConfig($org, $zoneAdmin, false, [
        'api_key' => 'key',
        'sender_id' => 'Sender',
    ]))->toThrow(AuthorizationException::class);

    // Superadmin locks SMS settings
    $manager->setLocked($org, $superAdmin, true);
    $org->refresh();

    expect($org->isSmsLocked())
        ->toBeTrue()
        ->and($org->sms_locked_by)
        ->toBe($superAdmin->id)
        ->and($org->canManageSmsConfig($orgAdmin))
        ->toBeFalse()
        ->and(AuditLog::query()->where('action', 'organization.sms_locked')->exists())
        ->toBeTrue()
        ->and(PlatformAuditLog::query()->where('action', 'organization.sms_locked')->exists())
        ->toBeTrue();

    Livewire::actingAs($orgAdmin)
        ->test(BroadcastHub::class)
        ->assertSee(OrganizationSmsManager::LOCKED_MESSAGE)
        ->assertSee('Read-only')
        ->call('saveSmsSettings')
        ->assertForbidden();

    Livewire::actingAs($orgAdmin)->test(BroadcastHub::class)->call('verifySmsCredentials')->assertForbidden();

    // Superadmin can still edit and unlock via EditOrganization
    Http::fake([
        'https://sms.arkesel.com/api/v2/clients/balance-details' => Http::response([
            'status' => 'success',
            'data' => ['sms_balance' => 900],
        ], 200),
    ]);

    Livewire::actingAs($superAdmin)
        ->test(EditOrganization::class, ['organization' => $org])
        ->set('smsUsesPlatform', false)
        ->set('smsApiKey', 'ark_superadmin_9999')
        ->set('smsSenderId', 'SuperOrg')
        ->set('smsWebhookSecret', 'whsec_super_9999')
        ->set('smsDailyLimit', 1500)
        ->call('saveSmsSettings')
        ->assertHasNoErrors()
        ->assertSet('smsApiKey', '')
        ->assertSet('smsWebhookSecret', '')
        ->call('verifySmsCredentials')
        ->assertHasNoErrors()
        ->assertSee('Verified')
        ->call('toggleSmsLock')
        ->assertHasNoErrors()
        ->assertSet('smsLocked', false);

    $org->refresh();
    expect($org->isSmsLocked())
        ->toBeFalse()
        ->and($org->sms_daily_limit)
        ->toBe(1500)
        ->and($org->isSmsVerified())
        ->toBeTrue()
        ->and($org->canManageSmsConfig($orgAdmin))
        ->toBeTrue();
});

test('organization admin settings UI saves, masks, verifies, preserves blanks, and validates sender id without truncation', function (): void {
    $org = Organization::factory()->create(['slug' => 'perez-dome']);
    $admin = User::factory()->create()->assignMembership('admin', $org->id);

    Http::fake([
        'https://sms.arkesel.com/api/v2/clients/balance-details' => Http::response([
            'status' => 'success',
            'data' => ['sms_balance' => '320', 'main_balance' => 'GHS 15.00'],
        ], 200),
    ]);

    $component = Livewire::actingAs($admin)
        ->test(BroadcastHub::class)
        ->assertSee('SMS Provider & Sender ID')
        ->call('toggleSmsSettings')
        ->assertSee('TicketLab Platform SMS')
        ->assertSee('Organization Arkesel Account')
        ->set('smsUsesPlatform', false)
        ->set('smsApiKey', 'ark_org_secret_5678')
        ->set('smsSenderId', 'TooLongSender12')
        ->call('saveSmsSettings')
        ->assertHasErrors(['smsSenderId'])
        ->assertSet('smsApiKey', '');

    // Valid save
    $component
        ->set('smsUsesPlatform', false)
        ->set('smsApiKey', 'ark_org_secret_5678')
        ->set('smsSenderId', 'PerezDome')
        ->set('smsWebhookSecret', 'whsec_perez_4321')
        ->call('saveSmsSettings')
        ->assertHasNoErrors()
        ->assertSet('smsApiKey', '')
        ->assertSet('smsWebhookSecret', '')
        ->assertSee(url('/api/sms/arkesel/callback/perez-dome'))
        ->assertDontSee('ark_org_secret_5678')
        ->assertDontSee('whsec_perez_4321');

    expect($component->html())
        ->not->toContain('ark_org_secret_5678')->and($component->html())
        ->not->toContain('whsec_perez_4321')->and($component->get('smsApiKey'))->toBe('')->and($component->get(
            'smsWebhookSecret',
        ))->toBe('');

    // Verify with blank key input uses existing encrypted key; success folds the card away.
    $component
        ->call('verifySmsCredentials')
        ->assertHasNoErrors()
        ->assertSet('smsVerificationStatus', 'Verified · SMS balance: 320 · Main balance: GHS 15.00')
        ->assertSet('smsSettingsExpanded', false);

    // Saving webhook secret or sender change with blank API key preserves existing API key, and invalidates verification when sender changes
    $component->set('smsSenderId', 'Perez2')->call('saveSmsSettings')->assertHasNoErrors();

    $org->refresh();
    expect($org->sms_api_key)
        ->toBe('ark_org_secret_5678')
        ->and($org->sms_webhook_secret)
        ->toBe('whsec_perez_4321')
        ->and($org->sms_sender_id)
        ->toBe('Perez2')
        ->and($org->isSmsVerified())
        ->toBeFalse();
});

test('broadcast hub shows active provider indicator and blocks dispatch when custom arkesel config is incomplete', function (): void {
    $org = Organization::factory()->create(['sms_uses_platform' => true, 'sms_sender_id' => 'PlatOrg']);
    $admin = User::factory()->create()->assignMembership('admin', $org->id);
    $event = Event::factory()->create(['organization_id' => $org->id]);
    $tier = TicketType::factory()->create(['event_id' => $event->id]);
    Attendee::factory()->create([
        'organization_id' => $org->id,
        'ticket_type_id' => $tier->id,
        'phone' => '0244123456',
    ]);

    Livewire::actingAs($admin)
        ->test(BroadcastHub::class)
        ->set('channel', 'sms')
        ->assertSee('Platform Arkesel (PlatOrg)');

    // Enable custom Arkesel without API key
    $org->forceFill([
        'sms_uses_platform' => false,
        'sms_api_key' => null,
        'sms_sender_id' => 'CustomOrg',
    ])->save();
    $admin->refresh();

    Livewire::actingAs($admin)
        ->test(BroadcastHub::class)
        ->set('channel', 'sms')
        ->assertSee('Organization Arkesel (CustomOrg)')
        ->assertSee('no Arkesel API key configured')
        ->set('smsBody', 'Hello world')
        ->call('send')
        ->assertHasErrors(['smsBody'])
        ->set('testPhone', '0244123456')
        ->call('sendTestSms')
        ->assertHasErrors(['testPhone']);
});

test('reconcile arkesel deliveries queries message reports per organization using org api keys', function (): void {
    $orgA = tenant_arkesel_org([
        'sms_api_key' => 'ark_reconcile_org_a',
        'sms_sender_id' => 'OrgA',
    ]);
    $eventA = Event::factory()->create(['organization_id' => $orgA->id]);
    $broadcastA = Broadcast::query()->create([
        'organization_id' => $orgA->id,
        'event_id' => $eventA->id,
        'subject' => 'SMS',
        'body' => 'SMS',
        'sms_body' => 'Hi',
        'channel' => 'sms',
        'audience' => 'all',
    ]);
    $deliveryA = BroadcastDelivery::query()->create([
        'broadcast_id' => $broadcastA->id,
        'organization_id' => $orgA->id,
        'channel' => 'sms',
        'recipient' => '233244123456',
        'status' => BroadcastDelivery::STATUS_SENT,
        'provider_message_id' => 'msg_rec_a',
        'idempotency_key' => 'rec_a',
    ]);
    DB::table('broadcast_deliveries')
        ->where('id', $deliveryA->id)
        ->update(['updated_at' => now()->subMinutes(20)]);

    Http::fake([
        'https://sms.arkesel.com/api/v2/sms/message-reports' => Http::response([
            'status' => 'success',
            'data' => [['ID' => 'msg_rec_a', 'status' => 'DELIVERED']],
        ], 200),
    ]);

    new ReconcileArkeselDeliveries()->handle();

    Http::assertSent(
        static fn(\Illuminate\Http\Client\Request $request): bool => (
            $request->url() === 'https://sms.arkesel.com/api/v2/sms/message-reports'
            && $request->hasHeader('api-key', 'ark_reconcile_org_a')
            && $request['msg_ids'] === ['msg_rec_a']
        ),
    );

    expect($deliveryA->fresh()?->status)->toBe(BroadcastDelivery::STATUS_DELIVERED);
});
