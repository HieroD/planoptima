<?php

namespace Database\Seeders;

use App\Models\ActivityLog;
use App\Models\DemandDataset;
use App\Models\FactoryConfiguration;
use App\Models\ForecastRun;
use App\Models\ProductionLine;
use App\Models\ProductionPlan;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

class DummyDataSeeder extends Seeder
{
    /**
     * Seed dummy data for riwayat perencanaan + activity logs + demand/forecast history.
     * Based on dokumen.md 2.10.2 illustration (Dhat 652, e_alpha 90, batch20 -> Q*700)
     * and Gambar 4.9 scenario names + Figma KPI references.
     *
     * Idempotent: checks existing counts / uses firstOrCreate where possible.
     */
    public function run(): void
    {
        $line = ProductionLine::where('line_id', 'butter-bun')->first();
        if ($line === null) {
            $this->command?->warn('No butter-bun line found, run DatabaseSeeder first.');

            return;
        }

        $admin = User::where('email', 'admin@planoptima.test')->first();
        $manager = User::where('email', 'manager@planoptima.test')->first()
            ?? User::where('role', 'production_manager')->first()
            ?? $admin;

        $config = FactoryConfiguration::where('production_line_id', $line->id)
            ->where('is_active', true)
            ->first()
            ?? FactoryConfiguration::where('production_line_id', $line->id)->first();

        // --- Demand Dataset (1 realistic entry matching curl-generated CSV range) ---
        $dataset = DemandDataset::firstOrCreate(
            [
                'production_line_id' => $line->id,
                'original_filename' => 'demand-roti-makmur-90d.csv',
            ],
            [
                'row_count' => 90,
                'date_start' => Carbon::now()->subDays(90)->format('Y-m-d'),
                'date_end' => Carbon::now()->subDay()->format('Y-m-d'),
                'n_missing' => 2,
                'n_zero' => 3,
                'pi_day' => [
                    '0' => 0.16, // Monday higher
                    '1' => 0.15,
                    '2' => 0.14,
                    '3' => 0.14,
                    '4' => 0.15,
                    '5' => 0.11, // Saturday lower
                    '6' => 0.15,
                ],
                'metadata' => [
                    'n_original' => 90,
                    'n_after_calendar' => 90,
                    'n_imputed' => 2,
                    'date_range_start' => Carbon::now()->subDays(90)->format('Y-m-d'),
                    'date_range_end' => Carbon::now()->subDay()->format('Y-m-d'),
                    'train_split' => ['train' => 54, 'val' => 18, 'test' => 18],
                    'warnings' => [],
                    'source' => 'dummy seeder - dokumen.md based',
                ],
                'uploaded_by' => $manager?->id,
            ]
        );

        // --- Forecast Runs (3 runs: 2 completed + 1 failed for Monitoring Gambar 4.16) ---
        $run1 = ForecastRun::firstOrCreate(
            [
                'demand_dataset_id' => $dataset->id,
                'production_line_id' => $line->id,
                'horizon' => 7,
                'e_alpha' => 15.20,
            ],
            [
                'arima_order' => ['p' => 1, 'd' => 1, 'q' => 1, 'AIC' => 123.5, 'BIC' => 130.2],
                'ensemble_weights' => [
                    'wA' => 0.60,
                    'wL' => 0.40,
                    'method' => 'inverse_error',
                    'varA' => 64,
                    'varL' => 144,
                    'cov' => 10,
                    'E_A' => 8,
                    'E_L' => 12,
                    'mae_equal' => 9.5,
                    'mae_inverse' => 7.0,
                    'mae_minvar' => 7.8,
                ],
                'metrics' => [
                    'arima' => ['mae' => 8.0, 'rmse' => 10.0, 'mape_conditional' => 9.27, 'mape_coverage' => 80, 'wape' => 10.87, 'mase' => 0.9],
                    'lstm' => ['mae' => 12.0, 'rmse' => 15.0, 'mape_conditional' => 12.5, 'mape_coverage' => 75, 'wape' => 14.2, 'mase' => 1.1],
                    'ensemble' => ['mae' => 7.0, 'rmse' => 9.0, 'mape_conditional' => 8.1, 'mape_coverage' => 85, 'wape' => 9.5, 'mase' => 0.8],
                ],
                'status' => 'completed',
                'created_by' => $manager?->id,
            ]
        );

        // Run 2: illustration from dokumen.md 2.10.2 Dhat 652 e_alpha 90 -> Q*700
        $run2 = ForecastRun::firstOrCreate(
            [
                'demand_dataset_id' => $dataset->id,
                'production_line_id' => $line->id,
                'horizon' => 14,
                'e_alpha' => 90.00,
            ],
            [
                'arima_order' => ['p' => 2, 'd' => 1, 'q' => 1, 'AIC' => 110.3, 'BIC' => 118.7],
                'ensemble_weights' => [
                    'wA' => 0.55,
                    'wL' => 0.45,
                    'method' => 'min_variance',
                    'varA' => 70,
                    'varL' => 130,
                    'cov' => 15,
                    'E_A' => 9,
                    'E_L' => 11,
                ],
                'metrics' => [
                    'arima' => ['mae' => 9.0, 'rmse' => 11.5, 'mape_conditional' => 10.1, 'mape_coverage' => 82, 'wape' => 11.2, 'mase' => 0.95],
                    'lstm' => ['mae' => 11.0, 'rmse' => 14.0, 'mape_conditional' => 11.8, 'mape_coverage' => 78, 'wape' => 13.5, 'mase' => 1.05],
                    'ensemble' => ['mae' => 8.2, 'rmse' => 10.2, 'mape_conditional' => 9.0, 'mape_coverage' => 84, 'wape' => 10.0, 'mase' => 0.88],
                ],
                'status' => 'completed',
                'created_by' => $manager?->id,
            ]
        );

        $runFailed = ForecastRun::firstOrCreate(
            [
                'demand_dataset_id' => $dataset->id,
                'production_line_id' => $line->id,
                'horizon' => 7,
                'status' => 'failed',
            ],
            [
                'arima_order' => null,
                'ensemble_weights' => null,
                'metrics' => null,
                'e_alpha' => null,
                'error_message' => 'ARIMA grid search failed: all models non-stationary, fallback crashed',
                'created_by' => $manager?->id,
            ]
        );

        // --- Production Plans: 10 riwayat entries for Gambar 4.9 ---
        // Clear previous dummy plans with scenario names if re-seeding (idempotent pattern: delete dummy set)
        $existingDummyNames = [
            'Skenario Mingguan M1',
            'Skenario Mingguan M2',
            'Skenario Mingguan M3',
            'Skenario Mingguan M4',
            'Skenario Borongan Lebaran',
            'Skenario Kontrak Catering',
            'Skenario Rutin Senin',
            'Skenario Target Paper 2421',
            'Skenario Promo Akhir Tahun',
            'Skenario Tidak Layak - Over Target',
        ];

        // Only seed if no dummy plans exist (keep idempotent - don't duplicate on multiple runs)
        $hasDummy = ProductionPlan::whereIn('name', $existingDummyNames)->exists();
        if (! $hasDummy) {
            $baseDate = Carbon::now()->subDays(30);

            $plansData = [
                [
                    'name' => 'Skenario Mingguan M1',
                    'target_source' => 'forecast',
                    'target_yield' => 700,
                    'result_yield' => 695,
                    'gap' => -5,
                    'toper' => 7.4,
                    'cost' => 18450,
                    'xl' => [2, 1, 1, 3, 4, 1],
                    'xm' => [2, 1, 0, 0, 0, 1],
                    'Lact' => 12,
                    'Mact' => 4,
                    'status' => 'layak',
                    'created_at' => $baseDate->copy()->addDays(1),
                    'forecast_run_id' => $run1->id,
                ],
                [
                    'name' => 'Skenario Mingguan M2',
                    'target_source' => 'forecast',
                    'target_yield' => 820,
                    'result_yield' => 825,
                    'gap' => 5,
                    'toper' => 7.8,
                    'cost' => 19200,
                    'xl' => [2, 1, 2, 3, 4, 1],
                    'xm' => [2, 1, 0, 0, 0, 1],
                    'Lact' => 13,
                    'Mact' => 4,
                    'status' => 'layak',
                    'created_at' => $baseDate->copy()->addDays(5),
                    'forecast_run_id' => $run1->id,
                ],
                [
                    'name' => 'Skenario Mingguan M3',
                    'target_source' => 'forecast',
                    'target_yield' => 750,
                    'result_yield' => 748,
                    'gap' => -2,
                    'toper' => 7.2,
                    'cost' => 18700,
                    'xl' => [2, 1, 1, 3, 4, 1],
                    'xm' => [2, 1, 0, 0, 0, 1],
                    'Lact' => 12,
                    'Mact' => 4,
                    'status' => 'layak',
                    'created_at' => $baseDate->copy()->addDays(9),
                    'forecast_run_id' => $run2->id,
                ],
                [
                    'name' => 'Skenario Mingguan M4',
                    'target_source' => 'forecast',
                    'target_yield' => 680,
                    'result_yield' => 685,
                    'gap' => 5,
                    'toper' => 6.9,
                    'cost' => 18100,
                    'xl' => [1, 1, 1, 3, 4, 1],
                    'xm' => [1, 1, 0, 0, 0, 1],
                    'Lact' => 11,
                    'Mact' => 2,
                    'status' => 'layak',
                    'created_at' => $baseDate->copy()->addDays(13),
                    'forecast_run_id' => $run2->id,
                ],
                [
                    'name' => 'Skenario Borongan Lebaran',
                    'target_source' => 'manual',
                    'target_yield' => 1500,
                    'result_yield' => 1495,
                    'gap' => -5,
                    'toper' => 11.2,
                    'cost' => 28500,
                    'xl' => [3, 2, 2, 8, 6, 3],
                    'xm' => [3, 2, 0, 0, 0, 3],
                    'Lact' => 24,
                    'Mact' => 8,
                    'status' => 'layak',
                    'manual_reason' => 'Pesanan borongan Lebaran - manual override 3.6.2',
                    'created_at' => $baseDate->copy()->addDays(15),
                    'forecast_run_id' => null,
                ],
                [
                    'name' => 'Skenario Kontrak Catering',
                    'target_source' => 'manual',
                    'target_yield' => 800,
                    'result_yield' => 810,
                    'gap' => 10,
                    'toper' => 7.5,
                    'cost' => 18900,
                    'xl' => [2, 1, 1, 4, 4, 1],
                    'xm' => [2, 1, 0, 0, 0, 1],
                    'Lact' => 13,
                    'Mact' => 4,
                    'status' => 'layak',
                    'manual_reason' => 'Kontrak catering 500 box + buffer 300 (dokumen 3.6.2)',
                    'created_at' => $baseDate->copy()->addDays(18),
                    'forecast_run_id' => null,
                ],
                [
                    'name' => 'Skenario Rutin Senin',
                    'target_source' => 'forecast',
                    'target_yield' => 720,
                    'result_yield' => 722,
                    'gap' => 2,
                    'toper' => 7.3,
                    'cost' => 18600,
                    'xl' => [2, 1, 1, 3, 4, 1],
                    'xm' => [2, 1, 0, 0, 0, 1],
                    'Lact' => 12,
                    'Mact' => 4,
                    'status' => 'layak',
                    'created_at' => $baseDate->copy()->addDays(21),
                    'forecast_run_id' => $run1->id,
                ],
                [
                    'name' => 'Skenario Target Paper 2421',
                    'target_source' => 'manual',
                    'target_yield' => 2421,
                    'result_yield' => 2425,
                    'gap' => 4,
                    'toper' => 11.8,
                    'cost' => 32000,
                    'xl' => [3, 3, 3, 10, 8, 4],
                    'xm' => [3, 2, 0, 0, 0, 4],
                    'Lact' => 31,
                    'Mact' => 9,
                    'status' => 'layak',
                    'manual_reason' => 'Target rata-rata paper Teerasoponpong 2421',
                    'created_at' => $baseDate->copy()->addDays(24),
                    'forecast_run_id' => null,
                ],
                [
                    'name' => 'Skenario Promo Akhir Tahun',
                    'target_source' => 'manual',
                    'target_yield' => 2054,
                    'result_yield' => 2060,
                    'gap' => 6,
                    'toper' => 10.5,
                    'cost' => 29500,
                    'xl' => [3, 2, 2, 8, 6, 3],
                    'xm' => [3, 2, 0, 0, 0, 3],
                    'Lact' => 24,
                    'Mact' => 8,
                    'status' => 'layak',
                    'manual_reason' => 'Ytarget min Table 3.6 promo',
                    'created_at' => $baseDate->copy()->addDays(27),
                    'forecast_run_id' => null,
                ],
                [
                    'name' => 'Skenario Tidak Layak - Over Target',
                    'target_source' => 'manual',
                    'target_yield' => 3500,
                    'result_yield' => 3200,
                    'gap' => -300,
                    'toper' => 13.5,
                    'cost' => 38000,
                    'xl' => [3, 3, 3, 12, 10, 5],
                    'xm' => [3, 2, 0, 0, 0, 5],
                    'Lact' => 36,
                    'Mact' => 10,
                    'status' => 'tidak_layak',
                    'manual_reason' => 'Over target melebihi kapasitas - test TIDAK LAYAK badge Figma',
                    'created_at' => $baseDate->copy()->addDays(29),
                    'forecast_run_id' => null,
                ],
            ];

            foreach ($plansData as $data) {
                $createdAt = $data['created_at'];
                unset($data['created_at']);
                $plan = ProductionPlan::create(array_merge($data, [
                    'production_line_id' => $line->id,
                    'demand_dataset_id' => $dataset->id,
                    'S' => 0,
                    'I' => 50,
                    'batch' => 20,
                    'alpha' => 0.9,
                    'created_by' => $manager?->id,
                ]));
                // Override timestamps for realistic spread
                $plan->created_at = $createdAt;
                $plan->updated_at = $createdAt;
                $plan->saveQuietly();
            }
        }

        // --- Activity Logs: 20 logs for Gambar 4.17 ---
        if (ActivityLog::count() < 5) {
            $actions = [
                ['action' => 'upload_dataset', 'subject_type' => DemandDataset::class, 'count' => 3],
                ['action' => 'train_forecast', 'subject_type' => ForecastRun::class, 'count' => 5],
                ['action' => 'create_plan', 'subject_type' => ProductionPlan::class, 'count' => 8],
                ['action' => 'update_config', 'subject_type' => FactoryConfiguration::class, 'count' => 2],
                ['action' => 'activate_config', 'subject_type' => FactoryConfiguration::class, 'count' => 1],
                ['action' => 'manage_user', 'subject_type' => User::class, 'count' => 1],
            ];

            $allPlans = ProductionPlan::all();
            $allDatasets = DemandDataset::all();
            $allRuns = ForecastRun::all();
            $allConfigs = FactoryConfiguration::all();

            $logIndex = 0;
            foreach ($actions as $actionGroup) {
                for ($i = 0; $i < $actionGroup['count']; $i++) {
                    $subject = null;
                    $subjectId = null;

                    if ($actionGroup['subject_type'] === DemandDataset::class && $allDatasets->isNotEmpty()) {
                        $subject = $allDatasets->random();
                        $subjectId = $subject->id;
                    } elseif ($actionGroup['subject_type'] === ForecastRun::class && $allRuns->isNotEmpty()) {
                        $subject = $allRuns->where('status', '!=', 'failed')->random() ?? $allRuns->random();
                        $subjectId = $subject->id;
                    } elseif ($actionGroup['subject_type'] === ProductionPlan::class && $allPlans->isNotEmpty()) {
                        $subject = $allPlans->random();
                        $subjectId = $subject->id;
                    } elseif ($actionGroup['subject_type'] === FactoryConfiguration::class && $allConfigs->isNotEmpty()) {
                        $subject = $allConfigs->first();
                        $subjectId = $subject->id;
                    } elseif ($actionGroup['subject_type'] === User::class) {
                        $subject = User::first();
                        $subjectId = $subject->id;
                    }

                    ActivityLog::create([
                        'user_id' => ($i % 2 === 0 ? $manager?->id : $admin?->id) ?? $manager?->id,
                        'action' => $actionGroup['action'],
                        'subject_type' => $actionGroup['subject_type'],
                        'subject_id' => $subjectId,
                        'metadata' => match ($actionGroup['action']) {
                            'upload_dataset' => ['filename' => 'demand-roti-makmur-90d.csv', 'rows' => 90, 'n_missing' => 2],
                            'train_forecast' => ['horizon' => 7, 'duration_sec' => fake()->randomFloat(1, 25, 60), 'pmax' => 1, 'qmax' => 1],
                            'create_plan' => ['target_yield' => fake()->numberBetween(600, 2500), 'feasible' => true],
                            'update_config' => ['change_reason' => 'Penyesuaian batasan pekerja P4'],
                            'activate_config' => ['version' => 1],
                            'manage_user' => ['managed_email' => 'newstaff@roti.test'],
                            default => null,
                        },
                        'ip_address' => '192.168.1.'.fake()->numberBetween(10, 200),
                        'created_at' => Carbon::now()->subDays(random_int(0, 14))->subHours(random_int(0, 23)),
                    ]);

                    $logIndex++;
                }
            }

            // Login logs
            ActivityLog::create([
                'user_id' => $admin?->id,
                'action' => 'login',
                'subject_type' => null,
                'subject_id' => null,
                'metadata' => ['user_agent' => 'Mozilla/5.0 Dummy'],
                'ip_address' => '192.168.1.10',
                'created_at' => Carbon::now()->subDay(),
            ]);

            ActivityLog::create([
                'user_id' => $manager?->id,
                'action' => 'login',
                'subject_type' => null,
                'subject_id' => null,
                'metadata' => ['user_agent' => 'Mozilla/5.0 Dummy'],
                'ip_address' => '192.168.1.11',
                'created_at' => Carbon::now()->subHours(2),
            ]);
        }

        $this->command?->info('Dummy data seeded: '.$dataset->id.' dataset, '.ForecastRun::count().' runs, '.ProductionPlan::count().' plans, '.ActivityLog::count().' logs');
    }
}
