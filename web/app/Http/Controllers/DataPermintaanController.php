<?php

namespace App\Http\Controllers;

use App\Enums\ActivityAction;
use App\Exceptions\SimulationServiceException;
use App\Models\DemandDataset;
use App\Models\ProductionLine;
use App\Services\SimulationServiceClient;
use App\Support\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class DataPermintaanController extends Controller
{
    private const int PER_PAGE = 6;

    public function index(Request $request, SimulationServiceClient $client): View
    {
        $lineId = (string) config('services.sim.line_id');
        $query = (string) $request->query('q', '');
        $page = max(1, (int) $request->query('page', 1));

        $state = 'ready';
        $rows = collect();
        $series = [];
        $report = session('report');
        $report = is_array($report) ? $report : null;

        try {
            $series = $client->demandSeries($lineId, 12);

            if (! ($series['dataset_exists'] ?? false)) {
                $state = 'empty';
            } else {
                $rows = $this->buildRows($series, $query);
            }
        } catch (SimulationServiceException) {
            $state = 'unavailable';
        }

        $dataset = $this->resolveLatestDataset($lineId);
        $warnings = $state === 'unavailable' ? [] : $this->resolveWarnings($lineId, $report, $dataset);
        $zeroCount = $rows->filter(fn (array $row): bool => is_numeric($row['demand']) && (float) $row['demand'] === 0.0)->count();

        $paginator = new LengthAwarePaginator(
            $rows->slice(($page - 1) * self::PER_PAGE, self::PER_PAGE)->values(),
            $rows->count(),
            self::PER_PAGE,
            $page,
            ['path' => $request->url(), 'query' => array_filter(['q' => $query])],
        );

        return view('data_permintaan', [
            'state' => $state,
            'rows' => $paginator,
            'query' => $query,
            'report' => $report,
            'warnings' => $warnings,
            'zeroCount' => $zeroCount,
            'dataset' => $dataset,
            'datasetStats' => $this->buildDatasetStats($dataset, $report, $series),
            'productLabel' => $dataset?->productionLine?->name ?? (string) config('planoptima.facility_name'),
        ]);
    }

    public function store(Request $request, SimulationServiceClient $client): RedirectResponse
    {
        $validated = $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:5120'],
        ]);

        $lineId = (string) config('services.sim.line_id');
        $file = $validated['file'];

        try {
            $report = $client->uploadDemand($lineId, $file);
        } catch (SimulationServiceException $exception) {
            ActivityLogger::log(ActivityAction::UploadDataset, metadata: [
                'status' => 'failed',
                'error' => $exception->getMessage(),
            ]);

            return redirect()->back()
                ->withErrors(['file' => $exception->getMessage()])
                ->withInput();
        }

        if ($report === null) {
            ActivityLogger::log(ActivityAction::UploadDataset, metadata: [
                'status' => 'failed',
                'error' => 'Line produksi tidak ditemukan di layanan simulasi.',
            ]);

            return redirect()->back()
                ->withErrors(['file' => 'Line produksi tidak ditemukan di layanan simulasi.'])
                ->withInput();
        }

        $productionLine = ProductionLine::firstOrCreate(
            ['line_id' => $lineId],
            ['name' => 'Roti Makmur - '.$lineId, 'is_active' => true],
        );

        $dataset = DemandDataset::create([
            'production_line_id' => $productionLine->id,
            'original_filename' => $file->getClientOriginalName(),
            'row_count' => (int) ($report['n_after_calendar'] ?? 0),
            'date_start' => $report['date_range_start'] ?? null,
            'date_end' => $report['date_range_end'] ?? null,
            'n_missing' => (int) ($report['n_missing'] ?? 0),
            'n_zero' => (int) ($report['n_zero'] ?? 0),
            'pi_day' => $report['pi_day'] ?? null,
            'metadata' => [
                'n_original' => $report['n_original'] ?? null,
                'n_imputed' => $report['n_imputed'] ?? null,
                'min_n_ok' => $report['min_n_ok'] ?? null,
                'warnings' => $report['warnings'] ?? [],
                'train_split' => $report['train_split'] ?? null,
            ],
            'uploaded_by' => null,
        ]);

        ActivityLogger::log(ActivityAction::UploadDataset, $dataset);

        return redirect()->route('data-permintaan.index')
            ->with('report', $report);
    }

    /**
     * @param  array<string, mixed>  $series
     * @return Collection<int, array{date: string, demand: mixed}>
     */
    private function buildRows(array $series, string $query): Collection
    {
        $dates = $series['dates'] ?? [];
        $actual = $series['actual'] ?? [];
        $rows = collect();

        foreach ($dates as $index => $date) {
            $demand = $actual[$index] ?? null;
            $dateString = (string) $date;

            if ($query !== '' && ! str_contains($dateString, $query)) {
                continue;
            }

            // Null demands stay as invalid rows (Figma Pratinjau) instead of
            // being dropped; valid zeros remain valid rows.
            $rows->push(['date' => $dateString, 'demand' => $demand]);
        }

        return $rows->sortByDesc('date')->values();
    }

    private function resolveLatestDataset(string $lineId): ?DemandDataset
    {
        return DemandDataset::query()
            ->with('productionLine')
            ->whereHas('productionLine', fn ($q) => $q->where('line_id', $lineId))
            ->latest('id')
            ->first();
    }

    /**
     * Counts for Dataset Aktif + KPI strip, preferring the persisted dataset,
     * then the fresh upload report, then the 12-week series window.
     *
     * @param  array<string, mixed>|null  $report
     * @param  array<string, mixed>  $series
     * @return array{name: ?string, total: ?int, invalid: ?int, missing: ?int, start: ?string, end: ?string}
     */
    private function buildDatasetStats(?DemandDataset $dataset, ?array $report, array $series): array
    {
        $dates = is_array($series['dates'] ?? null) ? array_values(array_filter($series['dates'], fn ($d) => is_string($d) && $d !== '')) : [];
        $seriesTotal = $dates === [] ? null : count($dates);
        $seriesInvalid = is_array($series['actual'] ?? null)
            ? count(array_filter($series['actual'], fn ($v) => $v === null))
            : null;

        $total = $dataset?->row_count
            ?? (int) ($report['n_after_calendar'] ?? 0) ?: $seriesTotal;
        $invalid = $dataset?->n_missing
            ?? (int) ($report['n_missing'] ?? 0) ?: $seriesInvalid;
        $missing = $dataset?->n_missing
            ?? (int) ($report['n_missing'] ?? 0) ?: $seriesInvalid;

        return [
            'name' => $dataset?->original_filename,
            'total' => $total === 0 ? null : (int) $total,
            'invalid' => $invalid === null ? null : (int) $invalid,
            'missing' => $missing === null ? null : (int) $missing,
            'start' => $dataset?->date_start?->format('Y-m-d') ?? $report['date_range_start'] ?? ($dates[0] ?? null),
            'end' => $dataset?->date_end?->format('Y-m-d') ?? $report['date_range_end'] ?? ($dates === [] ? null : $dates[count($dates) - 1]),
        ];
    }

    /**
     * Classifies backend warnings with Indonesian badge copy using the exact
     * backend thresholds: N < 50 short series, missing > 20% high rate.
     *
     * @param  array<string, mixed>|null  $report
     * @return array<int, array{tone: string, text: string}>
     */
    private function resolveWarnings(string $lineId, ?array $report, ?DemandDataset $latest = null): array
    {
        $warnings = [];

        $preprocess = $report['warnings'] ?? null;
        $hasFreshReport = is_array($preprocess);

        if (! $hasFreshReport) {
            $latest ??= $this->resolveLatestDataset($lineId);
        }

        $metadataWarnings = $latest !== null
            ? (is_array($latest->metadata) ? ($latest->metadata['warnings'] ?? []) : [])
            : (is_array($preprocess) ? $preprocess : []);

        $isShort = (bool) ($latest?->metadata['min_n_ok'] ?? ($report['min_n_ok'] ?? true)) === false
            || ($latest !== null && $latest->row_count < 50)
            || $hasFreshReport;

        if ($isShort) {
            $n = $latest !== null
                ? $latest->row_count
                : (int) ($report['n_after_calendar'] ?? ($report['n_original'] ?? 0));

            if ($n > 0 && $n < 50) {
                $warnings[] = [
                    'tone' => 'warning',
                    'text' => "Seri pendek N={$n} <50, risiko overfit LSTM, pertimbangkan ARIMA sederhana.",
                ];
            }
        }

        $nMissing = $latest !== null ? (int) $latest->n_missing : (int) ($report['n_missing'] ?? 0);
        $nTotal = $latest !== null ? (int) $latest->row_count : (int) ($report['n_after_calendar'] ?? 0);

        if ($nTotal > 0 && $nMissing > $nTotal * 0.2) {
            $warnings[] = [
                'tone' => 'warning',
                'text' => "Tingkat data hilang tinggi {$nMissing}/{$nTotal} (>20%).",
            ];
        }

        // Fall back to the raw backend strings only when they already exist
        // but the classified badges above matched nothing (e.g. older rows).
        if ($warnings === [] && is_array($metadataWarnings) && $metadataWarnings !== []) {
            foreach ($metadataWarnings as $warning) {
                if (is_string($warning)) {
                    $warnings[] = ['tone' => 'warning', 'text' => $warning];
                }
            }
        }

        return $warnings;
    }
}
