<?php

namespace Database\Factories;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ActivityLog>
 */
class ActivityLogFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'action' => fake()->randomElement(['upload_dataset', 'train_forecast', 'create_plan', 'update_config', 'activate_config', 'manage_user', 'login', 'logout']),
            'subject_type' => null,
            'subject_id' => null,
            'metadata' => null,
            'ip_address' => fake()->ipv4(),
            'created_at' => now(),
        ];
    }
}
