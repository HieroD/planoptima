<?php

namespace Database\Factories;

use App\Models\FactoryConfiguration;
use App\Models\FactoryProcess;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FactoryProcess>
 */
class FactoryProcessFactory extends Factory
{
    protected $model = FactoryProcess::class;

    public function definition(): array
    {
        return [
            'factory_configuration_id' => FactoryConfiguration::factory(),
            'process_code' => fake()->randomElement(['P1', 'P2', 'P3', 'P4', 'P5', 'P6']),
            'name' => fake()->randomElement(['Iris Roti', 'Oles Mentega', 'Tabur Gula', 'Tutup Plastik', 'Kemas', 'Seal']),
            'operation_type' => 'l',
            'XLmin' => 1,
            'XLmax' => 3,
            'XMmin' => 0,
            'XMmax' => 0,
            'CMdaily' => 0,
            'rho' => 2000,
            'conversion_in' => 1,
            'conversion_out' => 1,
            'conversion_ratio' => 1.0,
            'k_workers_per_machine' => null,
            'k_machines_per_worker' => null,
            'tset' => 0,
            'transfer_type' => 'unit',
            'transfer_time_unit' => 0.10,
            'transfer_time_batch' => null,
        ];
    }

    /**
     * Paper Table 3.1-3.5 + Table 3.4 batasan + Table 3.5 biaya
     */
    public function table5(string $code): static
    {
        $defaults = [
            'P1' => ['name' => 'Iris Roti', 'operation_type' => 'lom', 'XLmin' => 1, 'XLmax' => 3, 'XMmin' => 1, 'XMmax' => 3, 'CMdaily' => 80, 'rho' => 3200, 'conversion_in' => 7, 'conversion_out' => 91, 'conversion_ratio' => 13.0, 'k_workers_per_machine' => 1, 'k_machines_per_worker' => null, 'tset' => 0.01, 'transfer_type' => 'batch', 'transfer_time_unit' => null, 'transfer_time_batch' => 1],
            'P2' => ['name' => 'Oles Mentega', 'operation_type' => 'lmi', 'XLmin' => 1, 'XLmax' => 3, 'XMmin' => 1, 'XMmax' => 2, 'CMdaily' => 100, 'rho' => 2000, 'conversion_in' => 1, 'conversion_out' => 1, 'conversion_ratio' => 1.0, 'k_workers_per_machine' => null, 'k_machines_per_worker' => 1, 'tset' => 0, 'transfer_type' => 'unit', 'transfer_time_unit' => 0.10, 'transfer_time_batch' => null],
            'P3' => ['name' => 'Tabur Gula', 'operation_type' => 'l', 'XLmin' => 1, 'XLmax' => 3, 'XMmin' => 0, 'XMmax' => 0, 'CMdaily' => 0, 'rho' => 5000, 'conversion_in' => 1, 'conversion_out' => 1, 'conversion_ratio' => 1.0, 'k_workers_per_machine' => null, 'k_machines_per_worker' => null, 'tset' => 0, 'transfer_type' => 'unit', 'transfer_time_unit' => 0.10, 'transfer_time_batch' => null],
            'P4' => ['name' => 'Tutup Plastik', 'operation_type' => 'l', 'XLmin' => 3, 'XLmax' => 12, 'XMmin' => 0, 'XMmax' => 0, 'CMdaily' => 0, 'rho' => 2000, 'conversion_in' => 1, 'conversion_out' => 1, 'conversion_ratio' => 1.0, 'k_workers_per_machine' => null, 'k_machines_per_worker' => null, 'tset' => 0, 'transfer_type' => 'unit', 'transfer_time_unit' => 0.10, 'transfer_time_batch' => null],
            'P5' => ['name' => 'Kemas', 'operation_type' => 'l', 'XLmin' => 4, 'XLmax' => 10, 'XMmin' => 0, 'XMmax' => 0, 'CMdaily' => 0, 'rho' => 2800, 'conversion_in' => 1, 'conversion_out' => 1, 'conversion_ratio' => 1.0, 'k_workers_per_machine' => null, 'k_machines_per_worker' => null, 'tset' => 0, 'transfer_type' => 'unit', 'transfer_time_unit' => 0.10, 'transfer_time_batch' => null],
            'P6' => ['name' => 'Seal', 'operation_type' => 'lom', 'XLmin' => 1, 'XLmax' => 5, 'XMmin' => 1, 'XMmax' => 5, 'CMdaily' => 150, 'rho' => 1200, 'conversion_in' => 6, 'conversion_out' => 1, 'conversion_ratio' => 0.166667, 'k_workers_per_machine' => 1, 'k_machines_per_worker' => null, 'tset' => 0, 'transfer_type' => 'batch', 'transfer_time_unit' => null, 'transfer_time_batch' => 1],
        ];

        $data = $defaults[$code] ?? $defaults['P1'];
        $data['process_code'] = $code;

        return $this->state(fn (array $attributes) => $data);
    }
}
