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
    private const int PER_PAGE = 15;

    public function index(Request $request, SimulationServiceClient $client): View
    {
        $lineId = (string) config('services.sim.line_id');
        $query = (string) $request->query('q', '');
        $page = max(1, (int) $request->query('page', 1));

        $state = 'ready';
        $rows = collect();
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

        $warnings = $state === 'unavailable' ? [] : $this->resolveWarnings($lineId, $report);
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
        ]);
    }

    public function store(Request $request, SimulationServiceClient $client): RedirectResponse
    {
        $validated = $request->validate([
            'file' => ['required', 'file'],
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

            if ($demand === null) {
                continue;
            }

            $dateString = (string) $date;

            if ($query !== '' && ! str_contains($dateString, $query)) {
                continue;
            }

            $rows->push(['date' => $dateString, 'demand' => $demand]);
        }

        return $rows;
    }

    /**
     * Classifies backend warnings with Indonesian badge copy using the exact
     * backend thresholds: N < 50 short series, missing > 20% high rate.
     *
     * @param  array<string, mixed>|null  $report
     * @return array<int, array{tone: string, text: string}>
     */
    private function resolveWarnings(string $lineId, ?array $report): array
    {
        $warnings = [];

        $preprocess = $report['warnings'] ?? null;
        $hasFreshReport = is_array($preprocess);

        $latest = null;

        if (! $hasFreshReport) {
            $latest = DemandDataset::query()
                ->whereHas('productionLine', fn ($q) => $q->where('line_id', $lineId))
                ->latest('id')
                ->first();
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
