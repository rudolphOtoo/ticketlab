<?php

declare(strict_types=1);

use App\Jobs\SendBroadcastSmsChunk;
use App\Models\Broadcast;
use App\Models\BroadcastDelivery;
use App\Models\Event;
use App\Models\Organization;
use App\Services\Sms\Arkesel\ArkeselClient;
use App\Services\Sms\SmsQuota;
use Illuminate\Support\Facades\Http;

it('does not resend an already sent delivery on re-run (idempotent)', function (): void {
    config()->set('sms.arkesel.api_key', 'test-key');
    config()->set('sms.arkesel.dry_run', false);

    $org = Organization::factory()->create(['sms_sender_id' => 'TicketLab']);
    $event = Event::factory()->create(['organization_id' => $org->id]);
    $broadcast = Broadcast::query()->create([
        'organization_id' => $org->id,
        'event_id' => $event->id,
        'subject' => 'SMS',
        'body' => 'SMS',
        'sms_body' => 'Hello {first_name}',
        'channel' => 'sms',
        'audience' => 'all',
    ]);

    $delivery = BroadcastDelivery::query()->create([
        'broadcast_id' => $broadcast->id,
        'organization_id' => $org->id,
        'channel' => 'sms',
        'recipient' => '233244123456',
        'recipient_name' => 'Ada',
        'status' => BroadcastDelivery::STATUS_SENT,
        'provider_message_id' => 'sms_existing',
        'idempotency_key' => 'k1',
        'attempts' => 1,
    ]);

    Http::fake();

    new SendBroadcastSmsChunk($broadcast->id, [$delivery->id])->handle(app(ArkeselClient::class), app(SmsQuota::class));

    Http::assertNothingSent();
    expect($delivery->fresh()->status)->toBe(BroadcastDelivery::STATUS_SENT);
});

it('retries on 5xx provider failures', function (): void {
    config()->set('sms.arkesel.api_key', 'test-key');
    config()->set('sms.arkesel.dry_run', false);
    config()->set('sms.arkesel.daily_limit', 100);

    $org = Organization::factory()->create(['sms_sender_id' => 'TicketLab']);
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
    $delivery = BroadcastDelivery::query()->create([
        'broadcast_id' => $broadcast->id,
        'organization_id' => $org->id,
        'channel' => 'sms',
        'recipient' => '233244123456',
        'recipient_name' => 'Ada',
        'status' => BroadcastDelivery::STATUS_QUEUED,
        'idempotency_key' => uniqid('k', true),
    ]);

    Http::fake(['https://sms.arkesel.com/*' => Http::response([
        'status' => 'error',
        'message' => 'server error',
    ], 500)]);
    $job = new class($broadcast->id, [$delivery->id]) extends SendBroadcastSmsChunk {
        public bool $released = false;

        public function release($delay = 0): void
        {
            $this->released = true;
        }
    };
    $job->handle(app(ArkeselClient::class), app(SmsQuota::class));

    expect($delivery->fresh()->status)->toBe(BroadcastDelivery::STATUS_QUEUED)->and($job->released)->toBeTrue();
});

it('does not retry on 422 provider failures', function (): void {
    config()->set('sms.arkesel.api_key', 'test-key');
    config()->set('sms.arkesel.dry_run', false);
    config()->set('sms.arkesel.daily_limit', 100);

    $org = Organization::factory()->create(['sms_sender_id' => 'TicketLab']);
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
    $delivery = BroadcastDelivery::query()->create([
        'broadcast_id' => $broadcast->id,
        'organization_id' => $org->id,
        'channel' => 'sms',
        'recipient' => '233244123456',
        'recipient_name' => 'Ada',
        'status' => BroadcastDelivery::STATUS_QUEUED,
        'idempotency_key' => uniqid('k', true),
    ]);

    Http::fake(['https://sms.arkesel.com/*' => Http::response(['status' => 'error', 'message' => 'bad request'], 422)]);
    $job = new class($broadcast->id, [$delivery->id]) extends SendBroadcastSmsChunk {
        public bool $released = false;

        public function release($delay = 0): void
        {
            $this->released = true;
        }
    };
    $job->handle(app(ArkeselClient::class), app(SmsQuota::class));

    expect($delivery->fresh()->status)->toBe(BroadcastDelivery::STATUS_FAILED)->and($job->released)->toBeFalse();
});

it('enforces per-org daily sms quota', function (): void {
    config()->set('sms.arkesel.api_key', 'test-key');
    config()->set('sms.arkesel.dry_run', false);
    config()->set('sms.arkesel.daily_limit', 1);

    $org = Organization::factory()->create(['sms_sender_id' => 'TicketLab', 'sms_daily_limit' => 1]);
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
    $d1 = BroadcastDelivery::query()->create([
        'broadcast_id' => $broadcast->id,
        'organization_id' => $org->id,
        'channel' => 'sms',
        'recipient' => '233244123456',
        'recipient_name' => 'A',
        'status' => BroadcastDelivery::STATUS_QUEUED,
        'idempotency_key' => 'q1',
    ]);
    $d2 = BroadcastDelivery::query()->create([
        'broadcast_id' => $broadcast->id,
        'organization_id' => $org->id,
        'channel' => 'sms',
        'recipient' => '233244123457',
        'recipient_name' => 'B',
        'status' => BroadcastDelivery::STATUS_QUEUED,
        'idempotency_key' => 'q2',
    ]);

    Http::fake(['https://sms.arkesel.com/*' => Http::response([
        'status' => 'success',
        'message' => 'ok',
        'data' => [['recipient' => '233244123456', 'id' => 'sms_1']],
    ], 200)]);

    new SendBroadcastSmsChunk($broadcast->id, [
        $d1->id,
        $d2->id,
    ])->handle(app(ArkeselClient::class), app(SmsQuota::class));

    expect($d1->fresh()->status)->toBe(BroadcastDelivery::STATUS_SENT);
    expect($d2->fresh()->status)->toBe(BroadcastDelivery::STATUS_FAILED);
    expect($d2->fresh()->error)->toContain('Daily SMS limit');
});

it('renders amount due and pay link tokens for unpaid registrations', function (): void {
    config()->set('sms.arkesel.api_key', 'test-key');
    config()->set('sms.arkesel.dry_run', false);
    config()->set('sms.arkesel.daily_limit', 100);

    $org = Organization::factory()->create(['sms_sender_id' => 'TicketLab']);
    $event = Event::factory()->create(['organization_id' => $org->id]);
    $order = App\Models\Order::factory()
        ->awaitingPayment()
        ->create([
            'organization_id' => $org->id,
            'subdivision_id' => null,
            'reference' => 'TKT-PAYLATER-1',
            'customer_name' => 'Ama Mensah',
            'gross_amount' => 150,
        ]);
    $broadcast = Broadcast::query()->create([
        'organization_id' => $org->id,
        'event_id' => $event->id,
        'subject' => 'SMS',
        'body' => 'SMS',
        'sms_body' => 'Hi {first_name}, pay GHS {amount_due}: {pay_link}',
        'channel' => 'sms',
        'audience' => 'unpaid_registered',
    ]);
    $delivery = BroadcastDelivery::query()->create([
        'broadcast_id' => $broadcast->id,
        'organization_id' => $org->id,
        'channel' => 'sms',
        'recipient' => '233244123456',
        'recipient_name' => 'Ama Mensah',
        'order_id' => $order->id,
        'status' => BroadcastDelivery::STATUS_QUEUED,
        'idempotency_key' => 'unpaid-1',
    ]);

    Http::fake(['https://sms.arkesel.com/*' => Http::response([
        'status' => 'success',
        'message' => 'ok',
        'data' => [['recipient' => '233244123456', 'id' => 'sms_1']],
    ], 200)]);

    new SendBroadcastSmsChunk($broadcast->id, [$delivery->id])->handle(app(ArkeselClient::class), app(SmsQuota::class));

    $payLink = route('public.tickets.show', ['order' => $order->reference]);
    Http::assertSent(static fn($request): bool => $request['message'] === "Hi Ama, pay GHS 150.00: {$payLink}");
    expect($delivery->fresh()->status)->toBe(BroadcastDelivery::STATUS_SENT);
});
