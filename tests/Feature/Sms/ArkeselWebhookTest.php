<?php

declare(strict_types=1);

use App\Models\Broadcast;
use App\Models\BroadcastDelivery;
use App\Models\Event;
use App\Models\Organization;

function makeDelivery(
    string $providerId = 'sms_123',
    string $status = BroadcastDelivery::STATUS_SENT,
): BroadcastDelivery {
    $org = Organization::factory()->create();
    $event = Event::factory()->create(['organization_id' => $org->id]);
    $broadcast = Broadcast::query()->create([
        'organization_id' => $org->id,
        'event_id' => $event->id,
        'subject' => 'SMS',
        'body' => 'SMS',
        'sms_body' => 'Hello',
        'channel' => 'sms',
        'audience' => 'all',
    ]);

    return BroadcastDelivery::query()->create([
        'broadcast_id' => $broadcast->id,
        'organization_id' => $org->id,
        'channel' => 'sms',
        'recipient' => '233244123456',
        'status' => $status,
        'idempotency_key' => uniqid('k', true),
        'provider_message_id' => $providerId,
    ]);
}

it('maps arkesel delivery callback status to broadcast delivery', function (): void {
    $delivery = makeDelivery('sms_123');

    $this
        ->getJson('/api/sms/arkesel/callback?sms_id=sms_123&status=DELIVERED')
        ->assertOk()
        ->assertJson(['status' => 'ok']);

    $delivery->refresh();
    expect($delivery->status)
        ->toBe(BroadcastDelivery::STATUS_DELIVERED)
        ->and($delivery->provider_status)
        ->toBe('DELIVERED')
        ->and($delivery->delivered_at)
        ->not->toBeNull();
});

it('maps failure and submitted statuses', function (string $providerStatus, string $expected): void {
    $delivery = makeDelivery('sms_' . strtolower($providerStatus), BroadcastDelivery::STATUS_SENT);

    $this->getJson(
        '/api/sms/arkesel/callback?sms_id=' . $delivery->provider_message_id . '&status=' . $providerStatus,
    )->assertOk();

    expect($delivery->fresh()->status)->toBe($expected);
})->with([
    ['SUBMITTED',     BroadcastDelivery::STATUS_SENT],
    ['QUEUED',        BroadcastDelivery::STATUS_SENT],
    ['NOT_DELIVERED', BroadcastDelivery::STATUS_FAILED],
    ['PROHIBITED',    BroadcastDelivery::STATUS_FAILED],
    ['EXPIRED',       BroadcastDelivery::STATUS_FAILED],
]);

it('rejects invalid or missing webhook signature outside local/testing bypass', function (): void {
    config()->set('sms.arkesel.webhook_secret', 'secret');
    $delivery = makeDelivery('sms_signed');

    $this->getJson('/api/sms/arkesel/callback?sms_id=sms_signed&status=DELIVERED')->assertStatus(401);

    expect($delivery->fresh()->status)->toBe(BroadcastDelivery::STATUS_SENT);
});

it('accepts a valid signed callback and is idempotent by webhook id', function (): void {
    config()->set('sms.arkesel.webhook_secret', 'secret');
    $delivery = makeDelivery('sms_ok');
    $timestamp = (string) time();
    $payload = json_encode([
        'sms_id' => 'sms_ok',
        'status' => 'DELIVERED',
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $sig = hash_hmac('sha256', $timestamp . '.' . $payload, 'secret');

    $headers = [
        'X-Arkesel-Webhook-Timestamp' => $timestamp,
        'X-Arkesel-Webhook-Signature' => 'v1=' . $sig,
        'X-Arkesel-Webhook-Id' => 'evt_1',
    ];

    $this
        ->withHeaders($headers)
        ->getJson('/api/sms/arkesel/callback?sms_id=sms_ok&status=DELIVERED')
        ->assertOk()
        ->assertJson(['status' => 'ok']);
    $this
        ->withHeaders($headers)
        ->getJson('/api/sms/arkesel/callback?sms_id=sms_ok&status=DELIVERED')
        ->assertOk()
        ->assertJson(['status' => 'duplicate']);

    expect($delivery->fresh()->status)->toBe(BroadcastDelivery::STATUS_DELIVERED);
});
