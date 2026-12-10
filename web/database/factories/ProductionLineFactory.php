<?php

namespace Database\Factories;

use App\Models\ProductionLine;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductionLine>
 */
class ProductionLineFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'line_id' => 'line-'.fake()->unique()->slug(2),
            'name' => 'Roti Makmur - '.fake()->words(2, true),
            'is_active' => true,
        ];
    }

    public function butterBun(): static
    {
        return $this->state(fn (array $attributes) => [
            'line_id' => 'butter-bun',
            'name' => 'Roti Makmur - Butter Bun',
            'is_active' => true,
        ]);
    }
}
