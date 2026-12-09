<?php

declare(strict_types=1);

use App\Jobs\SendBroadcastSmsChunk;
use App\Livewire\Admin\BroadcastHub;
use App\Models\Attendee;
use App\Models\Broadcast;
use App\Models\BroadcastDelivery;
use App\Models\Event;
use App\Models\Organization;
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
