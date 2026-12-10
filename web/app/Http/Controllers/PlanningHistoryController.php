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

        return view('riwayat_perencanaan', [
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
