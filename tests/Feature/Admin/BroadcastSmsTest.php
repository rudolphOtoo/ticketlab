<?php

declare(strict_types=1);

use App\Jobs\SendBroadcastSmsChunk;
use App\Livewire\Admin\BroadcastHub;
use App\Models\Attendee;
use App\Models\Broadcast;
use App\Models\BroadcastDelivery;
use App\Models\Event;
use App\Models\Organization;
use App\Models\SmsOptOut;
use App\Models\TicketType;
use App\Models\User;
use Illuminate\Support\Facades\Bus;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->org = Organization::factory()->create(['sms_sender_id' => 'TicketLab']);
    $this->admin = User::factory()->create()->assignMembership('admin', $this->org->id);
    $this->event = Event::factory()->create(['organization_id' => $this->org->id, 'title' => 'Summit 2027']);
    $this->tier = TicketType::factory()->create(['event_id' => $this->event->id]);
});

test('sms broadcast dedupes by normalized phone and skips invalid numbers', function (): void {
    Bus::fake();
    config()->set('sms.arkesel.dry_run', true);

    Attendee::factory()->create([
        'organization_id' => $this->org->id,
        'ticket_type_id' => $this->tier->id,
        'phone' => '0244123456',
        'email' => 'a@example.com',
    ]);
    Attendee::factory()->create([
        'organization_id' => $this->org->id,
        'ticket_type_id' => $this->tier->id,
        'phone' => '+233244123456',
        'email' => 'b@example.com',
    ]);
    Attendee::factory()->create([
        'organization_id' => $this->org->id,
        'ticket_type_id' => $this->tier->id,
        'phone' => 'bad-phone',
        'email' => 'c@example.com',
    ]);

    Livewire::actingAs($this->admin)
        ->test(BroadcastHub::class)
        ->set('channel', 'sms')
        ->set('smsBody', 'Hello {first_name}')
        ->call('send')
        ->assertHasNoErrors();

    $broadcast = Broadcast::query()->firstOrFail();
    expect($broadcast->channel)
        ->toBe('sms')
        ->and($broadcast->sms_recipients_count)
        ->toBe(1)
        ->and($broadcast->sms_skipped_count)
        ->toBeGreaterThanOrEqual(1);

    expect(BroadcastDelivery::query()->where('broadcast_id', $broadcast->id)->count())->toBe(1);
    Bus::assertBatched(
        static fn($batch) => $batch->jobs->count() === 1 && $batch->jobs->first() instanceof SendBroadcastSmsChunk,
    );
});

test('zone admin cannot send sms to another zone', function (): void {
    Bus::fake();
    config()->set('sms.arkesel.dry_run', true);
    $zoneA = \App\Models\Subdivision::factory()->create(['organization_id' => $this->org->id, 'name' => 'A']);
    $zoneB = \App\Models\Subdivision::factory()->create(['organization_id' => $this->org->id, 'name' => 'B']);
    $zonedAdmin = User::factory()->create()->assignMembership('admin', $this->org->id, $zoneA->id);

    Attendee::factory()->create([
        'organization_id' => $this->org->id,
        'subdivision_id' => $zoneA->id,
        'ticket_type_id' => $this->tier->id,
        'phone' => '0244123456',
        'email' => 'a@example.com',
    ]);
    Attendee::factory()->create([
        'organization_id' => $this->org->id,
        'subdivision_id' => $zoneB->id,
        'ticket_type_id' => $this->tier->id,
        'phone' => '0555123456',
        'email' => 'b@example.com',
    ]);

    Livewire::actingAs($zonedAdmin)
        ->test(BroadcastHub::class)
        ->set('channel', 'sms')
        ->set('targetZoneIds', [$zoneB->id])
        ->set('smsBody', 'Hello {first_name}')
        ->call('send')
        ->assertHasNoErrors();

    expect(BroadcastDelivery::query()->count())->toBe(1);
    expect(BroadcastDelivery::query()->firstOrFail()->recipient)->toBe('233244123456');
});

test('live sms preview renders merge tags and test sms sends rendered text', function (): void {
    config()->set('sms.arkesel.dry_run', false);
    config()->set('sms.arkesel.api_key', 'test-key');

    \Illuminate\Support\Facades\Http::fake([
        'https://sms.arkesel.com/api/v2/sms/send' => \Illuminate\Support\Facades\Http::response([
            'status' => 'success',
            'data' => [['recipient' => '233244000000', 'id' => 'sms_test_1']],
        ], 200),
    ]);

    Attendee::factory()->create([
        'organization_id' => $this->org->id,
        'ticket_type_id' => $this->tier->id,
        'name' => 'Kwame Mensah',
        'phone' => '0244123456',
        'email' => 'kwame@example.com',
    ]);

    $component = Livewire::actingAs($this->admin)
        ->test(BroadcastHub::class)
        ->set('channel', 'sms')
        ->set('smsBody', 'Hi {first_name}, welcome to {event_title}. Code {ticket_code}');

    $component
        ->assertSee('Live SMS Preview')
        ->assertSee('From: TicketLab')
        ->assertSee('Hi Kwame, welcome to Summit 2027. Code TCK-8492')
        ->assertSee('Rendered:');

    $component
        ->set('testPhone', '0244000000')
        ->call('sendTestSms')
        ->assertHasNoErrors()
        ->assertSee('Test SMS sent to +233244000000.');

    \Illuminate\Support\Facades\Http::assertSent(
        static fn(\Illuminate\Http\Client\Request $request): bool => (
            $request->url() === 'https://sms.arkesel.com/api/v2/sms/send'
            && $request['message'] === 'Hi Kwame, welcome to Summit 2027. Code TCK-8492'
            && $request['recipients'] === ['233244000000']
        ),
    );

    $log = \App\Models\AuditLog::query()->where('action', 'broadcast.sms_test_sent')->firstOrFail();
    expect($log->details['phone_masked'] ?? null)->toBe('23324****00');
});

test('unpaid registered audience targets awaiting payment orders and renders amount/link tokens', function (): void {
    Bus::fake();
    config()->set('sms.arkesel.dry_run', true);

    $order = \App\Models\Order::factory()
        ->awaitingPayment()
        ->create([
            'organization_id' => $this->org->id,
            'subdivision_id' => null,
            'customer_name' => 'Ama Mensah',
            'customer_email' => 'ama@example.com',
            'customer_phone' => '0244123456',
            'gross_amount' => 150,
            'metadata' => ['ticket_type_id' => $this->tier->id, 'quantity' => 1],
        ]);

    Livewire::actingAs($this->admin)
        ->test(BroadcastHub::class)
        ->set('channel', 'sms')
        ->set('audience', 'unpaid_registered')
        ->set('smsBody', 'Hi {first_name}, pay GHS {amount_due} at {pay_link}')
        ->assertSee('GHS 150.00')
        ->assertSee(route('public.tickets.show', ['order' => $order->reference]))
        ->call('send')
        ->assertHasNoErrors();

    $broadcast = Broadcast::query()->latest('id')->firstOrFail();
    expect($broadcast->audience)->toBe('unpaid_registered')->and($broadcast->sms_recipients_count)->toBe(1);

    $delivery = BroadcastDelivery::query()->where('broadcast_id', $broadcast->id)->firstOrFail();
    expect($delivery->order_id)->toBe($order->id)->and($delivery->recipient)->toBe('233244123456');
});

test('unpaid registered audience scopes by zone and ticket tier and excludes paid orders', function (): void {
    Bus::fake();
    config()->set('sms.arkesel.dry_run', true);

    $zoneA = App\Models\Subdivision::factory()->create(['organization_id' => $this->org->id, 'name' => 'A']);
    $zoneB = App\Models\Subdivision::factory()->create(['organization_id' => $this->org->id, 'name' => 'B']);
    $otherTier = TicketType::factory()->create(['event_id' => $this->event->id, 'name' => 'VIP']);
    $zonedAdmin = User::factory()->create()->assignMembership('admin', $this->org->id, $zoneA->id);

    $target = App\Models\Order::factory()
        ->awaitingPayment()
        ->create([
            'organization_id' => $this->org->id,
            'subdivision_id' => $zoneA->id,
            'customer_phone' => '0244123456',
            'customer_email' => 'target@example.com',
            'metadata' => ['ticket_type_id' => $this->tier->id, 'quantity' => 1],
        ]);
    App\Models\Order::factory()
        ->awaitingPayment()
        ->create([
            'organization_id' => $this->org->id,
            'subdivision_id' => $zoneA->id,
            'customer_phone' => '0555123456',
            'customer_email' => 'other-tier@example.com',
            'metadata' => ['ticket_type_id' => $otherTier->id, 'quantity' => 1],
        ]);
    App\Models\Order::factory()
        ->awaitingPayment()
        ->create([
            'organization_id' => $this->org->id,
            'subdivision_id' => $zoneB->id,
            'customer_phone' => '0200123456',
            'customer_email' => 'other-zone@example.com',
            'metadata' => ['ticket_type_id' => $this->tier->id, 'quantity' => 1],
        ]);
    App\Models\Order::factory()
        ->paid()
        ->create([
            'organization_id' => $this->org->id,
            'subdivision_id' => $zoneA->id,
            'customer_phone' => '0277123456',
            'customer_email' => 'paid@example.com',
            'metadata' => ['ticket_type_id' => $this->tier->id, 'quantity' => 1],
        ]);

    Livewire::actingAs($zonedAdmin)
        ->test(BroadcastHub::class)
        ->set('channel', 'sms')
        ->set('audience', 'unpaid_registered')
        ->set('ticketTypeIds', [$this->tier->id])
        ->set('smsBody', 'Pay {amount_due}: {pay_link}')
        ->call('send')
        ->assertHasNoErrors();

    $delivery = BroadcastDelivery::query()->sole();
    expect($delivery->order_id)->toBe($target->id)->and($delivery->recipient)->toBe('233244123456');
});

test('opted-out attendee is excluded from sms preview and broadcast', function (): void {
    Bus::fake();
    config()->set('sms.arkesel.dry_run', true);

    Attendee::factory()->create([
        'organization_id' => $this->org->id,
        'ticket_type_id' => $this->tier->id,
        'phone' => '0244123456',
        'email' => 'a@example.com',
    ]);
    Attendee::factory()->create([
        'organization_id' => $this->org->id,
        'ticket_type_id' => $this->tier->id,
        'phone' => '0555123456',
        'email' => 'b@example.com',
    ]);
    SmsOptOut::factory()->platform()->create(['phone' => '233244123456']);

    $component = Livewire::actingAs($this->admin)
        ->test(BroadcastHub::class)
        ->set('channel', 'sms')
        ->set('smsBody', 'Hello {first_name}');

    $component
        ->assertViewHas('smsRecipientCount', 1)
        ->assertViewHas('smsSkippedCount', 1)
        ->call('send')
        ->assertHasNoErrors();

    $broadcast = Broadcast::query()->latest('id')->firstOrFail();
    expect($broadcast->sms_recipients_count)
        ->toBe(1)
        ->and($broadcast->sms_skipped_count)
        ->toBe(1)
        ->and(BroadcastDelivery::query()->sole()->recipient)
        ->toBe('233555123456');
});

test('platform-wide opt-out does not exclude a custom SMS organization', function (): void {
    Bus::fake();
    config()->set('sms.arkesel.dry_run', true);
    $customOrg = Organization::factory()->create([
        'sms_sender_id' => 'TicketLab',
        'sms_uses_platform' => false,
    ]);
    $customOrg->forceFill(['sms_api_key' => 'custom-test-key'])->save();
    $customAdmin = User::factory()->create()->assignMembership('admin', $customOrg->id);
    $customEvent = Event::factory()->create(['organization_id' => $customOrg->id, 'title' => 'Custom Summit']);
    $customTier = TicketType::factory()->create(['event_id' => $customEvent->id]);
    Attendee::factory()->create([
        'organization_id' => $customOrg->id,
        'ticket_type_id' => $customTier->id,
        'phone' => '0244123456',
        'email' => 'custom@example.com',
    ]);
    SmsOptOut::factory()->platform()->create(['phone' => '233244123456']);

    Livewire::actingAs($customAdmin)
        ->test(BroadcastHub::class)
        ->set('channel', 'sms')
        ->set('smsBody', 'Hello {first_name}')
        ->call('send')
        ->assertHasNoErrors();

    expect(BroadcastDelivery::query()->sole()->recipient)->toBe('233244123456');
});

test('opted-out unpaid registration is excluded from sms audience and count', function (): void {
    Bus::fake();
    config()->set('sms.arkesel.dry_run', true);

    foreach (['0244123456', '0555123456'] as $index => $phone) {
        App\Models\Order::factory()
            ->awaitingPayment()
            ->create([
                'organization_id' => $this->org->id,
                'subdivision_id' => null,
                'customer_name' => 'Ama ' . $index,
                'customer_email' => "ama{$index}@example.com",
                'customer_phone' => $phone,
                'metadata' => ['ticket_type_id' => $this->tier->id, 'quantity' => 1],
            ]);
    }
    SmsOptOut::factory()->create([
        'organization_id' => $this->org->id,
        'phone' => '233244123456',
    ]);

    Livewire::actingAs($this->admin)
        ->test(BroadcastHub::class)
        ->set('channel', 'sms')
        ->set('audience', 'unpaid_registered')
        ->set('smsBody', 'Hi {first_name}, pay {amount_due}')
        ->call('send')
        ->assertHasNoErrors();

    $broadcast = Broadcast::query()->latest('id')->firstOrFail();
    expect($broadcast->sms_recipients_count)
        ->toBe(1)
        ->and($broadcast->sms_skipped_count)
        ->toBe(1)
        ->and(BroadcastDelivery::query()->sole()->recipient)
        ->toBe('233555123456');
});

test('empty audience validation messages are accurate for paid and unpaid audiences', function (): void {
    Livewire::actingAs($this->admin)
        ->test(BroadcastHub::class)
        ->set('channel', 'email')
        ->set('subject', 'Hello')
        ->set('body', 'Body')
        ->set('audience', 'all')
        ->call('send')
        ->assertHasErrors(['audience' => 'No matching recipients with a valid email address for this audience.']);

    Livewire::actingAs($this->admin)
        ->test(BroadcastHub::class)
        ->set('channel', 'sms')
        ->set('smsBody', 'Hello')
        ->set('audience', 'unpaid_registered')
        ->call('send')
        ->assertHasErrors(['smsBody' => 'No matching recipients with a valid Ghana mobile number for this audience.']);
});

test('unpaid registered audience dedupes normalized phone numbers', function (): void {
    Bus::fake();
    config()->set('sms.arkesel.dry_run', true);

    foreach (['0244123456', '+233244123456'] as $index => $phone) {
        App\Models\Order::factory()
            ->awaitingPayment()
            ->create([
                'organization_id' => $this->org->id,
                'subdivision_id' => null,
                'customer_name' => 'Ama ' . $index,
                'customer_email' => "ama{$index}@example.com",
                'customer_phone' => $phone,
                'metadata' => ['ticket_type_id' => $this->tier->id, 'quantity' => 1],
            ]);
    }

    Livewire::actingAs($this->admin)
        ->test(BroadcastHub::class)
        ->set('channel', 'sms')
        ->set('audience', 'unpaid_registered')
        ->set('smsBody', 'Hi {first_name}')
        ->call('send')
        ->assertHasNoErrors();

    expect(BroadcastDelivery::query()->count())
        ->toBe(1)
        ->and(BroadcastDelivery::query()->sole()->recipient)
        ->toBe('233244123456');
});
