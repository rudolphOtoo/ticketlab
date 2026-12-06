<?php

declare(strict_types=1);

use App\Enums\OfferingCategory;
use App\Livewire\Admin\OfferingRegister;
use App\Models\AuditLog;
use App\Models\Event;
use App\Models\Organization;
use App\Models\SessionLedger;
use App\Models\Subdivision;
use App\Models\User;
use App\Models\ZoneOffering;
use App\Services\Offerings\OfferingRecorder;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function () {
    $this->org = Organization::factory()->create();
    $this->zone = Subdivision::factory()->create(['organization_id' => $this->org->id, 'name' => 'Accra']);
    $this->event = Event::factory()->create(['organization_id' => $this->org->id]);

    $this->orgAdmin = User::factory()->create([
        'organization_id' => $this->org->id,
        'subdivision_id' => null,
        'role' => 'org_admin',
    ]);

    $this->zoneAdmin = User::factory()->create([
        'organization_id' => $this->org->id,
        'subdivision_id' => $this->zone->id,
        'role' => 'admin',
    ]);
});

test('unauthenticated users cannot reach the offering register', function () {
    $this->get(route('admin.offerings'))->assertRedirect(route('login'));
});

test('a zone admin records an offering pinned to their own zone even if the form is tampered with', function () {
    $other = Subdivision::factory()->create(['organization_id' => $this->org->id]);

    Livewire::actingAs($this->zoneAdmin)
        ->test(OfferingRegister::class, ['eventId' => $this->event->id])
        ->set('subdivisionId', $other->id)
        ->set('collectionDate', now()->toDateString())
        ->set('category', OfferingCategory::Offering->value)
        ->set('amount', '150.50')
        ->set('programDayLabel', 'Sunday offering')
        ->call('record')
        ->assertHasNoErrors();

    $offering = ZoneOffering::query()->sole();

    expect($offering->organization_id)
        ->toBe($this->org->id)
        ->and($offering->event_id)
        ->toBe($this->event->id)
        ->and($offering->subdivision_id)
        ->toBe($this->zone->id)
        ->and($offering->recorded_by)
        ->toBe($this->zoneAdmin->id)
        ->and((float) $offering->amount)
        ->toBe(150.50)
        ->and($offering->category)
        ->toBe(OfferingCategory::Offering);

    $this->assertDatabaseHas('audit_logs', [
        'organization_id' => $this->org->id,
        'user_id' => $this->zoneAdmin->id,
        'action' => 'offering.recorded',
        'subject_type' => 'zone_offering',
        'subject_id' => $offering->id,
    ]);
});

test('an organisation admin can record organisation-wide money and a named zone', function () {
    Livewire::actingAs($this->orgAdmin)
        ->test(OfferingRegister::class, ['eventId' => $this->event->id])
        ->set('subdivisionId', null)
        ->set('collectionDate', now()->toDateString())
        ->set('category', OfferingCategory::Seed->value)
        ->set('amount', '75')
        ->call('record')
        ->assertHasNoErrors();

    Livewire::actingAs($this->orgAdmin)
        ->test(OfferingRegister::class, ['eventId' => $this->event->id])
        ->set('subdivisionId', $this->zone->id)
        ->set('collectionDate', now()->toDateString())
        ->set('category', OfferingCategory::Other->value)
        ->set('amount', '20')
        ->call('record')
        ->assertHasNoErrors();

    expect(ZoneOffering::query()->whereNull('subdivision_id')->count())
        ->toBe(1)
        ->and(ZoneOffering::query()->where('subdivision_id', $this->zone->id)->count())
        ->toBe(1);
});

test('an organisation admin cannot record against another organisation zone', function () {
    $foreign = Subdivision::factory()->create();

    Livewire::actingAs($this->orgAdmin)
        ->test(OfferingRegister::class, ['eventId' => $this->event->id])
        ->set('subdivisionId', $foreign->id)
        ->set('collectionDate', now()->toDateString())
        ->set('amount', '10')
        ->call('record')
        ->assertHasErrors('subdivisionId');

    expect(ZoneOffering::query()->count())->toBe(0);
});

test('recordings are refused once the zone session for that day is locked', function () {
    SessionLedger::create([
        'organization_id' => $this->org->id,
        'subdivision_id' => $this->zone->id,
        'session_name' => 'Day one closeout',
        'opened_at' => now(),
        'locked_at' => now(),
        'total_online_momo' => 0,
        'total_cash' => 0,
        'total_attendees' => 0,
    ]);

    Livewire::actingAs($this->zoneAdmin)
        ->test(OfferingRegister::class, ['eventId' => $this->event->id])
        ->set('collectionDate', now()->toDateString())
        ->set('amount', '50')
        ->call('record')
        ->assertHasErrors('collectionDate');

    expect(ZoneOffering::query()->count())->toBe(0);
});

test('the same entry submitted twice in quick succession is refused as a double submit', function () {
    $recorder = app(OfferingRecorder::class);
    $attributes = [
        'event_id' => $this->event->id,
        'subdivision_id' => $this->zone->id,
        'collection_date' => now()->toDateString(),
        'program_day_label' => 'Evening offering',
        'category' => OfferingCategory::Offering,
        'amount' => '100',
    ];

    $recorder->record($this->zoneAdmin, $attributes);

    expect(fn() => $recorder->record($this->zoneAdmin, $attributes))
        ->toThrow(Illuminate\Validation\ValidationException::class);

    expect(ZoneOffering::query()->count())->toBe(1);
});

test('two identical collections can both be recorded once the double-submit window has passed', function () {
    // e.g. two collectors hand in GHS 100 in the same service; only a same-second retry is a mistake.
    $recorder = app(OfferingRecorder::class);
    $attributes = [
        'event_id' => $this->event->id,
        'subdivision_id' => $this->zone->id,
        'collection_date' => now()->toDateString(),
        'program_day_label' => 'Evening offering',
        'category' => OfferingCategory::Offering,
        'amount' => '100',
    ];

    $recorder->record($this->zoneAdmin, $attributes);
    $this->travel(3)->minutes();
    $recorder->record($this->zoneAdmin, $attributes);

    expect(ZoneOffering::query()->count())->toBe(2);
});

test('a different collector may hand in the same amount immediately', function () {
    $recorder = app(OfferingRecorder::class);
    $attributes = [
        'event_id' => $this->event->id,
        'subdivision_id' => $this->zone->id,
        'collection_date' => now()->toDateString(),
        'category' => OfferingCategory::Offering,
        'amount' => '250',
    ];

    $recorder->record($this->zoneAdmin, $attributes);

    $secondCollector = User::factory()->create([
        'organization_id' => $this->org->id,
        'subdivision_id' => $this->zone->id,
        'role' => $this->zoneAdmin->role,
    ]);

    $recorder->record($secondCollector, $attributes);

    expect(ZoneOffering::query()->count())->toBe(2);
});

test('an offering can be edited and deleted, leaving an audit trail', function () {
    $offering = ZoneOffering::factory()->create([
        'organization_id' => $this->org->id,
        'event_id' => $this->event->id,
        'subdivision_id' => $this->zone->id,
        'recorded_by' => $this->zoneAdmin->id,
        'collection_date' => now()->toDateString(),
        'amount' => 100,
    ]);

    Livewire::actingAs($this->zoneAdmin)
        ->test(OfferingRegister::class, ['eventId' => $this->event->id])
        ->call('startEdit', $offering->id)
        ->set('amount', '125.25')
        ->call('update')
        ->assertHasNoErrors()
        ->call('delete', $offering->id)
        ->assertHasNoErrors();

    $this->assertDatabaseMissing('zone_offerings', ['id' => $offering->id]);

    expect(AuditLog::query()->where('subject_id', $offering->id)->pluck('action')->all())->toBe([
        'offering.updated',
        'offering.deleted',
    ]);
});

test('a zone admin cannot edit another zone offering', function () {
    $other = Subdivision::factory()->create(['organization_id' => $this->org->id]);
    $offering = ZoneOffering::factory()->create([
        'organization_id' => $this->org->id,
        'event_id' => $this->event->id,
        'subdivision_id' => $other->id,
        'collection_date' => now()->toDateString(),
    ]);

    expect(fn() => app(OfferingRecorder::class)->delete($this->zoneAdmin, $offering))->toThrow(HttpException::class);

    $this->assertDatabaseHas('zone_offerings', ['id' => $offering->id]);
});

test('the register only lists offerings within the signed-in zone', function () {
    $other = Subdivision::factory()->create(['organization_id' => $this->org->id, 'name' => 'Kumasi']);

    ZoneOffering::factory()->create([
        'organization_id' => $this->org->id,
        'event_id' => $this->event->id,
        'subdivision_id' => $this->zone->id,
        'collection_date' => now()->toDateString(),
        'program_day_label' => 'Own zone entry',
    ]);

    ZoneOffering::factory()->create([
        'organization_id' => $this->org->id,
        'event_id' => $this->event->id,
        'subdivision_id' => $other->id,
        'collection_date' => now()->toDateString(),
        'program_day_label' => 'Other zone entry',
    ]);

    $this
        ->actingAs($this->zoneAdmin)
        ->get(route('admin.offerings', ['eventId' => $this->event->id]))
        ->assertOk()
        ->assertSee('Own zone entry')
        ->assertDontSee('Other zone entry');
});
