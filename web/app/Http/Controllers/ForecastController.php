<?php

namespace App\Http\Controllers;

use App\Enums\ActivityAction;
use App\Enums\ForecastStatus;
use App\Exceptions\SimulationServiceException;
use App\Models\DemandDataset;
use App\Models\ForecastRun;
use App\Models\ProductionLine;
use App\Services\SimulationServiceClient;
use App\Support\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

class ForecastController extends Controller
{
    public function index(SimulationServiceClient $client): View
    {
        $lineId = (string) config('services.sim.line_id');

        $state = 'ready';
        $trainResult = session('trainResult');
        $trainResult = is_array($trainResult) ? $trainResult : null;
        $forecastMetrics = null;
        $forecastChartPayload = $this->emptyForecastChartPayload();

        try {
            $series = $client->demandSeries($lineId, 12);

            if (! ($series['dataset_exists'] ?? false)) {
                $state = 'empty';
            } else {
                $forecastMetrics = $client->forecastMetrics($lineId);
                $forecastChartPayload = $this->buildForecastChartPayload($series, $forecastMetrics);
            }
        } catch (SimulationServiceException) {
            $state = 'unavailable';
            $forecastMetrics = null;
            $forecastChartPayload = $this->emptyForecastChartPayload();
        }

        return view('demand_forecasting', [
            'state' => $state,
            'trainResult' => $trainResult,
            'forecastMetrics' => $forecastMetrics,
            'forecastChartPayload' => $forecastChartPayload,
        ]);
    }

    public function train(Request $request, SimulationServiceClient $client): RedirectResponse
    {
        $validated = $request->validate([
            'horizon' => ['required', 'integer', 'min:1', 'max:365'],
            'pmax' => ['required', 'integer', 'min:0', 'max:6'],
            'qmax' => ['required', 'integer', 'min:0', 'max:6'],
            'lstm_window' => ['required', 'integer', 'min:2', 'max:365'],
            'n_layers' => ['required', 'integer', 'min:1', 'max:4'],
            'train_split' => ['required', 'numeric', 'gt:0', 'lt:1'],
            'seed' => ['required', 'integer'],
        ]);

        $params = [
            'horizon' => (int) $validated['horizon'],
            'pmax' => (int) $validated['pmax'],
            'qmax' => (int) $validated['qmax'],
            'lstm_window' => (int) $validated['lstm_window'],
            'n_layers' => (int) $validated['n_layers'],
            'train_split' => (float) $validated['train_split'],
            'seed' => (int) $validated['seed'],
        ];

        $lineId = (string) config('services.sim.line_id');

        $productionLine = ProductionLine::firstOrCreate(
            ['line_id' => $lineId],
            ['name' => 'Roti Makmur - '.$lineId, 'is_active' => true],
        );

        $dataset = DemandDataset::query()
            ->where('production_line_id', $productionLine->id)
            ->latest('id')
            ->first();

        // forecast_runs.demand_dataset_id is NOT NULL (migration 2026_12_09_011609),
        // so without a DB dataset row we cannot record a run: redirect with the
        // dataset-missing banner instead of calling FastAPI or creating a row.
        if ($dataset === null) {
            return redirect()->back()
                ->withErrors(['train' => 'Belum ada dataset diunggah. Unggah data permintaan terlebih dahulu lewat menu Data Permintaan.'])
                ->withInput();
        }

        $run = ForecastRun::create([
            'demand_dataset_id' => $dataset->id,
            'production_line_id' => $productionLine->id,
            'horizon' => $params['horizon'],
            'status' => ForecastStatus::Training,
            'created_by' => null,
        ]);

        try {
            $result = $client->trainForecast($lineId, $params);
        } catch (SimulationServiceException $exception) {
            $this->markRunFailedAndLog($run, $exception->getMessage());

            return redirect()->back()
                ->withErrors(['train' => $exception->getMessage()])
                ->withInput();
        } catch (Throwable $exception) {
            $this->markRunFailedAndLog($run, $exception->getMessage());

            return redirect()->back()
                ->withErrors(['train' => $exception->getMessage()])
                ->withInput();
        }

        if ($result === null) {
            $message = 'Line produksi tidak ditemukan di layanan simulasi.';

            $this->markRunFailedAndLog($run, $message);

            return redirect()->back()
                ->withErrors(['train' => $message])
                ->withInput();
        }

        $run->update([
            'status' => ForecastStatus::Completed,
            'horizon' => (int) ($result['horizon'] ?? $params['horizon']),
            'arima_order' => is_array($result['arima_order'] ?? null) ? $result['arima_order'] : null,
            'ensemble_weights' => is_array($result['ensemble_weights'] ?? null) ? $result['ensemble_weights'] : null,
            'metrics' => is_array($result['metrics'] ?? null) ? $result['metrics'] : null,
            'e_alpha' => $result['forecasts']['e_alpha'] ?? null,
        ]);

        ActivityLogger::log(ActivityAction::TrainForecast, $run);

        return redirect()->route('demand-forecasting.index')
            ->with('trainResult', $result);
    }

    private function markRunFailedAndLog(ForecastRun $run, string $message): void
    {
        $run->update([
            'status' => ForecastStatus::Failed,
            'error_message' => $message,
        ]);

        ActivityLogger::log(ActivityAction::TrainForecast, $run, [
            'status' => 'failed',
            'error' => $message,
        ]);
    }

    /**
     * @return array{labels: array<int, string>, actual: array<int, mixed>, y_arima: array<int, mixed>, y_lstm: array<int, mixed>, y_ensemble: array<int, mixed>}
     */
    private function emptyForecastChartPayload(): array
    {
        return [
            'labels' => [],
            'actual' => [],
            'y_arima' => [],
            'y_lstm' => [],
            'y_ensemble' => [],
        ];
    }

    /**
     * Merge the demand-series axis with the saved forecast dates (sorted,
     * deduped by date) and null-pad each series by date, so forecasts that
     * extend past the 12-week series window extend the axis instead of
     * shifting values onto the wrong dates.
     *
     * @param  array<string, mixed>  $series
     * @param  array<string, mixed>|null  $forecastMetrics
     * @return array{labels: array<int, string>, actual: array<int, mixed>, y_arima: array<int, mixed>, y_lstm: array<int, mixed>, y_ensemble: array<int, mixed>}
     */
    private function buildForecastChartPayload(array $series, ?array $forecastMetrics): array
    {
        $seriesDates = is_array($series['dates'] ?? null) ? $series['dates'] : [];
        $seriesActual = is_array($series['actual'] ?? null) ? $series['actual'] : [];

        $forecasts = is_array($forecastMetrics['forecasts'] ?? null) ? $forecastMetrics['forecasts'] : [];
        $forecastDates = is_array($forecasts['dates'] ?? null) ? $forecasts['dates'] : [];

        $labels = [];
        $seen = [];

        foreach ([...$seriesDates, ...$forecastDates] as $date) {
            $date = (string) $date;

            if ($date === '' || isset($seen[$date])) {
                continue;
            }

            $seen[$date] = true;
            $labels[] = $date;
        }

        sort($labels, SORT_STRING);

        $actualByDate = [];

        foreach ($seriesDates as $index => $date) {
            $actualByDate[(string) $date] = $seriesActual[$index] ?? null;
        }

        $forecastSeries = [
            'y_arima' => $this->forecastValuesByDate($forecasts['y_arima'] ?? null, $forecastDates),
            'y_lstm' => $this->forecastValuesByDate($forecasts['y_lstm'] ?? null, $forecastDates),
            'y_ensemble' => $this->forecastValuesByDate($forecasts['y_ensemble'] ?? null, $forecastDates),
        ];

        $payload = $this->emptyForecastChartPayload();
        $payload['labels'] = $labels;

        foreach ($labels as $label) {
            $payload['actual'][] = $actualByDate[$label] ?? null;

            foreach (array_keys($forecastSeries) as $key) {
                $payload[$key][] = $forecastSeries[$key][$label] ?? null;
            }
        }

        return $payload;
    }

    /**
     * @param  array<int, mixed>  $dates
     * @return array<string, mixed>
     */
    private function forecastValuesByDate(mixed $values, array $dates): array
    {
        if (! is_array($values)) {
            return [];
        }

        $byDate = [];

        foreach ($dates as $index => $date) {
            $byDate[(string) $date] = $values[$index] ?? null;
        }

        return $byDate;
    }
}
