<?php

namespace Database\Seeders;

use App\Enums\ProcessCode;
use App\Models\FactoryConfiguration;
use App\Models\FactoryProcess;
use App\Models\ProductionLine;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $admin = User::firstOrCreate(
            ['email' => 'admin@planoptima.test'],
            [
                'name' => 'Admin PlanOptima',
                'email_verified_at' => now(),
                'password' => bcrypt('password'),
                'role' => 'admin',
                'is_active' => true,
            ]
        );

        User::firstOrCreate(
            ['email' => 'manager@planoptima.test'],
            [
                'name' => 'Manajer Produksi',
                'email_verified_at' => now(),
                'password' => bcrypt('password'),
                'role' => 'production_manager',
                'is_active' => true,
                'facility_name' => 'Roti Makmur',
                'industry_type' => 'roti',
            ]
        );

        $line = ProductionLine::firstOrCreate(
            ['line_id' => 'butter-bun'],
            [
                'name' => 'Roti Makmur - Butter Bun',
                'is_active' => true,
                'created_by' => $admin->id,
            ]
        );

        $config = FactoryConfiguration::firstOrCreate(
            ['production_line_id' => $line->id, 'version' => 1],
            [
                'Rmin' => 900,
                'Rmax' => 1700,
                'Tmax' => 12,
                'CLdaily' => 300,
                'train_n_samples' => 1000,
                'train_splits' => [0.25, 0.5, 0.75],
                'is_active' => true,
                'change_reason' => 'Default dari paper Table 5',
                'created_by' => $admin->id,
            ]
        );

        foreach (ProcessCode::cases() as $code) {
            $exists = FactoryProcess::where('factory_configuration_id', $config->id)
                ->where('process_code', $code->value)
                ->exists();

            if (! $exists) {
                FactoryProcess::factory()
                    ->table5($code->value)
                    ->create([
                        'factory_configuration_id' => $config->id,
                        'process_code' => $code->value,
                    ]);
            }
        }
    }
}
