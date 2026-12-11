<?php

namespace App\Http\Controllers;

use App\Enums\PlanStatus;
use App\Enums\TargetSource;
use App\Models\ProductionPlan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class PlanningHistoryController extends Controller
{
    private const int PER_PAGE = 15;

    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', '');
        $targetSource = (string) $request->query('target_source', '');
        $dateFrom = trim((string) $request->query('date_from', ''));
        $dateTo = trim((string) $request->query('date_to', ''));

        $hasFilters = $q !== '' || $status !== '' || $targetSource !== '' || $dateFrom !== '' || $dateTo !== '';

        $query = ProductionPlan::query()
            ->with(['productionLine', 'forecastRun', 'creator'])
            ->latest()
            ->latest('id');

        if ($q !== '') {
            // ESCAPE '!' makes user-typed %/_ literal on both SQLite (no
            // default escape char) and MySQL (backslash literal is fragile).
            $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q).'%';
            $query->where(fn (Builder $builder) => $builder
                ->whereRaw("name LIKE ? ESCAPE '!'", [$pattern])
                ->orWhereRaw("manual_reason LIKE ? ESCAPE '!'", [$pattern]));
        }

        if ($status !== '') {
            $query->where('status', $status);
        }

        if ($targetSource !== '') {
            $query->where('target_source', $targetSource);
        }

        if ($dateFrom !== '') {
            $from = $this->parseHistoryDate($dateFrom);

            if ($from === null) {
                $query->whereRaw('1 = 0');
            } else {
                $query->where('created_at', '>=', $from->startOfDay());
            }
        }

        if ($dateTo !== '') {
            $to = $this->parseHistoryDate($dateTo);

            if ($to === null) {
                $query->whereRaw('1 = 0');
            } else {
                $query->where('created_at', '<=', $to->endOfDay());
            }
        }

        $plans = $query->paginate(self::PER_PAGE)->withQueryString();

        // Tab counts + KPI strip (Figma 1:4688): scoped to q/source/dates,
        // independent of the active status tab, so counts stay stable when
        // switching tabs. Built on a clone rebuilt identically (no DB writes).
        $scoped = fn (Builder $builder): Builder => $this->applyHistoryScope(
            $builder, $q, $targetSource, $dateFrom, $dateTo
        );
        $countsQuery = $scoped(ProductionPlan::query());
        $statusCounts = (clone $countsQuery)
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');
        $kpi = $scoped(ProductionPlan::query())
            ->selectRaw('COUNT(*) as total, COALESCE(SUM(result_yield), 0) as total_result, COALESCE(SUM(CASE WHEN result_yield IS NOT NULL THEN target_yield END), 0) as total_target, COALESCE(SUM(cost), 0) as total_cost')
            ->first();

        $avgFulfillment = ($kpi->total_target ?? 0) > 0
            ? ((float) $kpi->total_result / (float) $kpi->total_target) * 100
            : null;
        $totalResult = (float) ($kpi->total_result ?? 0);
        $costPerUnit = $totalResult > 0
            ? ((float) ($kpi->total_cost ?? 0) * 1000) / $totalResult
            : null;

        return view('riwayat_perencanaan', [
            'statusCounts' => [
                'all' => (int) $statusCounts->sum(),
                'layak' => (int) ($statusCounts[PlanStatus::Layak->value] ?? 0),
                'tidak_layak' => (int) ($statusCounts[PlanStatus::TidakLayak->value] ?? 0),
                'pending' => (int) ($statusCounts[PlanStatus::Pending->value] ?? 0),
            ],
            'kpiAvgFulfillment' => $avgFulfillment,
            'kpiCostPerUnit' => $costPerUnit,
            'kpiTotalVolume' => $totalResult > 0 ? (int) $totalResult : null,
            'plans' => $plans,
            'filters' => [
                'q' => $q,
                'status' => $status,
                'target_source' => $targetSource,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
            ],
            'statusOptions' => PlanStatus::cases(),
            'sourceOptions' => TargetSource::cases(),
            'hasFilters' => $hasFilters,
            'isEmptyDb' => ProductionPlan::query()->doesntExist(),
        ]);
    }

    public function show(ProductionPlan $productionPlan): View
    {
        $productionPlan->load(['productionLine', 'forecastRun', 'creator']);

        return view('riwayat_detail', [
            'plan' => $productionPlan,
        ]);
    }

    private function applyHistoryScope(Builder $query, string $q, string $targetSource, string $dateFrom, string $dateTo): Builder
    {
        if ($q !== '') {
            $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q).'%';
            $query->where(fn (Builder $builder) => $builder
                ->whereRaw("name LIKE ? ESCAPE '!'", [$pattern])
                ->orWhereRaw("manual_reason LIKE ? ESCAPE '!'", [$pattern]));
        }

        if ($targetSource !== '') {
            $query->where('target_source', $targetSource);
        }

        if ($dateFrom !== '') {
            $from = $this->parseHistoryDate($dateFrom);

            if ($from === null) {
                $query->whereRaw('1 = 0');
            } else {
                $query->where('created_at', '>=', $from->startOfDay());
            }
        }

        if ($dateTo !== '') {
            $to = $this->parseHistoryDate($dateTo);

            if ($to === null) {
                $query->whereRaw('1 = 0');
            } else {
                $query->where('created_at', '<=', $to->endOfDay());
            }
        }

        return $query;
    }

    // Strict Y-m-d only: anything else (hand-edited URLs like ?date_from=foo,
    // or overflow dates like 2026-13-40) degrades to a non-matching filter
    // instead of an unhandled parse error or a silently rolled-over date.
    private function parseHistoryDate(string $value): ?Carbon
    {
        try {
            $date = Carbon::createFromFormat('Y-m-d', $value);
        } catch (\Throwable) {
            return null;
        }

        return $date->format('Y-m-d') === $value ? $date : null;
    }
}
