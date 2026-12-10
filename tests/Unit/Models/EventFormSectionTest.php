<?php

declare(strict_types=1);

uses(Tests\TestCase::class, \Illuminate\Foundation\Testing\RefreshDatabase::class);

use App\Models\Event;
use App\Models\EventFormSection;
use App\Models\TicketType;

test('form section applies to all ticket types by default', function (): void {
    $section = EventFormSection::factory()->create(['applies_to_all_ticket_types' => true]);

    expect($section->appliesToTicketType(123))->toBeTrue();
});

test('form section can be scoped to specific ticket types', function (): void {
    $event = Event::factory()->create();
    $ticketA = TicketType::factory()->for($event)->create();
    $ticketB = TicketType::factory()->for($event)->create();
    $section = EventFormSection::factory()->for($event)->create(['applies_to_all_ticket_types' => false]);
    $section->ticketTypes()->sync([$ticketA->id]);

    expect($section->fresh()->appliesToTicketType($ticketA->id))
        ->toBeTrue()
        ->and($section->fresh()->appliesToTicketType($ticketB->id))
        ->toBeFalse();
});
