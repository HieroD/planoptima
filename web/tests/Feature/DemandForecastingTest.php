<?php

use App\Enums\ForecastStatus;
use App\Models\DemandDataset;
use App\Models\ForecastRun;
use App\Models\ProductionLine;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->actingAs(User::factory()->productionManager()->create());

    config([
        'services.sim.base_url' => 'http://sim.test',
        'services.sim.line_id' => 'butter-bun',
        'services.sim.timeout' => 2,
    ]);

    Http::preventStrayRequests();
});

function fcSeriesPayload(bool $exists, array $dates = [], array $actual = []): array
{
    return [
        'line_id' => 'butter-bun',
        'weeks' => 12,
        'dataset_exists' => $exists,
        'forecast_exists' => false,
        'forecast_horizon' => 0,
        'e_alpha' => 0,
        'dates' => $dates,
        'actual' => $actual,
        'forecast' => [],
        'lower' => [],
        'upper' => [],
    ];
}

function fcTrainPayload(array $overrides = []): array
{
    $metrics = fn (float $mae, ?float $mape = 9.27) => [
        'mae' => $mae, 'rmse' => $mae + 0.1, 'mape_conditional' => $mape,
        'mape_coverage' => 0.8, 'wape' => 10.87, 'mase' => 1.1,
    ];

    return array_merge([
        'line_id' => 'butter-bun',
        'horizon' => 7,
        'arima_order' => ['p' => 1, 'd' => 0, 'q' => 1, 'AIC' => 512.5, 'BIC' => 525.0],
        'metrics' => ['arima' => $metrics(2.4, null), 'lstm' => $metrics(3.1), 'ensemble' => $metrics(2.2)],
        'ensemble_weights' => ['wA' => 0.6, 'wL' => 0.4, 'method' => 'min_var', 'varA' => 5.76, 'varL' => 9.61, 'cov' => 4.0, 'E_A' => 2.4, 'E_L' => 3.1],
        'forecasts' => [
            'line_id' => 'butter-bun',
            'horizon' => 7,
            'dates' => ['2025-09-02', '2025-09-03', '2025-09-04'],
            'y_arima' => [108.5, 110.0, 111.0],
            'y_lstm' => [111.5, 112.0, 113.0],
            'y_ensemble' => [109.5, 111.0, 112.5],
            'e_alpha' => 12.5,
        ],
        'artifacts' => [],
    ], $overrides);
}

function fcMetricsPayload(array $overrides = []): array
{
    return array_merge([
        'arima' => ['mae' => 2.4, 'rmse' => 2.5, 'mape_conditional' => 10.5, 'mape_coverage' => 80.0, 'wape' => 11.2, 'mase' => 1.2],
        'lstm' => ['mae' => 3.1, 'rmse' => 3.3, 'mape_conditional' => 12.1, 'mape_coverage' => 80.0, 'wape' => 12.4, 'mase' => 1.3],
        'ensemble' => ['mae' => 2.2, 'rmse' => 2.3, 'mape_conditional' => 9.27, 'mape_coverage' => 80.0, 'wape' => 10.87, 'mase' => 1.0],
        'ensemble_weights' => ['wA' => 0.6, 'wL' => 0.4, 'method' => 'min_var'],
        'forecasts' => [
            'line_id' => 'butter-bun',
            'horizon' => 7,
            'dates' => ['2025-09-02', '2025-09-03', '2025-09-04'],
            'y_arima' => [108.5, 110.0, 111.0],
            'y_lstm' => [111.5, 112.0, 113.0],
            'y_ensemble' => [109.5, 111.0, 112.5],
            'e_alpha' => 12.5,
        ],
    ], $overrides);
}

function fcTrainParams(array $overrides = []): array
{
    return array_merge([
        'horizon' => 7, 'pmax' => 3, 'qmax' => 3, 'lstm_window' => 14,
        'n_layers' => 2, 'train_split' => 0.6, 'seed' => 0,
    ], $overrides);
}

function fcSeedDataset(): DemandDataset
{
    $line = ProductionLine::factory()->create(['line_id' => 'butter-bun']);

    return DemandDataset::factory()->create(['production_line_id' => $line->id]);
}

it('shows the dataset-missing empty state without a usable train form', function () {
    Http::fake([
        'sim.test/lines/butter-bun/demand/series*' => Http::response(fcSeriesPayload(false)),
    ]);

    $this->get('/demand-forecasting')
        ->assertOk()
        ->assertSee('Belum ada dataset untuk dilatih')
        ->assertSee(route('data-permintaan.index'), false)
        ->assertDontSee('name="pmax"', false)
        ->assertDontSee('name="lstm_window"', false);
});

it('shows the unavailable state when the service is down', function () {
    Http::fake(fn () => throw new ConnectionException('Connection refused'));

    $this->get('/demand-forecasting')
        ->assertOk()
        ->assertSee('Layanan simulasi tidak tersedia')
        ->assertDontSee('name="pmax"', false);
});

it('shows the train form with defaults when a dataset exists', function () {
    Http::fake([
        'sim.test/lines/butter-bun/demand/series*' => Http::response(fcSeriesPayload(true)),
        '*/forecast/metrics' => Http::response(['detail' => 'No forecast metrics, train first'], 404),
    ]);

    $this->get('/demand-forecasting')
        ->assertOk()
        ->assertSee('name="pmax"', false)
        ->assertSee('name="horizon"', false)
        ->assertSee('name="train_split"', false)
        ->assertSee('Melatih... 30–60 detik', false);
});

it('trains with valid params and shows the results summary', function () {
    $dataset = fcSeedDataset();
    Http::fake([
        'sim.test/lines/butter-bun/demand/series*' => Http::response(fcSeriesPayload(true)),
        '*/forecast/train' => Http::response(fcTrainPayload(), 200),
        '*/forecast/metrics' => Http::response(fcMetricsPayload()),
    ]);

    $this->post('/demand-forecasting/train', fcTrainParams())
        ->assertRedirect(route('demand-forecasting.index'))
        ->assertSessionHas('trainResult', fn (array $result): bool => ($result['arima_order']['p'] ?? null) === 1
            && ($result['ensemble_weights']['wA'] ?? null) === 0.6
            && ($result['forecasts']['y_ensemble'][0] ?? null) === 109.5);

    $run = ForecastRun::first();
    expect($run)->not->toBeNull()
        ->and($run->status)->toBe(ForecastStatus::Completed)
        ->and($run->demand_dataset_id)->toBe($dataset->id)
        ->and($run->horizon)->toBe(7)
        ->and($run->arima_order['p'])->toBe(1)
        ->and($run->arima_order['AIC'])->toBe(512.5)
        ->and(abs($run->ensemble_weights['wA'] - 0.6))->toBeLessThan(0.0001)
        ->and($run->ensemble_weights['method'])->toBe('min_var')
        ->and($run->metrics['ensemble']['mae'])->toBe(2.2)
        ->and((float) $run->e_alpha)->toBe(12.5)
        ->and($run->created_by)->toBeNull();

    $response = $this->get('/demand-forecasting')
        ->assertOk()
        ->assertSee('333')
        ->assertSee('unit')
        ->assertSee('Rekomendasi Terbaik');
    $content = $response->getContent();
    $tableStart = strpos($content, 'Evaluasi Performa Model');
    $arimaRowStart = strpos($content, '<th scope="row"', $tableStart);
    $arimaRowEnd = strpos($content, '</tr>', $arimaRowStart);
    $arimaRow = substr($content, $arimaRowStart, $arimaRowEnd - $arimaRowStart);

    expect(str_contains($arimaRow, '10,50%'))->toBeTrue()
        ->and(str_contains($arimaRow, 'Cukup'))->toBeTrue();
});

it('rejects out-of-range params without sending anything to FastAPI', function () {
    fcSeedDataset();
    Http::fake([
        '*/forecast/train' => Http::response(fcTrainPayload(), 200),
    ]);

    $this->from('/demand-forecasting')
        ->post('/demand-forecasting/train', fcTrainParams(['pmax' => 7]))
        ->assertRedirect('/demand-forecasting')
        ->assertSessionHasErrors('pmax');

    Http::assertNothingSent();

    expect(ForecastRun::count())->toBe(0);
});

it('shows the dataset error banner and marks the run failed on a 400', function () {
    $dataset = fcSeedDataset();
    Http::fake([
        '*/forecast/train' => Http::response(['detail' => 'No cleaned dataset, upload CSV first via POST /demand/upload'], 400),
    ]);

    $this->from('/demand-forecasting')
        ->post('/demand-forecasting/train', fcTrainParams())
        ->assertRedirect('/demand-forecasting')
        ->assertSessionHasErrors('train', fn (string $message): bool => str_contains($message, 'No cleaned dataset'));

    $run = ForecastRun::first();
    expect($run)->not->toBeNull()
        ->and($run->status)->toBe(ForecastStatus::Failed)
        ->and($run->demand_dataset_id)->toBe($dataset->id)
        ->and($run->error_message)->toContain('No cleaned dataset');
});

it('shows the error banner and marks the run failed on a 500', function () {
    fcSeedDataset();
    Http::fake([
        '*/forecast/train' => Http::response(['detail' => 'boom'], 500),
    ]);

    $this->from('/demand-forecasting')
        ->post('/demand-forecasting/train', fcTrainParams())
        ->assertRedirect('/demand-forecasting')
        ->assertSessionHasErrors('train', fn (string $message): bool => str_contains($message, 'boom'));

    $run = ForecastRun::first();
    expect($run)->not->toBeNull()
        ->and($run->status)->toBe(ForecastStatus::Failed)
        ->and($run->error_message)->toContain('boom');
});

it('rejects a locale train_split string without sending anything to FastAPI', function () {
    fcSeedDataset();
    Http::fake([
        '*/forecast/train' => Http::response(fcTrainPayload(), 200),
    ]);

    $this->from('/demand-forecasting')
        ->post('/demand-forecasting/train', fcTrainParams(['train_split' => '0,6']))
        ->assertRedirect('/demand-forecasting')
        ->assertSessionHasErrors('train_split');

    Http::assertNothingSent();

    expect(ForecastRun::count())->toBe(0);
});

it('rejects a non-integer pmax without sending anything to FastAPI', function () {
    fcSeedDataset();
    Http::fake([
        '*/forecast/train' => Http::response(fcTrainPayload(), 200),
    ]);

    $this->from('/demand-forecasting')
        ->post('/demand-forecasting/train', fcTrainParams(['pmax' => '3abc']))
        ->assertRedirect('/demand-forecasting')
        ->assertSessionHasErrors('pmax');

    Http::assertNothingSent();

    expect(ForecastRun::count())->toBe(0);
});

it('marks the run failed with a banner when the train request times out', function () {
    fcSeedDataset();
    Http::fake(fn () => throw new ConnectionException('Connection timed out'));

    $this->from('/demand-forecasting')
        ->post('/demand-forecasting/train', fcTrainParams())
        ->assertRedirect('/demand-forecasting')
        ->assertSessionHasErrors('train', fn (string $message): bool => str_contains($message, 'Layanan simulasi tidak tersedia'));

    $run = ForecastRun::first();
    expect($run)->not->toBeNull()
        ->and($run->status)->toBe(ForecastStatus::Failed)
        ->and($run->error_message)->toContain('Layanan simulasi tidak tersedia');
});

it('marks the run failed when the train endpoint returns 404', function () {
    fcSeedDataset();
    Http::fake([
        '*/forecast/train' => Http::response(['detail' => 'Line not found'], 404),
    ]);

    $this->from('/demand-forecasting')
        ->post('/demand-forecasting/train', fcTrainParams())
        ->assertRedirect('/demand-forecasting')
        ->assertSessionHasErrors('train', fn (string $message): bool => str_contains($message, 'tidak ditemukan'));

    $run = ForecastRun::first();
    expect($run)->not->toBeNull()
        ->and($run->status)->toBe(ForecastStatus::Failed)
        ->and($run->error_message)->toContain('tidak ditemukan');
});

it('redirects with the dataset banner without training when no dataset row exists in the database', function () {
    Http::fake([
        '*/forecast/train' => Http::response(fcTrainPayload(), 200),
    ]);

    $this->from('/demand-forecasting')
        ->post('/demand-forecasting/train', fcTrainParams())
        ->assertRedirect('/demand-forecasting')
        ->assertSessionHasErrors('train', fn (string $message): bool => str_contains($message, 'dataset'));

    Http::assertNothingSent();

    expect(ForecastRun::count())->toBe(0);
});

it('renders the evaluation table and forecast chart from the forecast metrics payload', function () {
    Http::fake([
        'sim.test/lines/butter-bun/demand/series*' => Http::response(fcSeriesPayload(true, ['2025-08-31', '2025-09-01'], [100, 105])),
        '*/forecast/metrics' => Http::response(fcMetricsPayload()),
    ]);

    $this->get('/demand-forecasting')
        ->assertOk()
        ->assertSee('9,27%')
        ->assertSee('2,3')
        ->assertSee('Ensemble')
        ->assertSee('Ekspor Grafik')
        ->assertSee('Perbandingan Model Forecasting')
        ->assertSee('109.5');

    Http::assertSentCount(2);
});

it('shows the train-first empty state when forecast metrics are missing', function () {
    Http::fake([
        'sim.test/lines/butter-bun/demand/series*' => Http::response(fcSeriesPayload(true)),
        '*/forecast/metrics' => Http::response(['detail' => 'No forecast metrics, train first'], 404),
    ]);

    $this->get('/demand-forecasting')
        ->assertOk()
        ->assertSee('Belum ada hasil latih')
        ->assertSee('name="pmax"', false)
        ->assertDontSee('Evaluasi Performa Model')
        ->assertDontSee('forecastChart', false);
});

it('renders a dash for a null mape_conditional metric in the evaluation table', function () {
    $metrics = fcMetricsPayload();
    $metrics['ensemble']['mape_conditional'] = null;

    Http::fake([
        'sim.test/lines/butter-bun/demand/series*' => Http::response(fcSeriesPayload(true)),
        '*/forecast/metrics' => Http::response($metrics),
    ]);

    $response = $this->get('/demand-forecasting')->assertOk();
    $content = $response->getContent();
    $tableStart = strpos($content, 'Evaluasi Performa Model');
    $rowStart = strpos($content, '>Ensemble<', $tableStart);
    $rowEnd = strpos($content, '</tr>', $rowStart);
    $row = substr($content, $rowStart, $rowEnd - $rowStart);

    expect($row)->toContain('—')
        ->and($row)->not->toContain('9,27');
});

it('extends the chart axis beyond the series window with date-aligned series', function () {
    $metrics = fcMetricsPayload();
    $metrics['forecasts'] = [
        'line_id' => 'butter-bun',
        'horizon' => 4,
        'dates' => ['2025-08-29', '2025-08-30', '2025-08-31', '2025-09-01'],
        'y_arima' => [108.5, 110.0, 111.0, 112.0],
        'y_lstm' => [111.5, 112.0, 113.0, 114.0],
        'y_ensemble' => [109.5, 111.0, 112.5, 114.0],
        'e_alpha' => 12.5,
    ];

    Http::fake([
        'sim.test/lines/butter-bun/demand/series*' => Http::response(fcSeriesPayload(true, ['2025-08-26', '2025-08-27', '2025-08-28', '2025-08-29'], [100, 105, 110, null])),
        '*/forecast/metrics' => Http::response($metrics),
    ]);

    $response = $this->get('/demand-forecasting')
        ->assertOk()
        ->assertSee('2025-09-01');

    $payload = $response->viewData('forecastChartPayload');

    expect($payload['labels'])->toEqual(['2025-08-26', '2025-08-27', '2025-08-28', '2025-08-29', '2025-08-30', '2025-08-31', '2025-09-01'])
        ->and($payload['actual'])->toEqual([100, 105, 110, null, null, null, null])
        ->and($payload['y_ensemble'][2])->toBeNull()
        ->and($payload['y_ensemble'][3])->toBe(109.5)
        ->and((float) $payload['y_arima'][6])->toBe(112.0)
        ->and($payload['split_index'])->toBe(3)
        ->and((float) $payload['lower'][3])->toBe(97.0)
        ->and((float) $payload['upper'][3])->toBe(122.0)
        ->and($payload['lower'][2])->toBeNull()
        ->and((float) $payload['e_alpha'])->toBe(12.5);
});

it('still renders the ensemble series when arima is missing and lstm is shorter', function () {
    $metrics = fcMetricsPayload();
    unset($metrics['forecasts']['y_arima']);
    $metrics['forecasts']['y_lstm'] = [111.5];

    Http::fake([
        'sim.test/lines/butter-bun/demand/series*' => Http::response(fcSeriesPayload(true, ['2025-08-31', '2025-09-01'], [100, 105])),
        '*/forecast/metrics' => Http::response($metrics),
    ]);

    $response = $this->get('/demand-forecasting')
        ->assertOk()
        ->assertSee('109.5');

    $payload = $response->viewData('forecastChartPayload');

    expect($payload['labels'])->toHaveCount(5)
        ->and($payload['y_arima'])->toEqual([null, null, null, null, null])
        ->and($payload['y_lstm'][2])->toBe(111.5)
        ->and($payload['y_lstm'][3])->toBeNull()
        ->and($payload['y_ensemble'][2])->toBe(109.5);
});

it('renders dashes for an all-null lstm metric set without affecting the ensemble card', function () {
    $metrics = fcMetricsPayload();
    $metrics['lstm'] = ['mae' => null, 'rmse' => null, 'mape_conditional' => null, 'mape_coverage' => null, 'wape' => null, 'mase' => null];

    Http::fake([
        'sim.test/lines/butter-bun/demand/series*' => Http::response(fcSeriesPayload(true)),
        '*/forecast/metrics' => Http::response($metrics),
    ]);

    $response = $this->get('/demand-forecasting')->assertOk();
    $content = $response->getContent();
    $tableStart = strpos($content, 'Evaluasi Performa Model');
    $lstmStart = strpos($content, '>LSTM<', $tableStart);
    $lstmEnd = strpos($content, '</tr>', $lstmStart);
    $lstmRow = substr($content, $lstmStart, $lstmEnd - $lstmStart);
    $ensembleStart = strpos($content, '>Ensemble<', $tableStart);
    $ensembleEnd = strpos($content, '</tr>', $ensembleStart);
    $ensembleRow = substr($content, $ensembleStart, $ensembleEnd - $ensembleStart);

    expect($lstmRow)->toContain('—')
        ->and($ensembleRow)->toContain('9,27%')
        ->and($ensembleRow)->not->toContain('—');
});

it('shows the unavailable state when the metrics endpoint fails', function () {
    Http::fake([
        'sim.test/lines/butter-bun/demand/series*' => Http::response(fcSeriesPayload(true)),
        '*/forecast/metrics' => Http::response(['detail' => 'boom'], 500),
    ]);

    $this->get('/demand-forecasting')
        ->assertOk()
        ->assertSee('Layanan simulasi tidak tersedia')
        ->assertDontSee('Belum ada hasil latih')
        ->assertDontSee('name="pmax"', false);
});
