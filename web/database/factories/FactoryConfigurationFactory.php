<?php

namespace Database\Factories;

use App\Models\FactoryConfiguration;
use App\Models\ProductionLine;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FactoryConfiguration>
 */
class FactoryConfigurationFactory extends Factory
{
    protected $model = FactoryConfiguration::class;

    public function definition(): array
    {
        return [
            'production_line_id' => ProductionLine::factory(),
            'version' => fake()->unique()->numberBetween(1, 100),
            'Rmin' => 900,
            'Rmax' => 1700,
            'Tmax' => 12,
            'CLdaily' => 300,
            'train_n_samples' => 1000,
            'train_splits' => [0.25, 0.5, 0.75],
            'is_active' => false,
            'change_reason' => null,
        ];
    }

    public function active(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => true,
        ]);
    }
}
