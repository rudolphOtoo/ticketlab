<?php

declare(strict_types=1);

use App\Livewire\Admin\DataExportCentral;
use App\Livewire\Admin\EventCustomizer;
use App\Livewire\Public\EventShow;
use App\Models\Attendee;
use App\Models\Event;
use App\Models\EventFormField;
use App\Models\Order;
use App\Models\Organization;
use App\Models\TicketType;
use App\Models\User;
use App\Services\Payment\OrderFulfillmentService;
use Livewire\Livewire;

/*
 |--------------------------------------------------------------------------
 | Registration questions: checkout modal → stored answers → export columns
 |--------------------------------------------------------------------------
 | Runs the real checkout and fulfilment path, so the export reads answers in
 | exactly the shape online buyers produce them.
 */

beforeEach(function (): void {
    $this->org = Organization::factory()->create(['slug' => 'grace-hub']);
    $this->zone = payable_zone($this->org);
    $this->admin = User::factory()->create()->assignMembership('admin', $this->org->id);
    $this->event = Event::factory()->create([
        'organization_id' => $this->org->id,
        'slug' => 'leaders-summit',
        'status' => 'published',
    ]);
    $this->ticket = TicketType::factory()->create([
        'event_id' => $this->event->id,
        'price' => 50,
        'total_capacity' => 100,
        'available_quantity' => 100,
    ]);

    $field = fn(array $attributes): EventFormField => EventFormField::create([
        'organization_id' => $this->org->id,
        'event_id' => $this->event->id,
        'is_required' => false,
        ...$attributes,
    ]);

    $field([
        'field_key' => 't_shirt_size',
        'label' => 'T-Shirt Size',
        'field_type' => 'select',
        'options' => ['Small', 'Large'],
        'is_required' => true,
        'sort_order' => 1,
    ]);
    $field([
        'field_key' => 'bus_route',
        'label' => 'Bus Route',
        'field_type' => 'radio',
        'options' => ['Accra, Madina', 'Kumasi, Adum'],
        'sort_order' => 2,
    ]);
    $field(['field_key' => 'dietary', 'label' => 'Dietary Requirements', 'field_type' => 'text', 'sort_order' => 3]);
    $field(['field_key' => 'photo_consent', 'label' => 'Photo Consent', 'field_type' => 'checkbox', 'sort_order' => 4]);
    $field([
        'field_key' => 'retired_question',
        'label' => 'Retired Question',
        'field_type' => 'text',
        'is_required' => true,
        'is_active' => false,
        'sort_order' => 5,
    ]);
});

function checkout_with(object $test, array $answers, int $quantity = 1): \Livewire\Features\SupportTesting\Testable
{
    $component = Livewire::test(EventShow::class, ['org_slug' => 'grace-hub', 'event_slug' => 'leaders-summit'])
        ->set('ticketTypeId', $test->ticket->id)
        ->set('quantity', $quantity)
        ->set('customerName', 'Kofi Boateng')
        ->set('customerEmail', 'kofi@example.com')
        ->set('customerPhone', '0244998877')
        ->set('customerPhoneConfirmation', '0244998877')
        ->set('subdivisionId', $test->zone->id);

    foreach ($answers as $key => $value) {
        $component->set("customFieldResponses.{$key}", $value);
    }

    return $component->checkoutAsShown();
}

function paid_attendee(\Livewire\Features\SupportTesting\Testable $checkout): Attendee
{
    $order = Order::query()->where('reference', $checkout->get('orderReference'))->firstOrFail();

    return app(OrderFulfillmentService::class)
        ->fulfill($order, [
            'reference' => $order->reference,
            'status' => 'success',
            'amount' => $order->gross_pesewas,
            'currency' => 'GHS',
            'channel' => 'mobile_money',
            ...paystack_routing($order),
        ])
        ->attendees->firstOrFail();
}

/**
 * @return list<array<string, string>>
 */
function exported_rows(object $test, ?int $eventId): array
{
    // A null event id is the "All events" choice in the export page's event picker.
    $response = Livewire::actingAs($test->admin)
        ->test(DataExportCentral::class)
        ->set('selectedEventId', $eventId)
        ->instance()
        ->exportAttendeeCsv();

    ob_start();
    $response->sendContent();
    $lines = array_map(static fn(string $line): array => str_getcsv(
        $line,
        ',',
        '"',
        '',
    ), array_filter(explode("\n", ltrim((string) ob_get_clean(), "\u{FEFF}"))));
    $header = array_shift($lines);

    return array_map(static fn(array $line): array => array_combine($header, $line), array_values($lines));
}

test('the checkout modal renders every active registration question with its options', function (): void {
    Livewire::test(EventShow::class, ['org_slug' => 'grace-hub', 'event_slug' => 'leaders-summit'])
        ->set('ticketTypeId', $this->ticket->id)
        ->assertSeeHtml('wire:model="customFieldResponses.t_shirt_size"')
        ->assertSeeHtml('wire:model="customFieldResponses.bus_route"')
        ->assertSeeHtml('wire:model="customFieldResponses.dietary"')
        ->assertSeeHtml('wire:model="customFieldResponses.photo_consent"')
        ->assertSeeHtml('value="Accra, Madina"')
        ->assertSee('T-Shirt Size')
        ->assertDontSeeHtml('customFieldResponses.retired_question')
        ->assertDontSee('Retired Question');
});

test('answers are validated against the question type and options, commas included', function (): void {
    checkout_with($this, ['bus_route' => 'Accra, Madina'])->assertHasErrors(['customFieldResponses.t_shirt_size']);
    checkout_with($this, ['t_shirt_size' => 'Huge'])->assertHasErrors(['customFieldResponses.t_shirt_size']);
    checkout_with($this, ['t_shirt_size' => 'Large', 'bus_route' => 'Accra'])->assertHasErrors([
        'customFieldResponses.bus_route',
    ]);
    checkout_with($this, ['t_shirt_size' => 'Large', 'photo_consent' => 'maybe'])->assertHasErrors([
        'customFieldResponses.photo_consent',
    ]);
    checkout_with($this, ['t_shirt_size' => 'Large', 'bus_route' => 'Accra, Madina'])->assertHasNoErrors();
});

test('a switched-off required question never blocks checkout', function (): void {
    checkout_with($this, ['t_shirt_size' => 'Small'])
        ->assertHasNoErrors()
        ->assertSet('orderReference', fn($ref) => is_string($ref));
});

test('submitted answers are stored on the order and on the issued pass', function (): void {
    $checkout = checkout_with($this, [
        't_shirt_size' => 'Large',
        'bus_route' => 'Kumasi, Adum',
        'dietary' => '<b>Vegan</b>',
        'photo_consent' => true,
    ])->assertHasNoErrors();

    $order = Order::query()->where('reference', $checkout->get('orderReference'))->firstOrFail();

    $stored = collect($order->metadata['custom_fields'] ?? []);
    $shirt = $stored->firstWhere('key', 't_shirt_size');

    expect($shirt)
        ->not->toBeNull()->and($shirt['label'])->toBe('T-Shirt Size')->and($shirt['value'])->toBe('Large')->and(
            $shirt['id'],
        )->toBeInt()->and($stored->pluck('key')->all())
        ->not->toContain('retired_question')->and($order->metadata['form_responses']['t_shirt_size'])->toBe('Large');

    $attendee = paid_attendee($checkout);

    expect($attendee->answerFor('t_shirt_size'))
        ->toBe('Large')
        ->and($attendee->answerFor('bus_route'))
        ->toBe('Kumasi, Adum')
        ->and($attendee->answerFor('dietary'))
        ->toBe('Vegan')
        ->and($attendee->answerFor('photo_consent'))
        ->toBeTrue();
});

test('an untouched optional confirmation box stays unanswered instead of storing false', function (): void {
    $checkout = checkout_with($this, ['t_shirt_size' => 'Large'])->assertHasNoErrors();

    $order = Order::query()->where('reference', $checkout->get('orderReference'))->firstOrFail();

    expect(collect($order->metadata['custom_fields'] ?? [])->pluck('key')->all())
        ->toContain('t_shirt_size')
        ->not->toContain('photo_consent');

    $attendee = paid_attendee($checkout);

    expect($attendee->answerFor('photo_consent'))->toBeNull();
});

test('renaming a question key carries its stored answers to the new key', function (): void {
    $checkout = checkout_with($this, ['t_shirt_size' => 'Large', 'dietary' => 'Vegan'])->assertHasNoErrors();
    $attendee = paid_attendee($checkout);

    $field = EventFormField::query()
        ->where('event_id', $this->event->id)
        ->where('field_key', 't_shirt_size')
        ->firstOrFail();

    Livewire::actingAs($this->admin)
        ->test(EventCustomizer::class, ['eventId' => $this->event->id])
        ->call('editField', $field->id)
        ->set('field_key', 'tee_size')
        ->call('saveField')
        ->assertHasNoErrors();

    $order = Order::query()->where('reference', $checkout->get('orderReference'))->firstOrFail();

    expect($order->metadata['custom_fields'])
        ->toHaveKey('tee_size')
        ->not->toHaveKey('t_shirt_size')->and($order->metadata['custom_fields']['tee_size']['value'])->toBe(
            'Large',
        )->and($order->metadata['custom_fields']['tee_size']['key'])->toBe('tee_size')->and(
            $order->metadata['custom_fields'],
        )->toHaveKey('dietary')->and($order->metadata['form_responses']['tee_size'])->toBe('Large')->and(
            $order->metadata['form_responses'],
        )
        ->not->toHaveKey('t_shirt_size')->and($order->metadata['attendee_custom_fields'][0])->toHaveKey('tee_size')
        ->not->toHaveKey('t_shirt_size');

    expect($attendee->fresh()->answerFor('tee_size'))
        ->toBe('Large')
        ->and($attendee->fresh()->answerFor('t_shirt_size'))
        ->toBeNull();

    // The export reads the live key, so the renamed answers land in the same column as before.
    [$row] = exported_rows($this, $this->event->id);

    expect($row['T-Shirt Size'])->toBe('Large');
});

test('renaming a question never overwrites an answer already stored under the new key', function (): void {
    $checkout = checkout_with($this, ['t_shirt_size' => 'Large', 'dietary' => 'Vegan'])->assertHasNoErrors();
    $attendee = paid_attendee($checkout);
    $order = Order::query()->where('reference', $checkout->get('orderReference'))->firstOrFail();

    // Something was already recorded under `tee_size`, the key this question is about to take over.
    $earlier = ['id' => 999, 'key' => 'tee_size', 'label' => 'T-Shirt Size', 'type' => 'select', 'value' => 'Small'];
    $metadata = $order->metadata;
    $metadata['custom_fields']['tee_size'] = $earlier;
    $metadata['form_responses']['tee_size'] = 'Small';
    $metadata['attendee_custom_fields'][0]['tee_size'] = $earlier;
    $order->update(['metadata' => $metadata]);
    $attendee->update(['custom_fields' => [...$attendee->custom_fields, 'tee_size' => $earlier]]);

    $field = EventFormField::query()
        ->where('event_id', $this->event->id)
        ->where('field_key', 't_shirt_size')
        ->firstOrFail();

    Livewire::actingAs($this->admin)
        ->test(EventCustomizer::class, ['eventId' => $this->event->id])
        ->call('editField', $field->id)
        ->set('field_key', 'tee_size')
        ->call('saveField')
        ->assertHasNoErrors();

    $order->refresh();

    expect($order->metadata['custom_fields']['tee_size']['value'])
        ->toBe('Small')
        ->and($order->metadata['custom_fields']['t_shirt_size']['value'])
        ->toBe('Large')
        ->and($order->metadata['form_responses']['tee_size'])
        ->toBe('Small')
        ->and($order->metadata['form_responses']['t_shirt_size'])
        ->toBe('Large')
        ->and($order->metadata['attendee_custom_fields'][0]['tee_size']['value'])
        ->toBe('Small')
        ->and($order->metadata['attendee_custom_fields'][0]['t_shirt_size']['value'])
        ->toBe('Large')
        ->and($order->metadata['custom_fields'])
        ->toHaveKey('dietary');

    // The question's own answer survived under each key instead of one replacing the other.
    expect($attendee->fresh()->answerFor('tee_size'))
        ->toBe('Small')
        ->and($attendee->fresh()->answerFor('t_shirt_size'))
        ->toBe('Large');
});

test('renaming a per-ticket question keeps each pass its own answer', function (): void {
    $field = EventFormField::create([
        'organization_id' => $this->org->id,
        'event_id' => $this->event->id,
        'field_key' => 'tie_color',
        'label' => 'Tie Colour',
        'input_type' => 'select',
        'scope' => 'attendee',
        'options' => ['Black', 'White'],
        'sort_order' => 6,
    ]);

    $checkout = checkout_with(
        $this,
        [
            't_shirt_size' => 'Large',
            'tie_color__per_attendee.0' => 'Black',
            'tie_color__per_attendee.1' => 'White',
        ],
        quantity: 2,
    )->assertHasNoErrors();

    $order = Order::query()->where('reference', $checkout->get('orderReference'))->firstOrFail();

    app(OrderFulfillmentService::class)->fulfill($order, [
        'reference' => $order->reference,
        'status' => 'success',
        'amount' => $order->gross_pesewas,
        'currency' => 'GHS',
        'channel' => 'mobile_money',
        ...paystack_routing($order),
    ]);

    $passes = $order->attendees()->orderBy('id')->get();

    expect($passes)
        ->toHaveCount(2)
        ->and($passes[0]->answerFor('tie_color'))
        ->toBe('Black')
        ->and($passes[1]->answerFor('tie_color'))
        ->toBe('White');

    Livewire::actingAs($this->admin)
        ->test(EventCustomizer::class, ['eventId' => $this->event->id])
        ->call('editField', $field->id)
        ->set('field_key', 'neckwear')
        ->call('saveField')
        ->assertHasNoErrors();

    $order->refresh();

    expect($order->metadata['attendee_custom_fields'][0]['neckwear']['value'])
        ->toBe('Black')
        ->and($order->metadata['attendee_custom_fields'][1]['neckwear']['value'])
        ->toBe('White')
        ->and($order->metadata['attendee_custom_fields'][0])
        ->not->toHaveKey('tie_color')->and($order->metadata['attendee_custom_fields'][1])
        ->not->toHaveKey('tie_color');

    $passes = $order->attendees()->orderBy('id')->get();

    expect($passes[0]->fresh()->answerFor('neckwear'))
        ->toBe('Black')
        ->and($passes[1]->fresh()->answerFor('neckwear'))
        ->toBe('White')
        ->and($passes[0]->fresh()->answerFor('tie_color'))
        ->toBeNull()
        ->and($passes[1]->fresh()->answerFor('tie_color'))
        ->toBeNull();
});

test('the attendee csv unrolls each question into its own column with the plain answer', function (): void {
    paid_attendee(checkout_with($this, [
        't_shirt_size' => 'Large',
        'bus_route' => 'Accra, Madina',
        'photo_consent' => true,
    ]));

    [$row] = exported_rows($this, $this->event->id);

    expect($row)
        ->toHaveKeys([
            'T-Shirt Size',
            'Bus Route',
            'Dietary Requirements',
            'Photo Consent',
            'Retired Question',
        ])
        ->and($row['T-Shirt Size'])
        ->toBe('Large')
        ->and($row['Bus Route'])
        ->toBe('Accra, Madina')
        ->and($row['Dietary Requirements'])
        ->toBe('')
        ->and($row['Photo Consent'])
        ->toBe('Yes')
        ->and($row['Name'])
        ->toBe('Kofi Boateng');
});

test('an all-events export unrolls questions from every event', function (): void {
    paid_attendee(checkout_with($this, ['t_shirt_size' => 'Small']));

    $other = Event::factory()->create(['organization_id' => $this->org->id]);
    EventFormField::create([
        'organization_id' => $this->org->id,
        'event_id' => $other->id,
        'field_key' => 'shirt',
        'label' => 'T-Shirt Size',
        'field_type' => 'text',
    ]);
    EventFormField::create([
        'organization_id' => $this->org->id,
        'event_id' => $other->id,
        'field_key' => 'church',
        'label' => 'Home Church',
        'field_type' => 'text',
    ]);
    Attendee::factory()->create([
        'organization_id' => $this->org->id,
        'ticket_type_id' => TicketType::factory()->create(['event_id' => $other->id])->id,
        'name' => 'Ama Mensah',
        'custom_fields' => ['shirt' => 'XL', 'church' => 'Grace Chapel'],
    ]);

    $rows = collect(exported_rows($this, null))->keyBy('Name');

    expect($rows['Kofi Boateng']['T-Shirt Size'])
        ->toBe('Small')
        ->and($rows['Kofi Boateng']['Home Church'])
        ->toBe('')
        ->and($rows['Ama Mensah']['T-Shirt Size'])
        ->toBe('XL')
        ->and($rows['Ama Mensah']['Home Church'])
        ->toBe('Grace Chapel');
});

test('a question labelled like a standard column never overwrites it', function (): void {
    EventFormField::create([
        'organization_id' => $this->org->id,
        'event_id' => $this->event->id,
        'field_key' => 'work_email',
        'label' => 'Email',
        'field_type' => 'text',
        'sort_order' => 6,
    ]);

    paid_attendee(checkout_with($this, ['t_shirt_size' => 'Large', 'work_email' => 'kofi@work.example']));

    [$row] = exported_rows($this, $this->event->id);

    expect($row['Email'])->toBe('kofi@example.com')->and($row['Email (work_email)'])->toBe('kofi@work.example');
});

test('multi-select checkbox and typed fields validate and export as clean values', function (): void {
    EventFormField::create([
        'organization_id' => $this->org->id,
        'event_id' => $this->event->id,
        'field_key' => 'sessions',
        'label' => 'Sessions',
        'field_type' => 'checkbox',
        'options' => ['Day 1', 'Day 2', 'Day 3'],
        'is_required' => true,
        'sort_order' => 7,
    ]);
    EventFormField::create([
        'organization_id' => $this->org->id,
        'event_id' => $this->event->id,
        'field_key' => 'age',
        'label' => 'Age',
        'field_type' => 'number',
        'is_required' => true,
        'sort_order' => 8,
    ]);
    EventFormField::create([
        'organization_id' => $this->org->id,
        'event_id' => $this->event->id,
        'field_key' => 'contact_email',
        'label' => 'Contact Email',
        'field_type' => 'email',
        'is_required' => false,
        'sort_order' => 9,
    ]);

    checkout_with($this, ['t_shirt_size' => 'Small', 'sessions' => ['Bad'], 'age' => 'nope'])->assertHasErrors([
        'customFieldResponses.sessions.0',
        'customFieldResponses.age',
    ]);

    paid_attendee(checkout_with($this, [
        't_shirt_size' => 'Small',
        'sessions' => ['Day 1', 'Day 3'],
        'age' => '32',
        'contact_email' => 'TEST@EXAMPLE.COM',
    ]));

    [$row] = exported_rows($this, $this->event->id);

    expect($row['Sessions'])
        ->toBe('Day 1, Day 3')
        ->and($row['Age'])
        ->toBe('32')
        ->and($row['Contact Email'])
        ->toBe('test@example.com');
});

test('xlsx roster exports questionnaire columns safely with stable order and formula neutralization', function (): void {
    EventFormField::create([
        'organization_id' => $this->org->id,
        'event_id' => $this->event->id,
        'field_key' => 'notes',
        'label' => 'Notes',
        'field_type' => 'text',
        'sort_order' => 6,
    ]);

    paid_attendee(checkout_with($this, [
        't_shirt_size' => 'Large',
        'dietary' => '=SUM(A1:A2)',
    ]));

    $response = Livewire::actingAs($this->admin)
        ->test(DataExportCentral::class)
        ->set('selectedEventId', $this->event->id)
        ->instance()
        ->exportAnalyticsXlsx();

    $reader = \PhpOffice\PhpSpreadsheet\IOFactory::createReader('Xlsx');
    $book = $reader->load($response->getFile()->getPathname());
    $sheet = $book->getSheetByNameOrThrow('Attendee Roster');
    $rows = $sheet->toArray(null, false, false);
    $header = $rows[0];
    $data = array_combine($header, $rows[1]);

    $tshirtIndex = array_search('T-Shirt Size', $header, true);
    $busIndex = array_search('Bus Route', $header, true);
    $notesIndex = array_search('Notes', $header, true);

    expect($tshirtIndex)
        ->not
        ->toBeFalse()
        ->and($busIndex)
        ->toBeGreaterThan($tshirtIndex)
        ->and($notesIndex)
        ->toBeGreaterThan($busIndex)
        ->and($data['Dietary Requirements'])
        ->toBe('=SUM(A1:A2)');

    $cell = $sheet->getCell(
        \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(
            (int) array_search('Dietary Requirements', $header, true) + 1,
        )
            . '2',
    );
    expect($cell->getDataType())->toBe(\PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
});

test('buying multiple tickets persists questionnaire answers to each attendee', function (): void {
    $component = Livewire::test(EventShow::class, ['org_slug' => 'grace-hub', 'event_slug' => 'leaders-summit'])
        ->set('ticketTypeId', $this->ticket->id)
        ->set('quantity', 2)
        ->set('customerName', 'Group Buyer')
        ->set('customerEmail', 'group@example.com')
        ->set('customerPhone', '0244000000')
        ->set('customerPhoneConfirmation', '0244000000')
        ->set('subdivisionId', $this->zone->id)
        ->set('customFieldResponses.t_shirt_size', 'Small');

    $component = $component->checkoutAsShown()->assertHasNoErrors();
    $order = Order::query()->where('reference', $component->get('orderReference'))->firstOrFail();

    $attendees = app(OrderFulfillmentService::class)->fulfill($order, [
        'reference' => $order->reference,
        'status' => 'success',
        'amount' => $order->gross_pesewas,
        'currency' => 'GHS',
        'channel' => 'mobile_money',
        ...paystack_routing($order),
    ])->attendees;

    expect($attendees)
        ->toHaveCount(2)
        ->and($attendees[0]->answerFor('t_shirt_size'))
        ->toBe('Small')
        ->and($attendees[1]->answerFor('t_shirt_size'))
        ->toBe('Small')
        ->and($attendees[0]->custom_fields)
        ->toBeArray()
        ->and($attendees[1]->custom_fields)
        ->toBeArray();
});

test('per-ticket questions render one grouped section per selected ticket', function (): void {
    EventFormField::create([
        'organization_id' => $this->org->id,
        'event_id' => $this->event->id,
        'field_key' => 'badge_name',
        'label' => 'Badge Name',
        'field_type' => 'text',
        'scope' => 'attendee',
        'is_required' => true,
        'sort_order' => 6,
    ]);

    Livewire::test(EventShow::class, ['org_slug' => 'grace-hub', 'event_slug' => 'leaders-summit'])
        ->set('ticketTypeId', $this->ticket->id)
        ->set('quantity', 2)
        ->assertSee('Per-ticket answers')
        ->assertSee('Ticket 1 details')
        ->assertSee('Ticket 2 details')
        ->assertSeeHtml('wire:model="customFieldResponses.badge_name__per_attendee.0"')
        ->assertSeeHtml('wire:model="customFieldResponses.badge_name__per_attendee.1"');
});

test('per-ticket validation errors identify the ticket index', function (): void {
    EventFormField::create([
        'organization_id' => $this->org->id,
        'event_id' => $this->event->id,
        'field_key' => 'badge_name',
        'label' => 'Badge Name',
        'field_type' => 'text',
        'scope' => 'attendee',
        'is_required' => true,
        'sort_order' => 6,
    ]);

    Livewire::test(EventShow::class, ['org_slug' => 'grace-hub', 'event_slug' => 'leaders-summit'])
        ->set('ticketTypeId', $this->ticket->id)
        ->set('quantity', 2)
        ->set('customerName', 'Group Buyer')
        ->set('customerEmail', 'group@example.com')
        ->set('customerPhone', '0244000000')
        ->set('customerPhoneConfirmation', '0244000000')
        ->set('subdivisionId', $this->zone->id)
        ->set('customFieldResponses.t_shirt_size', 'Large')
        ->set('customFieldResponses.badge_name__per_attendee.0', 'Kofi Boateng')
        ->checkoutAsShown()
        ->assertHasErrors(['customFieldResponses.badge_name__per_attendee.1'])
        ->assertHasNoErrors(['customFieldResponses.badge_name__per_attendee.0']);
});

test('buying multiple tickets stores each attendee scoped answer on its own pass', function (): void {
    EventFormField::create([
        'organization_id' => $this->org->id,
        'event_id' => $this->event->id,
        'field_key' => 'badge_name',
        'label' => 'Badge Name',
        'field_type' => 'text',
        'scope' => 'attendee',
        'is_required' => true,
        'sort_order' => 6,
    ]);

    $component = Livewire::test(EventShow::class, ['org_slug' => 'grace-hub', 'event_slug' => 'leaders-summit'])
        ->set('ticketTypeId', $this->ticket->id)
        ->set('quantity', 2)
        ->set('customerName', 'Group Buyer')
        ->set('customerEmail', 'group@example.com')
        ->set('customerPhone', '0244000000')
        ->set('customerPhoneConfirmation', '0244000000')
        ->set('subdivisionId', $this->zone->id)
        ->set('customFieldResponses.t_shirt_size', 'Large')
        ->set('customFieldResponses.badge_name__per_attendee.0', 'Kofi Boateng')
        ->set('customFieldResponses.badge_name__per_attendee.1', 'Ama Mensah')
        ->checkoutAsShown()
        ->assertHasNoErrors();

    $order = Order::query()->where('reference', $component->get('orderReference'))->firstOrFail();
    $attendees = app(OrderFulfillmentService::class)->fulfill($order, [
        'reference' => $order->reference,
        'status' => 'success',
        'amount' => $order->gross_pesewas,
        'currency' => 'GHS',
        'channel' => 'mobile_money',
        ...paystack_routing($order),
    ])->attendees;

    expect($attendees)
        ->toHaveCount(2)
        ->and($attendees[0]->answerFor('badge_name'))
        ->toBe('Kofi Boateng')
        ->and($attendees[1]->answerFor('badge_name'))
        ->toBe('Ama Mensah')
        ->and($attendees[0]->answerFor('t_shirt_size'))
        ->toBe('Large')
        ->and($attendees[1]->answerFor('t_shirt_size'))
        ->toBe('Large');
});

test('the xlsx roster shows each attendee their own scoped answer', function (): void {
    EventFormField::create([
        'organization_id' => $this->org->id,
        'event_id' => $this->event->id,
        'field_key' => 'badge_name',
        'label' => 'Badge Name',
        'field_type' => 'text',
        'scope' => 'attendee',
        'is_required' => true,
        'sort_order' => 6,
    ]);

    $component = Livewire::test(EventShow::class, ['org_slug' => 'grace-hub', 'event_slug' => 'leaders-summit'])
        ->set('ticketTypeId', $this->ticket->id)
        ->set('quantity', 2)
        ->set('customerName', 'Group Buyer')
        ->set('customerEmail', 'group@example.com')
        ->set('customerPhone', '0244000000')
        ->set('customerPhoneConfirmation', '0244000000')
        ->set('subdivisionId', $this->zone->id)
        ->set('customFieldResponses.t_shirt_size', 'Large')
        ->set('customFieldResponses.badge_name__per_attendee.0', 'Kofi Boateng')
        ->set('customFieldResponses.badge_name__per_attendee.1', 'Ama Mensah')
        ->checkoutAsShown()
        ->assertHasNoErrors();

    $order = Order::query()->where('reference', $component->get('orderReference'))->firstOrFail();

    app(OrderFulfillmentService::class)->fulfill($order, [
        'reference' => $order->reference,
        'status' => 'success',
        'amount' => $order->gross_pesewas,
        'currency' => 'GHS',
        'channel' => 'mobile_money',
        ...paystack_routing($order),
    ]);

    $response = Livewire::actingAs($this->admin)
        ->test(DataExportCentral::class)
        ->set('selectedEventId', $this->event->id)
        ->instance()
        ->exportAnalyticsXlsx();

    $reader = \PhpOffice\PhpSpreadsheet\IOFactory::createReader('Xlsx');
    $book = $reader->load($response->getFile()->getPathname());
    $sheet = $book->getSheetByNameOrThrow('Attendee Roster');
    $rows = $sheet->toArray(null, false, false);
    $header = $rows[0];
    $byName = collect(array_slice($rows, 1))
        ->map(static fn(array $row): array => array_combine($header, $row))
        ->keyBy('Name');

    expect($header)
        ->toContain('Badge Name')
        ->and($byName['Group Buyer #1']['Badge Name'])
        ->toBe('Kofi Boateng')
        ->and($byName['Group Buyer #2']['Badge Name'])
        ->toBe('Ama Mensah')
        ->and($byName['Group Buyer #1']['T-Shirt Size'])
        ->toBe('Large')
        ->and($byName['Group Buyer #2']['T-Shirt Size'])
        ->toBe('Large');
});
