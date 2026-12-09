<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\OfferingCategory;
use App\Models\Event;
use App\Models\Organization;
use App\Models\Subdivision;
use App\Models\User;
use App\Models\ZoneOffering;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ZoneOffering>
 */
class ZoneOfferingFactory extends Factory
{
    protected $model = ZoneOffering::class;

    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'event_id' => Event::factory(),
            'subdivision_id' => Subdivision::factory(),
            'recorded_by' => User::factory(),
            'updated_by' => null,
            'collection_date' => now()->toDateString(),
            'program_day_label' => 'Day 1 ' . OfferingCategory::Offering->label(),
            'category' => OfferingCategory::Offering,
            'amount' => 100.00,
            'currency' => 'GHS',
            'notes' => null,
            'metadata' => null,
        ];
    }
}
