<?php

namespace App\Http\Controllers;

use App\Enums\ActivityAction;
use App\Enums\ForecastStatus;
use App\Enums\PlanStatus;
use App\Enums\TargetSource;
use App\Exceptions\SimulationServiceException;
use App\Models\DemandDataset;
use App\Models\ForecastRun;
use App\Models\ProductionLine;
use App\Models\ProductionPlan;
use App\Services\SimulationServiceClient;
use App\Support\ActivityLogger;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProductionPlanController extends Controller
{
    public function index(SimulationServiceClient $client): View
    {
        $lineId = (string) config('services.sim.line_id');

        $constraints = null;
        $lineName = $lineId;
        $workerCapacity = null;
        $machineCapacity = null;

        try {
            $line = $client->line($lineId);

            if ($line !== null) {
                $lineConfig = is_array($line['config'] ?? null) ? $line['config'] : [];

                $constraints = [
                    'Tmax' => $lineConfig['Tmax'] ?? null,
                    'Rmin' => $lineConfig['Rmin'] ?? null,
                    'Rmax' => $lineConfig['Rmax'] ?? null,
                ];

                if (is_string($lineConfig['name'] ?? null) && trim($lineConfig['name']) !== '') {
                    $lineName = trim($lineConfig['name']);
                }

                $processes = is_array($lineConfig['processes'] ?? null) ? $lineConfig['processes'] : [];

                if ($processes !== []) {
                    $workers = 0;
                    $machines = 0;
                    $complete = true;

                    foreach ($processes as $process) {
                        if (! is_array($process) || ! isset($process['Lmax'], $process['Mmax'])
                            || ! is_numeric($process['Lmax']) || ! is_numeric($process['Mmax'])) {
                            $complete = false;
                            break;
                        }

                        $workers += (int) $process['Lmax'];
                        $machines += (int) $process['Mmax'];
                    }

                    if ($complete) {
                        $workerCapacity = $workers;
                        $machineCapacity = $machines;
                    }
                }
            }
        } catch (SimulationServiceException) {
            $constraints = null;
        }

        $seed = $this->safeForecastPreview($client, $lineId);

        return view('rencana_produksi', [
            'constraints' => $constraints,
            'lineName' => $lineName,
            'workerCapacity' => $workerCapacity,
            'machineCapacity' => $machineCapacity,
            'initialPreview' => $seed['preview'] ?? null,
            'defaults' => [
                'S' => config('planoptima.plan.S'),
                'I' => config('planoptima.plan.I'),
                'batch' => config('planoptima.plan.batch'),
                'alpha' => config('planoptima.plan.alpha'),
                'forecast_horizon' => $seed['horizon'] ?? 7,
            ],
        ]);
    }

    /**
     * Seed preview from the latest saved forecast (never trains).
     * Saved horizon wins so the card matches Demand Forecasting; old input wins over config.
     *
     * @return array{horizon: int, preview: array<string, mixed>}|null
     */
    private function safeForecastPreview(SimulationServiceClient $client, string $lineId): ?array
    {
        try {
            $metrics = $client->forecastMetrics($lineId);
            $savedHorizon = is_array($metrics) && is_array($metrics['forecasts'] ?? null)
                ? ($metrics['forecasts']['horizon'] ?? null)
                : null;
            $horizon = is_numeric($savedHorizon) && (int) $savedHorizon >= 1
                ? (int) $savedHorizon
                : 7;

            $oldHorizon = old('forecast_horizon');

            if (is_numeric($oldHorizon) && (int) $oldHorizon >= 1) {
                $horizon = (int) $oldHorizon;
            }

            $result = $client->toTarget(
                $lineId,
                S: $this->oldFloat('S', (float) config('planoptima.plan.S')),
                I: $this->oldFloat('I', (float) config('planoptima.plan.I')),
                batch: $this->oldIntOrNull('batch', (int) config('planoptima.plan.batch')),
                alpha: $this->oldFloat('alpha', (float) config('planoptima.plan.alpha')),
                horizon: $horizon,
            );

            if ($result === null) {
                return null;
            }

            return [
                'horizon' => $horizon,
                'preview' => [
                    'Dhat' => $result['Dhat'] ?? null,
                    'e_alpha' => $result['e_alpha'] ?? null,
                    'Q_star_deterministic' => $result['Q_star_deterministic'] ?? null,
                    'Q_star_batch' => $result['Q_star_batch'] ?? null,
                ],
            ];
        } catch (SimulationServiceException) {
            return null;
        }
    }

    private function oldFloat(string $field, float $default): float
    {
        $value = old($field);

        if (is_string($value) && str_contains($value, ',')) {
            $value = str_replace(',', '.', $value);
        }

        return is_numeric($value) ? (float) $value : $default;
    }

    private function oldIntOrNull(string $field, ?int $default): ?int
    {
        $value = old($field);

        if ($value === null || $value === '') {
            return $default;
        }

        return is_numeric($value) ? (int) $value : $default;
    }

    public function preview(Request $request, SimulationServiceClient $client): JsonResponse
    {
        $this->normalizeDecimalFields($request);

        $validated = $request->validate($this->forecastRules());

        $lineId = (string) config('services.sim.line_id');

        try {
            $result = $client->toTarget(
                $lineId,
                S: (float) ($validated['S'] ?? config('planoptima.plan.S')),
                I: (float) ($validated['I'] ?? config('planoptima.plan.I')),
                batch: isset($validated['batch']) ? (int) $validated['batch'] : null,
                alpha: (float) ($validated['alpha'] ?? config('planoptima.plan.alpha')),
                horizon: (int) ($validated['forecast_horizon'] ?? 7),
            );
        } catch (SimulationServiceException) {
            return response()->json(['message' => 'Latih forecast dulu di Demand Forecasting.'], 400);
        }

        if ($result === null) {
            return response()->json(['message' => 'Latih forecast dulu di Demand Forecasting.'], 400);
        }

        return response()->json([
            'Dhat' => $result['Dhat'] ?? null,
            'e_alpha' => $result['e_alpha'] ?? null,
            'Q_star_deterministic' => $result['Q_star_deterministic'] ?? null,
            'Q_star_batch' => $result['Q_star_batch'] ?? null,
        ]);
    }

    public function store(Request $request, SimulationServiceClient $client): RedirectResponse
    {
        $request->merge([
            'name' => is_string($request->input('name')) ? trim($request->input('name')) : $request->input('name'),
            'manual_reason' => is_string($request->input('manual_reason')) ? trim($request->input('manual_reason')) : $request->input('manual_reason'),
        ]);

        $this->normalizeDecimalFields($request);

        $validated = $request->validate($this->planRules());

        $isForecast = ($validated['target_source'] ?? null) === TargetSource::Forecast->value;

        $S = (float) ($validated['S'] ?? config('planoptima.plan.S'));
        $I = (float) ($validated['I'] ?? config('planoptima.plan.I'));
        $batch = isset($validated['batch']) ? (int) $validated['batch'] : null;
        $alpha = (float) ($validated['alpha'] ?? config('planoptima.plan.alpha'));
        $horizon = (int) ($validated['forecast_horizon'] ?? 7);

        $payload = [
            'target_yield' => $isForecast ? null : (int) $validated['target_yield'],
            'target_source' => $validated['target_source'],
            'S' => $S,
            'I' => $I,
            'batch' => $batch,
            'alpha' => $alpha,
            'manual_reason' => $isForecast ? null : ($validated['manual_reason'] ?? null),
            'forecast_horizon' => $horizon,
        ];

        $lineId = (string) config('services.sim.line_id');

        try {
            $result = $client->runPlan($lineId, $payload);
        } catch (SimulationServiceException $exception) {
            ActivityLogger::log(ActivityAction::CreatePlan, metadata: [
                'status' => 'failed',
                'error' => $exception->getMessage(),
            ]);

            return redirect()->back()
                ->withErrors(['plan' => $exception->getMessage()])
                ->withInput();
        }

        if ($result === null) {
            ActivityLogger::log(ActivityAction::CreatePlan, metadata: [
                'status' => 'failed',
                'error' => 'Line produksi tidak ditemukan di layanan simulasi.',
            ]);

            return redirect()->back()
                ->withErrors(['plan' => 'Line produksi tidak ditemukan di layanan simulasi.'])
                ->withInput();
        }

        $productionLine = ProductionLine::firstOrCreate(
            ['line_id' => $lineId],
            ['name' => 'Roti Makmur - '.$lineId, 'is_active' => true],
        );

        $forecastRun = null;

        if ($isForecast) {
            $forecastRun = ForecastRun::query()
                ->where('production_line_id', $productionLine->id)
                ->where('status', ForecastStatus::Completed)
                ->latest('id')
                ->first();
        }

        $demandDatasetId = $forecastRun?->demand_dataset_id
            ?? DemandDataset::query()
                ->where('production_line_id', $productionLine->id)
                ->latest('id')
                ->value('id');

        $plan = ProductionPlan::create([
            'production_line_id' => $productionLine->id,
            'forecast_run_id' => $forecastRun?->id,
            'demand_dataset_id' => $demandDatasetId,
            'target_source' => $validated['target_source'],
            'name' => $validated['name'],
            'target_yield' => (int) $result['target_yield'],
            'result_yield' => isset($result['result_yield']) ? (int) $result['result_yield'] : null,
            'gap' => isset($result['gap']) ? (int) $result['gap'] : null,
            'toper' => $result['toper'] ?? null,
            'cost' => $result['cost'] ?? null,
            'xl' => is_array($result['xl'] ?? null) ? $result['xl'] : null,
            'xm' => is_array($result['xm'] ?? null) ? $result['xm'] : null,
            'Lact' => isset($result['Lact']) ? (int) $result['Lact'] : null,
            'Mact' => isset($result['Mact']) ? (int) $result['Mact'] : null,
            'S' => $S,
            'I' => $I,
            'batch' => $batch ?? (int) config('planoptima.plan.batch'),
            'alpha' => $alpha,
            'manual_reason' => $payload['manual_reason'],
            'status' => $this->planStatus($result, $this->safeMaxHours($client, $lineId)),
            'created_by' => null,
        ]);

        ActivityLogger::log(ActivityAction::CreatePlan, $plan);

        return redirect()->route('hasil-optimasi.index')
            ->with('latest_plan', [
                'target_yield' => $plan->target_yield,
                'result_yield' => $plan->result_yield,
                'gap' => $plan->gap,
                'toper' => isset($result['toper']) ? (float) $result['toper'] : null,
                'cost' => isset($result['cost']) ? (float) $result['cost'] : null,
                'xl' => $plan->xl,
                'xm' => $plan->xm,
                'Lact' => $plan->Lact,
                'Mact' => $plan->Mact,
            ]);
    }

    public function result(SimulationServiceClient $client, ?ProductionPlan $productionPlan = null): View
    {
        return view('hasil_optimasi', $this->resolvePlanPayload($client, $productionPlan));
    }

    public function spk(SimulationServiceClient $client, ?ProductionPlan $productionPlan = null): Response|RedirectResponse
    {
        $payload = $this->resolvePlanPayload($client, $productionPlan, withConstraints: false);

        if ($payload['state'] !== 'ready') {
            return redirect()->route('hasil-optimasi.index')
                ->withErrors(['spk' => 'Belum ada rencana optimasi untuk dicetak. Buat rencana produksi terlebih dahulu.']);
        }

        $lineId = (string) config('services.sim.line_id');
        $filename = "spk-{$lineId}-".Carbon::now()->format('Ymd-His').'.pdf';

        return Pdf::loadView('spk', $payload)
            ->setPaper('a4', 'portrait')
            ->download($filename);
    }

    /**
     * Resolve the latest plan for the hasil-optimasi page (and, later, the SPK).
     *
     * Order: pinned row → latest DB row scoped to the configured line → API
     * latestPlan → empty/unavailable. Never reads the session, never writes
     * the DB. With constraints off, `line()` is never called (checks/stations
     * are omitted) so a DB-seeded SPK makes zero HTTP calls.
     *
     * @return array{state: string, source: string|null, plan: array<string, mixed>|null, stations: array<int, array<string, mixed>>, checks: array<int, array<string, mixed>>, feasible: bool|null, staffingChartPayload: array{labels: array<int, string>, xl: array<int, int|null>, xm: array<int, int|null>}}
     */
    private function resolvePlanPayload(SimulationServiceClient $client, ?ProductionPlan $pinned = null, bool $withConstraints = true): array
    {
        $lineId = (string) config('services.sim.line_id');

        if ($pinned !== null) {
            $plan = $this->normalizePlanArray($this->planFromModel($pinned));
            $source = 'database';
            $apiFailed = false;
        } elseif (($row = $this->latestDbPlan($lineId)) !== null) {
            $plan = $this->normalizePlanArray($this->planFromModel($row));
            $source = 'database';
            $apiFailed = false;
        } else {
            $plan = null;
            $source = null;
            $apiFailed = false;

            try {
                $latest = $client->latestPlan($lineId);
            } catch (SimulationServiceException) {
                $latest = null;
                $apiFailed = true;
            }

            if ($latest !== null) {
                $plan = $this->normalizePlanArray($latest);
                $source = 'api';
            }
        }

        if ($plan === null) {
            return [
                'state' => $apiFailed ? 'unavailable' : 'empty',
                'source' => null,
                'plan' => null,
                'stations' => [],
                'checks' => [],
                'feasible' => null,
                'staffingChartPayload' => ['labels' => [], 'xl' => [], 'xm' => []],
            ];
        }

        $constraints = $withConstraints ? $this->safeLineConfig($client, $lineId) : null;

        return [
            'state' => 'ready',
            'source' => $source,
            'plan' => $plan,
            'stations' => $withConstraints ? $this->buildStations($plan, $constraints !== null ? ($constraints['processes'] ?? null) : null) : [],
            'checks' => $withConstraints ? $this->buildChecks($plan, $constraints) : [],
            'feasible' => $this->planFeasible($plan, $source, $constraints),
            'staffingChartPayload' => $this->staffingChartPayload($plan),
        ];
    }

    private function latestDbPlan(string $lineId): ?ProductionPlan
    {
        $productionLine = ProductionLine::query()->where('line_id', $lineId)->first();

        if ($productionLine === null) {
            return null;
        }

        return ProductionPlan::query()
            ->whereHas('productionLine', fn ($query) => $query->where('line_id', $lineId))
            ->latest('id')
            ->first();
    }

    /**
     * @return array<string, mixed>|null
     */
    private function safeLineConfig(SimulationServiceClient $client, string $lineId): ?array
    {
        try {
            $line = $client->line($lineId);
        } catch (SimulationServiceException) {
            return null;
        }

        if ($line === null) {
            return null;
        }

        return is_array($line['config'] ?? null) ? $line['config'] : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function planFromModel(ProductionPlan $plan): array
    {
        return [
            'target_yield' => $plan->target_yield,
            'result_yield' => $plan->result_yield,
            'gap' => $plan->gap,
            'toper' => $plan->toper !== null ? (float) $plan->toper : null,
            'cost' => $plan->cost !== null ? (float) $plan->cost : null,
            'xl' => $plan->xl,
            'xm' => $plan->xm,
            'Lact' => $plan->Lact,
            'Mact' => $plan->Mact,
            'name' => $plan->name,
            'status' => $plan->status,
            'created_at' => $plan->created_at?->toIso8601String(),
            'ann_predicted_yield' => null,
            'ann_predicted_toper' => null,
            'fitness_history' => [],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function normalizePlanArray(array $payload): array
    {
        $payload['target_yield'] = isset($payload['target_yield']) ? (int) $payload['target_yield'] : null;
        $payload['result_yield'] = isset($payload['result_yield']) ? (int) $payload['result_yield'] : null;
        $payload['gap'] = isset($payload['gap']) ? (int) $payload['gap'] : null;
        $payload['toper'] = isset($payload['toper']) ? (float) $payload['toper'] : null;
        $payload['cost'] = isset($payload['cost']) ? (float) $payload['cost'] : null;
        $payload['xl'] = $this->normalizeCounts($payload['xl'] ?? null);
        $payload['xm'] = $this->normalizeCounts($payload['xm'] ?? null);
        $payload['Lact'] = isset($payload['Lact']) ? (int) $payload['Lact'] : null;
        $payload['Mact'] = isset($payload['Mact']) ? (int) $payload['Mact'] : null;
        $payload['name'] = isset($payload['name']) && is_string($payload['name']) ? $payload['name'] : null;
        $payload['status'] = $payload['status'] ?? null;
        $payload['created_at'] = $payload['created_at'] ?? null;
        $payload['ann_predicted_yield'] = isset($payload['ann_predicted_yield']) ? (float) $payload['ann_predicted_yield'] : null;
        $payload['ann_predicted_toper'] = isset($payload['ann_predicted_toper']) ? (float) $payload['ann_predicted_toper'] : null;
        $payload['fitness_history'] = isset($payload['fitness_history']) && is_array($payload['fitness_history']) ? $payload['fitness_history'] : [];

        return $payload;
    }

    /**
     * @return array<int, int>
     */
    private function normalizeCounts(mixed $values): array
    {
        if (! is_array($values)) {
            return [];
        }

        return array_map(fn (mixed $value): int => is_numeric($value) ? (int) $value : 0, array_values($values));
    }

    /**
     * @param  array<string, mixed>  $plan
     * @param  array<int, mixed>|null  $processes
     * @return array<int, array<string, mixed>>
     */
    private function buildStations(array $plan, ?array $processes): array
    {
        $xl = $plan['xl'] ?? [];
        $xm = $plan['xm'] ?? [];
        $count = max(count($xl), count($xm));
        $stations = [];

        for ($index = 0; $index < $count; $index++) {
            $process = is_array($processes) && isset($processes[$index]) && is_array($processes[$index]) ? $processes[$index] : null;
            $xlValue = $xl[$index] ?? null;
            $xmValue = $xm[$index] ?? null;
            $boundsAvailable = $process !== null && $xlValue !== null && $xmValue !== null;

            $station = [
                'label' => 'P'.($index + 1),
                'xl' => $xlValue,
                'xm' => $xmValue,
                'boundsAvailable' => $boundsAvailable,
            ];

            if ($boundsAvailable && $process !== null) {
                $lmin = isset($process['Lmin']) && is_numeric($process['Lmin']) ? (int) $process['Lmin'] : null;
                $lmax = isset($process['Lmax']) && is_numeric($process['Lmax']) ? (int) $process['Lmax'] : null;
                $mmin = isset($process['Mmin']) && is_numeric($process['Mmin']) ? (int) $process['Mmin'] : null;
                $mmax = isset($process['Mmax']) && is_numeric($process['Mmax']) ? (int) $process['Mmax'] : null;

                $station['Lmin'] = $lmin;
                $station['Lmax'] = $lmax;
                $station['Mmin'] = $mmin;
                $station['Mmax'] = $mmax;
                $station['xlViolation'] = $this->boundViolation($xlValue, $lmin, $lmax);
                $station['xmViolation'] = $this->boundViolation($xmValue, $mmin, $mmax);
            } else {
                $station['Lmin'] = null;
                $station['Lmax'] = null;
                $station['Mmin'] = null;
                $station['Mmax'] = null;
                $station['xlViolation'] = null;
                $station['xmViolation'] = null;
            }

            $stations[] = $station;
        }

        return $stations;
    }

    private function boundViolation(int $value, ?int $min, ?int $max): ?string
    {
        if ($min !== null && $value < $min) {
            return 'di bawah batas';
        }

        if ($max !== null && $value > $max) {
            return 'melebihi batas';
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $plan
     * @param  array<string, mixed>|null  $config
     * @return array<int, array<string, mixed>>
     */
    private function buildChecks(array $plan, ?array $config): array
    {
        $checks = [];
        $target = isset($plan['target_yield']) ? (float) $plan['target_yield'] : null;
        $gap = isset($plan['gap']) ? (float) $plan['gap'] : null;

        if ($target !== null && $target > 0 && $gap !== null) {
            $percent = (abs($gap) / $target) * 100;
            $tolerance = (float) config('planoptima.plan.feasibility_gap_percent');
            $checks[] = [
                'label' => 'Selisih hasil terhadap target',
                'passed' => $percent <= $tolerance,
                'detail' => number_format($percent, 1, ',', '.').'% (batas '.$tolerance.'%)',
                'available' => true,
            ];
        }

        if (isset($plan['toper'])) {
            $tmax = $config !== null && is_numeric($config['Tmax'] ?? null) ? (float) $config['Tmax'] : null;

            $checks[] = $tmax !== null
                ? [
                    'label' => 'Durasi operasi',
                    'passed' => (float) $plan['toper'] <= $tmax,
                    'detail' => number_format((float) $plan['toper'], 1, ',', '.').' jam ≤ '.$tmax.' jam',
                    'available' => true,
                ]
                : [
                    'label' => 'Durasi operasi',
                    'passed' => null,
                    'detail' => 'Tidak tersedia - batas jam tidak diketahui.',
                    'available' => false,
                ];
        }

        $stations = $this->buildStations($plan, $config !== null && is_array($config['processes'] ?? null) ? $config['processes'] : null);

        foreach ($stations as $station) {
            if (! $station['boundsAvailable']) {
                continue;
            }

            $checks[] = [
                'label' => $station['label'].' pekerja',
                'passed' => ($station['xlViolation'] ?? null) === null,
                'detail' => $station['xlViolation'] ?? 'Sesuai batas',
                'available' => true,
            ];
            $checks[] = [
                'label' => $station['label'].' mesin',
                'passed' => ($station['xmViolation'] ?? null) === null,
                'detail' => $station['xmViolation'] ?? 'Sesuai batas',
                'available' => true,
            ];
        }

        return $checks;
    }

    /**
     * @param  array<string, mixed>  $plan
     * @param  array<string, mixed>|null  $config
     */
    private function planFeasible(array $plan, ?string $source, ?array $config): ?bool
    {
        if ($source === 'database') {
            $status = $plan['status'] ?? null;
            $value = $status instanceof PlanStatus ? $status->value : (is_string($status) ? $status : null);

            return match ($value) {
                PlanStatus::Layak->value => true,
                PlanStatus::TidakLayak->value => false,
                default => null,
            };
        }

        $target = isset($plan['target_yield']) ? (float) $plan['target_yield'] : null;
        $gap = isset($plan['gap']) ? (float) $plan['gap'] : null;

        if ($target === null || $target <= 0 || $gap === null) {
            return null;
        }

        $gapOk = (abs($gap) / $target) * 100 <= (float) config('planoptima.plan.feasibility_gap_percent');
        $tmax = $config !== null && is_numeric($config['Tmax'] ?? null) ? (float) $config['Tmax'] : null;
        $timeOk = $tmax === null || ! isset($plan['toper']) || (float) $plan['toper'] <= $tmax;

        return $gapOk && $timeOk;
    }

    /**
     * @param  array<string, mixed>  $plan
     * @return array{labels: array<int, string>, xl: array<int, int|null>, xm: array<int, int|null>}
     */
    private function staffingChartPayload(array $plan): array
    {
        $xl = $plan['xl'] ?? [];
        $xm = $plan['xm'] ?? [];
        $count = max(count($xl), count($xm));
        $labels = [];
        $paddedXl = [];
        $paddedXm = [];

        for ($index = 0; $index < $count; $index++) {
            $labels[] = 'P'.($index + 1);
            $paddedXl[] = $xl[$index] ?? null;
            $paddedXm[] = $xm[$index] ?? null;
        }

        return ['labels' => $labels, 'xl' => $paddedXl, 'xm' => $paddedXm];
    }

    // Indonesian decimal display ("0,9" in the Blade) must reach validation
    // in dot form: Laravel `numeric` rejects the comma separator.
    private function normalizeDecimalFields(Request $request): void
    {
        $normalized = [];

        foreach (['S', 'I', 'alpha'] as $field) {
            $value = $request->input($field);

            if (is_string($value) && str_contains($value, ',')) {
                $normalized[$field] = str_replace(',', '.', $value);
            }
        }

        if ($normalized !== []) {
            $request->merge($normalized);
        }
    }

    /**
     * @return array<string, array<int, string>>
     */
    private function forecastRules(): array
    {
        return [
            'S' => ['nullable', 'numeric', 'min:0'],
            'I' => ['nullable', 'numeric', 'min:0'],
            'batch' => ['nullable', 'integer', 'min:1'],
            'alpha' => ['nullable', 'numeric', 'gt:0', 'lt:1'],
            'forecast_horizon' => ['nullable', 'integer', 'min:1', 'max:365'],
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function planRules(): array
    {
        return [
            'name' => ['required', 'string'],
            'target_source' => ['required', 'string', Rule::in(['manual', 'forecast'])],
            'target_yield' => ['required_if:target_source,manual', 'nullable', 'integer', 'gt:0'],
            'manual_reason' => ['required_if:target_source,manual', 'nullable', 'string', 'min:3'],
            ...$this->forecastRules(),
        ];
    }

    /**
     * @param  array<string, mixed>  $result
     */
    private function planStatus(array $result, float $maxHours): PlanStatus
    {
        if (! isset($result['gap'], $result['target_yield'])) {
            return PlanStatus::Pending;
        }

        $target = (float) $result['target_yield'];
        $gap = abs((float) $result['gap']);
        $gapOk = $target > 0
            && ($gap / $target) * 100 <= (float) config('planoptima.plan.feasibility_gap_percent');
        $timeOk = ! isset($result['toper']) || (float) $result['toper'] <= $maxHours;

        return $gapOk && $timeOk ? PlanStatus::Layak : PlanStatus::TidakLayak;
    }

    private function safeMaxHours(SimulationServiceClient $client, string $lineId): float
    {
        try {
            $line = $client->line($lineId);
        } catch (SimulationServiceException) {
            return 8.0;
        }

        $tmax = $line['config']['Tmax'] ?? null;

        return is_numeric($tmax) ? (float) $tmax : 8.0;
    }
}
