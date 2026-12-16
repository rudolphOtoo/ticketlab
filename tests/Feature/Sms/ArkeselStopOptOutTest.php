<?php

declare(strict_types=1);

use App\Models\Attendee;
use App\Models\Organization;
use App\Models\SmsOptOut;
use App\Models\Subdivision;

it('opts out every attendee whose normalized phone matches a STOP message (platform callback)', function (): void {
    $organization = Organization::factory()->create();
    $subdivision = Subdivision::factory()->create(['organization_id' => $organization->id]);

    $matching = Attendee::factory()->create([
        'organization_id' => $organization->id,
        'subdivision_id' => $subdivision->id,
        'phone' => '0244123456',
        'sms_opted_out_at' => null,
    ]);

    $other = Attendee::factory()->create([
        'organization_id' => $organization->id,
        'subdivision_id' => $subdivision->id,
        'phone' => '0200000000',
        'sms_opted_out_at' => null,
    ]);

    $this
        ->postJson('/api/sms/arkesel/callback', [
            'from' => '+233 244 123 456',
            'message' => 'STOP',
        ])
        ->assertOk()
        ->assertJson(['status' => 'ok', 'opted_out' => 1]);

    expect($matching->fresh()->sms_opted_out_at)
        ->not
        ->toBeNull()
        ->and($other->fresh()->sms_opted_out_at)
        ->toBeNull()
        ->and(SmsOptOut::query()->whereNull('organization_id')->where('phone', '233244123456')->count())
        ->toBe(1);
});

it('is idempotent: a repeat STOP does not move sms_opted_out_at', function (): void {
    $organization = Organization::factory()->create();
    $subdivision = Subdivision::factory()->create(['organization_id' => $organization->id]);

    $attendee = Attendee::factory()->create([
        'organization_id' => $organization->id,
        'subdivision_id' => $subdivision->id,
        'phone' => '0244123456',
        'sms_opted_out_at' => null,
    ]);

    $this->postJson('/api/sms/arkesel/callback', [
        'from' => '0244123456',
        'message' => 'STOP',
    ])->assertOk();

    $first = $attendee->fresh()->sms_opted_out_at;

    $this
        ->postJson('/api/sms/arkesel/callback', [
            'from' => '0244123456',
            'message' => 'STOP',
        ])
        ->assertOk()
        ->assertJson(['opted_out' => 1]);

    expect($attendee->fresh()->sms_opted_out_at->equalTo($first))
        ->toBeTrue()
        ->and(SmsOptOut::query()->count())
        ->toBe(1);
});

it('scopes STOP opt-out to the organization on an org-scoped callback', function (): void {
    $organizationA = Organization::factory()->create(['slug' => 'org-a-stop']);
    $organizationB = Organization::factory()->create(['slug' => 'org-b-stop']);
    $subdivisionA = Subdivision::factory()->create(['organization_id' => $organizationA->id]);
    $subdivisionB = Subdivision::factory()->create(['organization_id' => $organizationB->id]);

    $attendeeA = Attendee::factory()->create([
        'organization_id' => $organizationA->id,
        'subdivision_id' => $subdivisionA->id,
        'phone' => '0244123456',
        'sms_opted_out_at' => null,
    ]);

    $attendeeB = Attendee::factory()->create([
        'organization_id' => $organizationB->id,
        'subdivision_id' => $subdivisionB->id,
        'phone' => '0244123456',
        'sms_opted_out_at' => null,
    ]);

    $this
        ->postJson('/api/sms/arkesel/callback/org-a-stop', [
            'from' => '0244123456',
            'message' => 'stop now',
        ])
        ->assertOk()
        ->assertJson(['status' => 'ok', 'opted_out' => 1]);

    expect($attendeeA->fresh()->sms_opted_out_at)
        ->not
        ->toBeNull()
        ->and($attendeeB->fresh()->sms_opted_out_at)
        ->toBeNull()
        ->and(
            SmsOptOut::query()->where('organization_id', $organizationA->id)->where('phone', '233244123456')->exists(),
        )
        ->toBeTrue()
        ->and(
            SmsOptOut::query()->where('organization_id', $organizationB->id)->where('phone', '233244123456')->exists(),
        )
        ->toBeFalse();
});

it('ignores a STOP with an unparseable phone number', function (): void {
    $organization = Organization::factory()->create();
    $subdivision = Subdivision::factory()->create(['organization_id' => $organization->id]);

    $attendee = Attendee::factory()->create([
        'organization_id' => $organization->id,
        'subdivision_id' => $subdivision->id,
        'phone' => '0244123456',
        'sms_opted_out_at' => null,
    ]);

    $this
        ->postJson('/api/sms/arkesel/callback', [
            'from' => 'not-a-phone',
            'message' => 'STOP',
        ])
        ->assertOk()
        ->assertJson(['status' => 'ignored']);

    expect($attendee->fresh()->sms_opted_out_at)->toBeNull();
});

it('records a platform opt-out even when no attendee exists', function (): void {
    $this
        ->postJson('/api/sms/arkesel/callback', [
            'from' => '0244123456',
            'message' => 'STOP',
        ])
        ->assertOk()
        ->assertJson(['status' => 'ok', 'opted_out' => 0]);

    expect(SmsOptOut::query()->whereNull('organization_id')->where('phone', '233244123456')->exists())->toBeTrue();
});

it('records an org opt-out even when no attendee exists', function (): void {
    $organization = Organization::factory()->create(['slug' => 'org-stop-no-attendee']);

    $this
        ->postJson('/api/sms/arkesel/callback/' . $organization->slug, [
            'from' => '0244123456',
            'message' => 'STOP',
        ])
        ->assertOk()
        ->assertJson(['status' => 'ok', 'opted_out' => 0]);

    expect(
        SmsOptOut::query()->where('organization_id', $organization->id)->where('phone', '233244123456')->exists(),
    )->toBeTrue();
});

it('keeps a custom-account STOP inside that organization', function (): void {
    $organizationA = Organization::factory()->create([
        'slug' => 'custom-stop-a',
        'sms_uses_platform' => false,
    ]);
    $organizationB = Organization::factory()->create(['slug' => 'custom-stop-b']);
    $subdivisionB = Subdivision::factory()->create(['organization_id' => $organizationB->id]);
    $attendeeB = Attendee::factory()->create([
        'organization_id' => $organizationB->id,
        'subdivision_id' => $subdivisionB->id,
        'phone' => '0244123456',
        'sms_opted_out_at' => null,
    ]);

    $this->postJson('/api/sms/arkesel/callback/' . $organizationA->slug, [
        'from' => '0244123456',
        'message' => 'STOP',
    ])->assertOk();

    expect($attendeeB->fresh()->sms_opted_out_at)
        ->toBeNull()
        ->and(
            SmsOptOut::query()->where('organization_id', $organizationB->id)->where('phone', '233244123456')->exists(),
        )
        ->toBeFalse()
        ->and(SmsOptOut::query()->whereNull('organization_id')->exists())
        ->toBeFalse();
});

it('does not treat a non-STOP message as an opt-out', function (): void {
    $organization = Organization::factory()->create();
    $subdivision = Subdivision::factory()->create(['organization_id' => $organization->id]);

    $attendee = Attendee::factory()->create([
        'organization_id' => $organization->id,
        'subdivision_id' => $subdivision->id,
        'phone' => '0244123456',
        'sms_opted_out_at' => null,
    ]);

    $this
        ->postJson('/api/sms/arkesel/callback', [
            'from' => '0244123456',
            'message' => 'Hello, thanks',
        ])
        ->assertOk()
        ->assertJson(['status' => 'ignored']);

    expect($attendee->fresh()->sms_opted_out_at)->toBeNull();
});
