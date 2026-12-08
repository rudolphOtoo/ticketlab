<?php

declare(strict_types=1);

use App\Livewire\Admin\BroadcastHub;
use App\Livewire\Admin\ZonePayouts;
use App\Models\Organization;
use App\Models\Subdivision;
use App\Models\User;
use App\Services\Sms\OrganizationSmsManager;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function (): void {
    config([
        'sms.arkesel.api_key' => 'platform-key',
        'sms.arkesel.sender_id' => 'TicketLab',
        'sms.arkesel.base_url' => 'https://sms.arkesel.com/api/v2',
        'sms.arkesel.dry_run' => false,
    ]);
});

function incomplete_custom_sms_org(string $slug): Organization
{
    $org = Organization::factory()->create(['slug' => $slug]);
    $org->forceFill([
        'sms_uses_platform' => false,
        'sms_api_key' => null,
        'sms_sender_id' => null,
    ])->save();

    return $org->refresh();
}

test('zone payouts renders no SMS provider settings or actions', function (): void {
    $org = Organization::factory()->create();
    $admin = User::factory()->create()->assignMembership('admin', $org->id);

    expect(method_exists(ZonePayouts::class, 'saveSmsSettings'))
        ->toBeFalse()
        ->and(method_exists(ZonePayouts::class, 'verifySmsCredentials'))
        ->toBeFalse()
        ->and(method_exists(ZonePayouts::class, 'saveAndVerifySmsSettings'))
        ->toBeFalse();

    Livewire::actingAs($admin)
        ->test(ZonePayouts::class)
        ->assertOk()
        ->assertDontSee('SMS Provider & Sender ID')
        ->assertDontSee('Arkesel')
        ->assertDontSeeHtml('data-sms-settings')
        ->assertDontSeeHtml('data-sms-provider-card');
});

test('broadcast hub auto-expands the provider card while custom credentials are incomplete', function (): void {
    $org = incomplete_custom_sms_org('hub-org');
    $admin = User::factory()->create()->assignMembership('admin', $org->id);

    Livewire::actingAs($admin)
        ->test(BroadcastHub::class)
        ->assertSee('SMS Provider & Sender ID')
        ->assertSee('Action Needed: Incomplete')
        ->assertSeeHtml('data-sms-expanded="true"')
        ->assertSet('smsSettingsExpanded', true)
        ->assertSee('Close')
        ->assertSee('TicketLab Platform SMS')
        ->assertSee('Organization Arkesel Account')
        ->assertSee('Save & Verify')
        ->assertSee('Save Only')
        ->assertSee('Advanced: Delivery Webhook')
        ->assertSee('Copied!')
        ->assertSee('Uppercase letters and numbers only, max 11 characters. Never truncated.')
        ->assertSee(url('/api/sms/arkesel/callback/hub-org'));
});

test('org admins save and verify Arkesel SMS in one flow directly inside Broadcast Hub', function (): void {
    $org = incomplete_custom_sms_org('hub-org');
    $admin = User::factory()->create()->assignMembership('admin', $org->id);

    Http::fake([
        'https://sms.arkesel.com/api/v2/clients/balance-details' => Http::response([
            'status' => 'success',
            'data' => ['sms_balance' => 500, 'main_balance' => 'GHS 25.00'],
        ], 200),
    ]);

    $component = Livewire::actingAs($admin)
        ->test(BroadcastHub::class)
        ->set('smsUsesPlatform', false)
        ->set('smsApiKey', 'ark_hub_key_1234')
        ->set('smsSenderId', 'HubSender')
        ->set('smsWebhookSecret', 'whsec_hub_9999')
        ->call('saveAndVerifySmsSettings')
        ->assertHasNoErrors()
        ->assertSet('smsApiKey', '')
        ->assertSet('smsWebhookSecret', '')
        ->assertSet('smsVerificationStatus', 'Verified · SMS balance: 500 · Main balance: GHS 25.00')
        ->assertSee('Own Arkesel: HubSender · Verified')
        ->assertSet('smsSettingsExpanded', false)
        ->assertSeeHtml('data-sms-expanded="false"');

    expect($component->html())
        ->not->toContain('ark_hub_key_1234')->and($component->html())
        ->not->toContain('whsec_hub_9999');

    $org->refresh();
    expect($org->sms_uses_platform)
        ->toBeFalse()
        ->and($org->sms_api_key)
        ->toBe('ark_hub_key_1234')
        ->and($org->sms_sender_id)
        ->toBe('HubSender')
        ->and($org->isSmsVerified())
        ->toBeTrue();
});

test('failed verification surfaces a readable error without leaking the key', function (): void {
    $org = incomplete_custom_sms_org('hub-org');
    $admin = User::factory()->create()->assignMembership('admin', $org->id);

    Http::fake([
        'https://sms.arkesel.com/api/v2/clients/balance-details' => Http::response([
            'status' => 'error',
            'message' => 'Invalid API key',
        ], 401),
    ]);

    $component = Livewire::actingAs($admin)
        ->test(BroadcastHub::class)
        ->set('smsUsesPlatform', false)
        ->set('smsApiKey', 'ark_bad_key_0000')
        ->set('smsSenderId', 'HubSender')
        ->call('saveAndVerifySmsSettings')
        ->assertHasErrors(['smsApiKey'])
        ->assertSee('Invalid API key')
        ->assertSet('smsVerificationError', 'Invalid API key');

    expect($component->html())->not->toContain('ark_bad_key_0000');

    $org->refresh();
    expect($org->isSmsVerified())->toBeFalse();
});

test('the provider card stays open across Livewire updates until the user closes it', function (): void {
    $org = Organization::factory()->create();
    $admin = User::factory()->create()->assignMembership('admin', $org->id);

    $component = Livewire::actingAs($admin)
        ->test(BroadcastHub::class)
        ->assertSet('smsSettingsExpanded', false)
        ->assertDontSee('TicketLab Platform SMS')
        ->call('toggleSmsSettings')
        ->assertSet('smsSettingsExpanded', true)
        ->assertSee('TicketLab Platform SMS')
        ->assertSee('Close')
        ->set('smsUsesPlatform', false)
        ->set('smsApiKey', 'ark_key_1234')
        ->set('smsSenderId', 'TooLongSender12')
        ->call('saveSmsSettings')
        ->assertHasErrors(['smsSenderId'])
        ->assertSet('smsSettingsExpanded', true)
        ->assertSee('Organization Arkesel Account')
        ->assertSee('Save & Verify');

    // A full re-render (wire:poll or $refresh) must not fold the card back up.
    $component->call('$refresh')->assertSet('smsSettingsExpanded', true)->assertSee('Save & Verify');

    $component
        ->call('toggleSmsSettings')
        ->assertSet('smsSettingsExpanded', false)
        ->assertDontSee('TicketLab Platform SMS')
        ->assertSee('Configure');
});

test('zone-scoped admins cannot see or change the Broadcast Hub SMS card', function (): void {
    $org = Organization::factory()->create();
    $zone = Subdivision::factory()->create(['organization_id' => $org->id]);
    $zoneAdmin = User::factory()->create()->assignMembership('admin', $org->id, $zone->id);

    Livewire::actingAs($zoneAdmin)
        ->test(BroadcastHub::class)
        ->assertDontSee('SMS Provider & Sender ID')
        ->assertDontSeeHtml('data-sms-provider-card')
        ->assertDontSee('TicketLab Platform SMS')
        ->call('saveSmsSettings')
        ->assertForbidden();

    Livewire::actingAs($zoneAdmin)->test(BroadcastHub::class)->call('saveAndVerifySmsSettings')->assertForbidden();
});

test('a superadmin SMS lock makes the Broadcast Hub card read-only and blocks org admin saves', function (): void {
    $org = Organization::factory()->create();
    $admin = User::factory()->create()->assignMembership('admin', $org->id);
    $superAdmin = User::factory()->create()->assignMembership('super_admin', null);

    app(OrganizationSmsManager::class)->setLocked($org, $superAdmin, true);

    Livewire::actingAs($admin)
        ->test(BroadcastHub::class)
        ->assertSee('Locked by Platform')
        ->assertSee(OrganizationSmsManager::LOCKED_MESSAGE)
        ->assertSee('Read-only')
        ->call('saveSmsSettings')
        ->assertForbidden();

    Livewire::actingAs($admin)->test(BroadcastHub::class)->call('saveAndVerifySmsSettings')->assertForbidden();
});
