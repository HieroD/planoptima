<?php

namespace Database\Factories;

use App\Models\DemandDataset;
use App\Models\ForecastRun;
use App\Models\ProductionLine;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ForecastRun>
 */
class ForecastRunFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'demand_dataset_id' => DemandDataset::factory(),
            'production_line_id' => ProductionLine::factory(),
            'horizon' => 7,
            'arima_order' => ['p' => 1, 'd' => 1, 'q' => 1, 'AIC' => 123, 'BIC' => 130],
            'ensemble_weights' => [
                'wA' => 0.6,
                'wL' => 0.4,
                'method' => 'inverse_error',
                'varA' => 64,
                'varL' => 144,
                'cov' => 10,
                'E_A' => 8,
                'E_L' => 12,
            ],
            'metrics' => [
                'arima' => ['mae' => 8, 'rmse' => 10, 'mape_conditional' => 9.27, 'mape_coverage' => 80, 'wape' => 10.87, 'mase' => 0.9],
                'lstm' => ['mae' => 12, 'rmse' => 15, 'mape_conditional' => 12.5, 'mape_coverage' => 75, 'wape' => 14.2, 'mase' => 1.1],
                'ensemble' => ['mae' => 7, 'rmse' => 9, 'mape_conditional' => 8.1, 'mape_coverage' => 85, 'wape' => 9.5, 'mase' => 0.8],
            ],
            'e_alpha' => 15.2,
            'status' => 'completed',
        ];
    }

    public function failed(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'failed',
            'error_message' => 'Training failed',
        ]);
    }

    public function training(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'training',
        ]);
    }
}
