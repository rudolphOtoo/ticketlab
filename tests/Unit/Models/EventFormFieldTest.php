<?php

declare(strict_types=1);

uses(Tests\TestCase::class, \Illuminate\Foundation\Testing\RefreshDatabase::class);

use App\Models\Event;
use App\Models\EventFormField;
use App\Models\EventFormSection;
use App\Models\TicketType;

test('form field applies to all ticket types by default', function (): void {
    $field = EventFormField::factory()->create(['applies_to_all_ticket_types' => true]);

    expect($field->appliesToTicketType(999))->toBeTrue();
});

test('form field can be scoped to specific ticket types', function (): void {
    $event = Event::factory()->create();
    $ticketA = TicketType::factory()->for($event)->create();
    $ticketB = TicketType::factory()->for($event)->create();
    $field = EventFormField::factory()->for($event)->create(['applies_to_all_ticket_types' => false]);
    $field->ticketTypes()->sync([$ticketA->id]);

    expect($field->fresh()->appliesToTicketType($ticketA->id))
        ->toBeTrue()
        ->and($field->fresh()->appliesToTicketType($ticketB->id))
        ->toBeFalse()
        ->and($field->fresh()->appliesToTicketType(null))
        ->toBeFalse();
});

test('a field inside a ticket-specific section is not applicable to other tickets', function (): void {
    $event = Event::factory()->create();
    $ticketA = TicketType::factory()->for($event)->create();
    $ticketB = TicketType::factory()->for($event)->create();
    $section = EventFormSection::factory()->for($event)->create(['applies_to_all_ticket_types' => false]);
    $section->ticketTypes()->sync([$ticketA->id]);
    $field = EventFormField::factory()->for($event)->create([
        'event_form_section_id' => $section->id,
        'applies_to_all_ticket_types' => true,
    ]);

    expect($field->fresh(['section.ticketTypes'])->appliesToTicketType($ticketA->id))
        ->toBeTrue()
        ->and($field->fresh(['section.ticketTypes'])->appliesToTicketType($ticketB->id))
        ->toBeFalse();
});
