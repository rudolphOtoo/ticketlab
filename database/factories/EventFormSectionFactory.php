<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Event;
use App\Models\EventFormSection;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EventFormSection>
 */
class EventFormSectionFactory extends Factory
{
    protected $model = EventFormSection::class;

    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'event_id' => Event::factory(),
            'title' => fake()->words(3, true),
            'description' => null,
            'sort_order' => 1,
            'is_active' => true,
            'applies_to_all_ticket_types' => true,
        ];
    }
}
