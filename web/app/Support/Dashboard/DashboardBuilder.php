<?php

namespace App\Support\Dashboard;

use App\Exceptions\SimulationServiceException;
use App\Services\SimulationServiceClient;
use Illuminate\Support\Carbon;

class DashboardBuilder
{
    public function __construct(private readonly SimulationServiceClient $client) {}

    /**
     * @param  array<string, mixed>|null  $latestPlan
     */
    public function build(string $lineId, ?array $latestPlan = null): DashboardSnapshot
    {
        try {
            $line = $this->client->line($lineId);

            if ($line === null) {
                return new DashboardSnapshot(state: DashboardState::LineMissing, lineId: $lineId);
            }

            $series = $this->client->demandSeries($lineId, 12);

            if (! ($series['dataset_exists'] ?? false)) {
                return new DashboardSnapshot(state: DashboardState::DatasetMissing, lineId: $lineId);
            }

            $trend = $this->trendPayload($series, 12);
            $periodLabel = $this->periodLabel($series);
            $maxHours = (float) ($line['config']['Tmax'] ?? 8);
            $plan = $latestPlan ?? $this->safeLatestPlan($lineId);
            $feasible = $this->isPlanFeasible($plan, $maxHours);
            $hasForecast = (bool) ($series['forecast_exists'] ?? false);

            $forecastTotal = null;
            $forecastDelta = null;
            $forecastHorizon = null;
            $targetBatch = null;

            if ($hasForecast) {
                $forecastHorizon = (int) ($series['forecast_horizon'] ?? 0);
                $forecastTotal = $this->sumPresent($series['forecast'] ?? []);
                $forecastDelta = $this->forecastDelta($series, $forecastHorizon);
                $target = $this->safeToTarget($lineId, $forecastHorizon);
                $targetBatch = isset($target['Q_star_batch']) ? (int) $target['Q_star_batch'] : null;
            } elseif ($plan !== null && isset($plan['target_yield'])) {
                $targetBatch = (int) $plan['target_yield'];
            }

            return new DashboardSnapshot(
                state: DashboardState::Ready,
                lineId: $lineId,
                periodLabel: $periodLabel,
                trend: $trend,
                forecastTotal: $forecastTotal,
                forecastDelta: $forecastDelta,
                forecastHorizon: $forecastHorizon,
                targetBatch: $targetBatch,
                targetFeasible: $feasible,
                cost: isset($plan['cost']) ? (float) $plan['cost'] : null,
                toper: isset($plan['toper']) ? (float) $plan['toper'] : null,
                maxHours: $maxHours,
                plan: $plan,
            );
        } catch (SimulationServiceException) {
            return new DashboardSnapshot(state: DashboardState::ServiceUnavailable, lineId: $lineId);
        }
    }

    /**
     * @param  array<string, mixed>  $series
     * @return array<string, mixed>
     */
    public function trendPayload(array $series, int $weeks): array
    {
        return [
            'weeks' => $weeks,
            'dataset_exists' => (bool) ($series['dataset_exists'] ?? false),
            'forecast_exists' => (bool) ($series['forecast_exists'] ?? false),
            'forecast_horizon' => (int) ($series['forecast_horizon'] ?? 0),
            'e_alpha' => (float) ($series['e_alpha'] ?? 0),
            'dates' => $series['dates'] ?? [],
            'actual' => $series['actual'] ?? [],
            'forecast' => $series['forecast'] ?? [],
            'lower' => $series['lower'] ?? [],
            'upper' => $series['upper'] ?? [],
        ];
    }

    /**
     * @param  array<string, mixed>  $series
     */
    private function periodLabel(array $series): ?string
    {
        $dates = $series['dates'] ?? [];
        $actual = $series['actual'] ?? [];
        $actualDates = [];

        foreach ($dates as $index => $date) {
            if (($actual[$index] ?? null) !== null) {
                $actualDates[] = $date;
            }
        }

        if ($actualDates === []) {
            return null;
        }

        $start = Carbon::parse($actualDates[0]);
        $end = Carbon::parse($actualDates[array_key_last($actualDates)]);

        if ($start->isSameMonth($end)) {
            return $start->format('d').'-'.$end->locale('id')->translatedFormat('d M Y');
        }

        return $start->locale('id')->translatedFormat('d M').' - '.$end->locale('id')->translatedFormat('d M Y');
    }

    /**
     * @param  array<string, mixed>  $series
     */
    private function forecastDelta(array $series, int $horizon): ?float
    {
        if ($horizon <= 0) {
            return null;
        }

        $actual = array_values(array_filter(
            $series['actual'] ?? [],
            fn (mixed $value): bool => $value !== null,
        ));

        if (count($actual) < $horizon) {
            return null;
        }

        $previous = array_sum(array_slice($actual, -$horizon));

        if ($previous <= 0) {
            return null;
        }

        $forecast = $this->sumPresent($series['forecast'] ?? []);

        return (($forecast - $previous) / $previous) * 100;
    }

    /**
     * @param  array<int, mixed>  $values
     */
    private function sumPresent(array $values): float
    {
        return array_sum(array_map(
            fn (mixed $value): float => $value === null ? 0.0 : (float) $value,
            $values,
        ));
    }

    /**
     * @return array<string, mixed>|null
     */
    private function safeToTarget(string $lineId, int $horizon): ?array
    {
        try {
            return $this->client->toTarget(
                $lineId,
                S: (float) config('planoptima.plan.S'),
                I: (float) config('planoptima.plan.I'),
                batch: (int) config('planoptima.plan.batch'),
                alpha: (float) config('planoptima.plan.alpha'),
                horizon: max(1, $horizon),
            );
        } catch (SimulationServiceException) {
            return null;
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function safeLatestPlan(string $lineId): ?array
    {
        try {
            return $this->client->latestPlan($lineId);
        } catch (SimulationServiceException) {
            return null;
        }
    }

    /**
     * @param  array<string, mixed>|null  $plan
     */
    private function isPlanFeasible(?array $plan, ?float $maxHours): ?bool
    {
        if ($plan === null || ! isset($plan['gap'])) {
            return null;
        }

        $target = (float) ($plan['target_yield'] ?? 0);
        $gap = abs((float) $plan['gap']);
        $gapOk = $target > 0
            && ($gap / $target) * 100 <= (float) config('planoptima.plan.feasibility_gap_percent');
        $timeOk = $maxHours === null
            || ! isset($plan['toper'])
            || (float) $plan['toper'] <= $maxHours;

        return $gapOk && $timeOk;
    }
}
