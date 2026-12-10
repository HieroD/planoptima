<?php

namespace Database\Factories;

use App\Models\DemandDataset;
use App\Models\ProductionLine;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DemandDataset>
 */
class DemandDatasetFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $start = fake()->dateTimeBetween('-90 days', '-30 days');
        $end = fake()->dateTimeBetween('-29 days', 'now');

        return [
            'production_line_id' => ProductionLine::factory(),
            'original_filename' => 'demand-'.fake()->date('Y-m-d').'.csv',
            'row_count' => fake()->numberBetween(30, 365),
            'date_start' => $start->format('Y-m-d'),
            'date_end' => $end->format('Y-m-d'),
            'n_missing' => fake()->numberBetween(0, 5),
            'n_zero' => fake()->numberBetween(0, 10),
            'pi_day' => [
                '0' => 0.14,
                '1' => 0.15,
                '2' => 0.14,
                '3' => 0.15,
                '4' => 0.16,
                '5' => 0.12,
                '6' => 0.14,
            ],
            'metadata' => [
                'n_original' => fake()->numberBetween(30, 365),
                'n_after_calendar' => fake()->numberBetween(30, 365),
            ],
        ];
    }
}
