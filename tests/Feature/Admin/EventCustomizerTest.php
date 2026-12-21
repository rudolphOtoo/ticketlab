<?php

declare(strict_types=1);

use App\Livewire\Admin\EventCustomizer;
use App\Models\Event;
use App\Models\EventFaq;
use App\Models\EventFormField;
use App\Models\EventSchedule;
use App\Models\EventSpeaker;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

test('unauthenticated users cannot access event customizer studio', function () {
    $this->get(route('admin.studio'))->assertRedirect(route('login'));
});

test('org admin can update branding, theme preset, and hero copy', function () {
    $org = Organization::create([
        'name' => 'Accra Summit Org',
        'slug' => 'accra-summit-' . uniqid(),
    ]);

    $user = User::forceCreate([
        'name' => 'Admin Jane',
        'email' => 'admin_' . uniqid() . '@ticketlab.test',
        'password' => Hash::make('password'),
        'organization_id' => $org->id,
    ]);

    $event = Event::create([
        'organization_id' => $org->id,
        'title' => 'DevFest West Africa 2026',
        'slug' => 'devfest-' . uniqid(),
        'venue' => 'Grand Arena',
        'start_at' => now(),
        'end_at' => now()->addDays(2),
        'status' => 'published',
        'customization' => [
            'headline' => 'Original Headline',
            'theme_preset' => 'serene',
        ],
    ]);

    Livewire::actingAs($user)
        ->test(EventCustomizer::class, ['eventId' => $event->id])
        ->assertSet('title', 'DevFest West Africa 2026')
        ->assertSet('headline', 'Original Headline')
        ->set('headline', 'Empowering 5,000 Next-Gen Creators')
        ->set('tagline', 'The ultimate technology summit in West Africa.')
        ->set('theme_preset', 'royal')
        ->set('accent_hex', '#6366f1')
        ->set('show_countdown', true)
        ->call('saveBrandAndHero')
        ->assertHasNoErrors();

    $event->refresh();
    expect($event->customization)
        ->toBeArray()
        ->and($event->customization['headline'])
        ->toBe('Empowering 5,000 Next-Gen Creators')
        ->and($event->customization['tagline'])
        ->toBe('The ultimate technology summit in West Africa.')
        ->and($event->customization['theme_preset'])
        ->toBe('royal')
        ->and($event->customization['accent_hex'])
        ->toBe('#6366f1');
});

test('org admin can add, edit, and delete speakers', function () {
    $org = Organization::create([
        'name' => 'Kumasi Org',
        'slug' => 'kumasi-' . uniqid(),
    ]);

    $user = User::forceCreate([
        'name' => 'Admin Kwame',
        'email' => 'admin_' . uniqid() . '@ticketlab.test',
        'password' => Hash::make('password'),
        'organization_id' => $org->id,
    ]);

    $event = Event::create([
        'organization_id' => $org->id,
        'title' => 'Tech Summit 2026',
        'slug' => 'tech-' . uniqid(),
        'venue' => 'Great Hall',
        'start_at' => now(),
        'end_at' => now()->addDay(),
        'status' => 'published',
    ]);

    // Create Speaker
    Livewire::actingAs($user)
        ->test(EventCustomizer::class, ['eventId' => $event->id])
        ->call('openCreateSpeakerModal')
        ->set('speaker_name', 'Dr. Angela Osei')
        ->set('speaker_title_role', 'Lead AI Scientist')
        ->set('speaker_topic', 'AI in African Healthcare')
        ->set('speaker_is_featured', true)
        ->call('saveSpeaker')
        ->assertHasNoErrors();

    expect(EventSpeaker::query()->where('name', 'Dr. Angela Osei')->exists())->toBeTrue();
    $speaker = EventSpeaker::query()->where('name', 'Dr. Angela Osei')->first();
    expect($speaker->organization_id)->toBe($org->id)->and($speaker->is_featured)->toBeTrue();

    // Edit Speaker
    Livewire::actingAs($user)
        ->test(EventCustomizer::class, ['eventId' => $event->id])
        ->call('editSpeaker', $speaker->id)
        ->set('speaker_topic', 'AI & Genomics in Africa')
        ->call('saveSpeaker')
        ->assertHasNoErrors();

    expect($speaker->fresh()->topic)->toBe('AI & Genomics in Africa');

    // Delete Speaker
    Livewire::actingAs($user)
        ->test(EventCustomizer::class, ['eventId' => $event->id])
        ->call('deleteSpeaker', $speaker->id);

    expect(EventSpeaker::query()->whereKey($speaker->id)->exists())->toBeFalse();
});

test('org admin can manage program schedule sessions', function () {
    $org = Organization::create([
        'name' => 'Expo Org',
        'slug' => 'expo-' . uniqid(),
    ]);

    $user = User::forceCreate([
        'name' => 'Admin Kofi',
        'email' => 'admin_' . uniqid() . '@ticketlab.test',
        'password' => Hash::make('password'),
        'organization_id' => $org->id,
    ]);

    $event = Event::create([
        'organization_id' => $org->id,
        'title' => 'Expo 2026',
        'slug' => 'expo-' . uniqid(),
        'venue' => 'Auditorium',
        'start_at' => now(),
        'end_at' => now()->addDay(),
        'status' => 'published',
    ]);

    // Create Schedule Session
    Livewire::actingAs($user)
        ->test(EventCustomizer::class, ['eventId' => $event->id])
        ->call('openCreateScheduleModal')
        ->set('schedule_day_label', 'Day 1')
        ->set('schedule_session_title', 'Opening Keynote & Welcome')
        ->set('schedule_speaker_name', 'Hon. Minister of Tech')
        ->set('schedule_venue_hall', 'Main Hall A')
        ->set('schedule_start_time', '09:00 AM')
        ->set('schedule_end_time', '10:15 AM')
        ->call('saveSchedule')
        ->assertHasNoErrors();

    expect(EventSchedule::query()->where('session_title', 'Opening Keynote & Welcome')->exists())->toBeTrue();
    $session = EventSchedule::query()->where('session_title', 'Opening Keynote & Welcome')->first();
    expect($session->organization_id)->toBe($org->id)->and($session->day_label)->toBe('Day 1');

    // Delete Session
    Livewire::actingAs($user)
        ->test(EventCustomizer::class, ['eventId' => $event->id])
        ->call('deleteSchedule', $session->id);

    expect(EventSchedule::query()->whereKey($session->id)->exists())->toBeFalse();
});

test('org admin can add dynamic checkout questionnaire fields with auto-slug key', function () {
    $org = Organization::create([
        'name' => 'Church Conference Org',
        'slug' => 'church-conf-' . uniqid(),
    ]);

    $user = User::forceCreate([
        'name' => 'Admin Pastor',
        'email' => 'admin_' . uniqid() . '@ticketlab.test',
        'password' => Hash::make('password'),
        'organization_id' => $org->id,
    ]);

    $event = Event::create([
        'organization_id' => $org->id,
        'title' => 'Annual Convocation 2026',
        'slug' => 'convocation-' . uniqid(),
        'venue' => 'Campground',
        'start_at' => now(),
        'end_at' => now()->addDays(3),
        'status' => 'published',
    ]);

    // Add Dropdown Question
    Livewire::actingAs($user)
        ->test(EventCustomizer::class, ['eventId' => $event->id])
        ->call('openCreateFieldModal')
        ->set('field_label', 'Bus Pickup Location')
        ->set('field_input_type', 'select')
        ->set('field_options_raw', 'Circle Station, Madina Zongo, Kasoa Toll Booth')
        ->set('field_is_required', true)
        ->call('saveField')
        ->assertHasNoErrors();

    expect(EventFormField::query()->where('label', 'Bus Pickup Location')->exists())->toBeTrue();
    $field = EventFormField::query()->where('label', 'Bus Pickup Location')->first();
    expect($field->field_key)
        ->toBe('bus_pickup_location')
        ->and($field->input_type)
        ->toBe('select')
        ->and($field->options)
        ->toContain('Circle Station', 'Madina Zongo', 'Kasoa Toll Booth')
        ->and($field->is_required)
        ->toBeTrue();
});

test('org admin can manage FAQs', function () {
    $org = Organization::create([
        'name' => 'Music Festival Org',
        'slug' => 'music-fest-' . uniqid(),
    ]);

    $user = User::forceCreate([
        'name' => 'Admin Yaw',
        'email' => 'admin_' . uniqid() . '@ticketlab.test',
        'password' => Hash::make('password'),
        'organization_id' => $org->id,
    ]);

    $event = Event::create([
        'organization_id' => $org->id,
        'title' => 'Afro Beats Live',
        'slug' => 'afrobeats-' . uniqid(),
        'venue' => 'Beach Front',
        'start_at' => now(),
        'end_at' => now()->addDay(),
        'status' => 'published',
    ]);

    // Create FAQ
    Livewire::actingAs($user)
        ->test(EventCustomizer::class, ['eventId' => $event->id])
        ->call('openCreateFaqModal')
        ->set('faq_category', 'Tickets')
        ->set('faq_question', 'Can I transfer my pass to a friend?')
        ->set('faq_answer', 'Yes, you can forward the QR ticket link directly from your confirmation SMS or email.')
        ->call('saveFaq')
        ->assertHasNoErrors();

    expect(EventFaq::query()->where('question', 'Can I transfer my pass to a friend?')->exists())->toBeTrue();
    $faq = EventFaq::query()->where('question', 'Can I transfer my pass to a friend?')->first();
    expect($faq->organization_id)->toBe($org->id)->and($faq->category)->toBe('Tickets');

    // Delete FAQ
    Livewire::actingAs($user)->test(EventCustomizer::class, ['eventId' => $event->id])->call('deleteFaq', $faq->id);

    expect(EventFaq::query()->whereKey($faq->id)->exists())->toBeFalse();
});

test('multi-tenant isolation prevents admin from seeing or editing another tenant speaker roster', function () {
    $orgA = Organization::create(['name' => 'Org A', 'slug' => 'org-a-' . uniqid()]);
    $orgB = Organization::create(['name' => 'Org B', 'slug' => 'org-b-' . uniqid()]);

    $adminA = User::forceCreate([
        'name' => 'Admin A',
        'email' => 'admin_a_' . uniqid() . '@ticketlab.test',
        'password' => Hash::make('password'),
        'organization_id' => $orgA->id,
    ]);

    $eventB = Event::create([
        'organization_id' => $orgB->id,
        'title' => 'Org B Secret Event',
        'slug' => 'b-secret-' . uniqid(),
        'venue' => 'Secret Venue',
        'start_at' => now(),
        'end_at' => now()->addDay(),
        'status' => 'published',
    ]);

    $speakerB = EventSpeaker::create([
        'organization_id' => $orgB->id,
        'event_id' => $eventB->id,
        'name' => 'Confidential Guest B',
    ]);

    // Admin A tries to edit or delete Speaker B: fails silently / unaffected
    Livewire::actingAs($adminA)->test(EventCustomizer::class)->call('deleteSpeaker', $speakerB->id);

    expect(EventSpeaker::query()->whereKey($speakerB->id)->exists())->toBeTrue();
});

test('org admin can choose order or per-ticket scope for each question', function (): void {
    $org = Organization::create([
        'name' => 'Scope Test Org',
        'slug' => 'scope-test-' . uniqid(),
    ]);

    $user = User::forceCreate([
        'name' => 'Admin Scope',
        'email' => 'admin_' . uniqid() . '@ticketlab.test',
        'password' => Hash::make('password'),
        'organization_id' => $org->id,
    ]);

    $event = Event::create([
        'organization_id' => $org->id,
        'title' => 'Scoped Questions Event',
        'slug' => 'scoped-' . uniqid(),
        'venue' => 'Main Hall',
        'start_at' => now(),
        'end_at' => now()->addDay(),
        'status' => 'published',
    ]);

    $component = Livewire::actingAs($user)
        ->test(EventCustomizer::class, ['eventId' => $event->id])
        ->call('openCreateFieldModal')
        ->set('field_label', 'Order Note')
        ->set('field_scope', 'order')
        ->call('saveField')
        ->assertHasNoErrors()
        ->call('openCreateFieldModal')
        ->assertSet('field_scope', 'order')
        ->set('field_label', 'Badge Name')
        ->set('field_scope', 'attendee')
        ->call('saveField')
        ->assertHasNoErrors();

    $orderField = EventFormField::query()->where('label', 'Order Note')->firstOrFail();
    $attendeeField = EventFormField::query()->where('label', 'Badge Name')->firstOrFail();

    expect($orderField->scope)
        ->toBe('order')
        ->and($orderField->isPerOrder())
        ->toBeTrue()
        ->and($orderField->isPerAttendee())
        ->toBeFalse()
        ->and($attendeeField->scope)
        ->toBe('attendee')
        ->and($attendeeField->isPerAttendee())
        ->toBeTrue();

    $component->call('updateFieldScope', $orderField->id, 'attendee')->assertHasNoErrors();

    expect($orderField->refresh()->scope)->toBe('attendee');
});

test('sms template editors render placeholder chips with passes only on paid template', function (): void {
    $org = Organization::create([
        'name' => 'SMS Template Org',
        'slug' => 'sms-template-' . uniqid(),
    ]);

    $user = User::forceCreate([
        'name' => 'Admin',
        'email' => 'admin_' . uniqid() . '@ticketlab.test',
        'password' => Hash::make('password'),
        'organization_id' => $org->id,
    ]);

    $event = Event::create([
        'organization_id' => $org->id,
        'title' => 'Template Event',
        'slug' => 'template-' . uniqid(),
        'venue' => 'Hall',
        'start_at' => now(),
        'end_at' => now()->addDay(),
        'status' => 'published',
    ]);

    $html = Livewire::actingAs($user)->test(EventCustomizer::class, ['eventId' => $event->id])->html();

    $payLater = \Illuminate\Support\Str::before(
        \Illuminate\Support\Str::after($html, 'data-sms-chip-group="pay_later"'),
        'data-sms-chip-group="paid"',
    );
    $paid = \Illuminate\Support\Str::before(
        \Illuminate\Support\Str::after($html, 'data-sms-chip-group="paid"'),
        'Click a placeholder to insert it at the cursor.',
    );

    foreach ([
        '{{event_title}}',
        '{{reg_no}}',
        '{{reference}}',
        '{{currency}}',
        '{{fee}}',
        '{{link}}',
    ] as $token) {
        expect($payLater)->toContain('data-sms-token="' . $token . '"');
        expect($paid)->toContain('data-sms-token="' . $token . '"');
    }

    expect($payLater)->toContain('data-sms-token="{{pay_deadline}}"');
    expect($payLater)->not->toContain('data-sms-token="{{passes}}"');
    expect($paid)->not->toContain('data-sms-token="{{pay_deadline}}"');
    expect($paid)->toContain('data-sms-token="{{passes}}"')->toContain('(paid only)');
});

test('sms template studio renders live preview with sample values and defaults', function (): void {
    $org = Organization::create([
        'name' => 'SMS Preview Org',
        'slug' => 'sms-preview-' . uniqid(),
    ]);

    $user = User::forceCreate([
        'name' => 'Admin',
        'email' => 'admin_' . uniqid() . '@ticketlab.test',
        'password' => Hash::make('password'),
        'organization_id' => $org->id,
    ]);

    $event = Event::create([
        'organization_id' => $org->id,
        'title' => 'Praise Summit',
        'slug' => 'preview-' . uniqid(),
        'venue' => 'Hall',
        'start_at' => now(),
        'end_at' => now()->addDay(),
        'status' => 'published',
    ]);

    \App\Models\TicketType::query()->create([
        'event_id' => $event->id,
        'name' => 'Regular',
        'price' => 51,
        'total_capacity' => 100,
        'available_quantity' => 100,
        'is_active' => true,
    ]);

    $component = Livewire::actingAs($user)->test(EventCustomizer::class, ['eventId' => $event->id]);
    $html = $component->html();

    preg_match('/x-data="smsTemplatePreview\(JSON\.parse\(\'(.*?)\'\)\)"/', $html, $matches);
    expect($matches)->toHaveCount(2);

    $previewConfig = json_decode(
        json_decode('"' . $matches[1] . '"', true, 512, JSON_THROW_ON_ERROR),
        true,
        512,
        JSON_THROW_ON_ERROR,
    );

    expect($html)
        ->toContain('data-sms-template-studio')
        ->toContain('data-sms-preview="pay_later"')
        ->toContain('data-sms-preview="paid"')
        ->toContain('data-sms-preview-text="pay_later"')
        ->toContain('data-sms-preview-text="paid"')
        ->toContain('Live SMS Preview')
        ->toContain('From:')
        ->toContain('Preview sample:')
        ->toContain('Using system default')
        ->toContain('Clear to use default')
        ->toContain('Sender ID is added by the SMS gateway')
        ->toContain('Praise Summit')
        ->toContain('42KYW2SR')
        ->toContain('TKT-SAMPLE-001')
        ->toContain('51.00')
        ->toContain('1 Jan 2027')
        ->toContain('smsTemplatePreview(')
        ->not->toContain('gsm7Extended()')
        ->not->toContain('function isGsm7(')
        ->not->toContain('function summarize(')
        ->not->toContain('function render(');

    expect($previewConfig['values']['link'])->toBe(rtrim((string) config('app.url'), '/') . '/tickets/TKT-SAMPLE-001');

    $component
        ->set('sms_pay_later_template', 'Hi {{event_title}} {{reg_no}}')
        ->set('sms_paid_template', 'Paid {{event_title}} {{passes}}')
        ->call('saveSmsTemplates')
        ->assertHasNoErrors();

    $event->refresh();
    expect($event->sms_pay_later_template)->toBe('Hi {{event_title}} {{reg_no}}');
    expect($event->sms_paid_template)->toBe('Paid {{event_title}} {{passes}}');
});

test('org admin can enable or disable pay-later for an event', function (): void {
    $org = Organization::create([
        'name' => 'PayLater Org',
        'slug' => 'paylater-' . uniqid(),
    ]);

    $user = User::forceCreate([
        'name' => 'Admin',
        'email' => 'admin_' . uniqid() . '@ticketlab.test',
        'password' => Hash::make('password'),
        'organization_id' => $org->id,
    ]);

    $event = Event::create([
        'organization_id' => $org->id,
        'title' => 'PayLater Event',
        'slug' => 'paylater-' . uniqid(),
        'venue' => 'Hall',
        'start_at' => now(),
        'end_at' => now()->addDay(),
        'status' => 'published',
        'pay_later_enabled' => true,
    ]);

    Livewire::actingAs($user)
        ->test(EventCustomizer::class, ['eventId' => $event->id])
        ->assertSet('pay_later_enabled', true)
        ->set('pay_later_enabled', false)
        ->call('saveBrandAndHero')
        ->assertHasNoErrors();

    expect($event->fresh()->pay_later_enabled)->toBeFalse();

    Livewire::actingAs($user)
        ->test(EventCustomizer::class, ['eventId' => $event->id])
        ->set('pay_later_enabled', true)
        ->call('saveBrandAndHero')
        ->assertHasNoErrors();

    expect($event->fresh()->pay_later_enabled)->toBeTrue();
});
