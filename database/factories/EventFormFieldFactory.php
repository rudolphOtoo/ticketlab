<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Event;
use App\Models\EventFormField;
use App\Models\EventFormSection;
use App\Models\Organization;
use App\Models\TicketType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EventFormField>
 */
class EventFormFieldFactory extends Factory
{
    protected $model = EventFormField::class;

    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'event_id' => Event::factory(),
            'event_form_section_id' => null,
            'field_key' => fake()->unique()->slug(2),
            'label' => fake()->words(3, true),
            'input_type' => 'text',
            'scope' => 'order',
            'placeholder' => null,
            'options' => null,
            'validation_rules' => null,
            'is_required' => false,
            'sort_order' => 1,
            'is_active' => true,
            'applies_to_all_ticket_types' => true,
        ];
    }

    public function sectioned(EventFormSection $section): static
    {
        return $this->state(fn(): array => [
            'organization_id' => $section->organization_id,
            'event_id' => $section->event_id,
            'event_form_section_id' => $section->id,
        ]);
    }

    public function forTicketTypes(TicketType ...$ticketTypes): static
    {
        return $this->state(fn(): array => [
            'applies_to_all_ticket_types' => false,
        ])->afterCreating(function (EventFormField $field) use ($ticketTypes): void {
            $field->ticketTypes()->sync(collect($ticketTypes)->pluck('id')->all());
        });
    }
}
