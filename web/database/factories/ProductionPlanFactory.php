<?php

namespace Database\Factories;

use App\Models\ForecastRun;
use App\Models\ProductionLine;
use App\Models\ProductionPlan;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductionPlan>
 */
class ProductionPlanFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'production_line_id' => ProductionLine::factory(),
            'forecast_run_id' => ForecastRun::factory(),
            'demand_dataset_id' => null,
            'target_source' => 'forecast',
            'name' => fake()->randomElement(['Skenario Lebaran', 'Skenario Mingguan', 'Skenario Borongan']),
            'target_yield' => 700,
            'result_yield' => 695,
            'gap' => 5,
            'toper' => 7.4,
            'cost' => 18450,
            'xl' => [2, 1, 1, 3, 4, 1],
            'xm' => [2, 1, 0, 0, 0, 1],
            'Lact' => 12,
            'Mact' => 4,
            'S' => 0,
            'I' => 50,
            'batch' => 20,
            'alpha' => 0.9,
            'manual_reason' => null,
            'status' => 'layak',
        ];
    }

    public function forecast(): static
    {
        return $this->state(fn (array $attributes) => [
            'target_source' => 'forecast',
            'forecast_run_id' => ForecastRun::factory(),
            'manual_reason' => null,
        ]);
    }

    public function manual(): static
    {
        return $this->state(fn (array $attributes) => [
            'target_source' => 'manual',
            'forecast_run_id' => null,
            'manual_reason' => 'Pesanan borongan mendadak',
        ]);
    }

    public function layak(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'layak',
            'gap' => fake()->numberBetween(0, 10),
        ]);
    }

    public function tidakLayak(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'tidak_layak',
            'gap' => fake()->numberBetween(100, 300),
        ]);
    }

    public function pending(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'pending',
            'gap' => null,
        ]);
    }
}
