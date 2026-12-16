<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Organization;
use App\Models\SmsOptOut;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SmsOptOut>
 */
class SmsOptOutFactory extends Factory
{
    protected $model = SmsOptOut::class;

    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'phone' => '233244123456',
            'opted_out_at' => now(),
        ];
    }

    public function platform(): static
    {
        return $this->state(fn(): array => [
            'organization_id' => null,
        ]);
    }
}
