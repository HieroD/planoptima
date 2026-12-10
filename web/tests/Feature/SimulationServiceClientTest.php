<?php

use App\Exceptions\SimulationServiceException;
use App\Services\SimulationServiceClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;

function simulationClient(): SimulationServiceClient
{
    return new SimulationServiceClient('http://sim.test', 2);
}

function preprocessReportPayload(): array
{
    return [
        'line_id' => 'butter-bun',
        'n_original' => 60,
        'n_after_calendar' => 62,
        'n_missing' => 2,
        'n_zero' => 1,
        'n_imputed' => 2,
        'date_range_start' => '2025-01-01',
        'date_range_end' => '2025-03-02',
        'pi_day' => ['0' => 0.14, '1' => 0.15, '2' => 0.14, '3' => 0.15, '4' => 0.16, '5' => 0.12, '6' => 0.14],
        'min_n_ok' => true,
        'warnings' => [],
        'train_split' => ['train' => 36, 'val' => 12, 'test' => 12],
    ];
}

it('returns null when a line does not exist', function () {
    Http::fake(['sim.test/lines/missing' => Http::response(['detail' => 'Line not found'], 404)]);
    Http::preventStrayRequests();

    expect(simulationClient()->line('missing'))->toBeNull();
});

it('returns parsed json for a line', function () {
    Http::fake(['sim.test/lines/butter-bun' => Http::response(['line_id' => 'butter-bun'])]);
    Http::preventStrayRequests();

    expect(simulationClient()->line('butter-bun'))->toMatchArray(['line_id' => 'butter-bun']);
});

it('throws a domain exception when the service is unreachable', function () {
    Http::fake(fn () => throw new ConnectionException('Connection refused'));
    Http::preventStrayRequests();

    simulationClient()->line('butter-bun');
})->throws(SimulationServiceException::class, 'Layanan simulasi tidak tersedia.');

it('throws a domain exception for server errors', function () {
    Http::fake(['sim.test/lines/butter-bun' => Http::response(['detail' => 'boom'], 500)]);
    Http::preventStrayRequests();

    simulationClient()->line('butter-bun');
})->throws(SimulationServiceException::class);

it('returns the latest plan when it exists', function () {
    Http::fake([
        'sim.test/lines/butter-bun/plan/latest' => Http::response([
            'target_yield' => 820,
            'result_yield' => 825,
            'gap' => 5,
            'created_at' => '2025-09-01T09:42:00+00:00',
        ]),
    ]);
    Http::preventStrayRequests();

    expect(simulationClient()->latestPlan('butter-bun'))
        ->toMatchArray(['target_yield' => 820, 'gap' => 5]);
});

it('returns null when no plan exists', function () {
    Http::fake([
        'sim.test/lines/butter-bun/plan/latest' => Http::response(['detail' => 'No plan yet'], 404),
    ]);
    Http::preventStrayRequests();

    expect(simulationClient()->latestPlan('butter-bun'))->toBeNull();
});

test('uploadDemand posts multipart file and returns preprocess report', function () {
    Http::fake(['*/demand/upload' => Http::response(preprocessReportPayload(), 200)]);
    Http::preventStrayRequests();

    $report = simulationClient()->uploadDemand('butter-bun', UploadedFile::fake()->createWithContent('demand.csv', "date,demand\n2025-01-01,100\n"));

    expect($report['n_after_calendar'])->toBe(62)
        ->and($report['pi_day'])->toBe(['0' => 0.14, '1' => 0.15, '2' => 0.14, '3' => 0.15, '4' => 0.16, '5' => 0.12, '6' => 0.14]);
    Http::assertSent(fn ($r) => str_contains($r->url(), '/lines/butter-bun/demand/upload') && $r->hasFile('file', null, 'demand.csv'));
});

test('uploadDemand returns null when the line does not exist', function () {
    Http::fake(['*/demand/upload' => Http::response(['detail' => 'Line not found'], 404)]);
    Http::preventStrayRequests();

    expect(simulationClient()->uploadDemand('missing', UploadedFile::fake()->createWithContent('demand.csv', "date,demand\n2025-01-01,100\n")))->toBeNull();
});

test('uploadDemand throws unavailable when the service is unreachable', function () {
    Http::fake(fn () => throw new ConnectionException('Connection refused'));
    Http::preventStrayRequests();

    simulationClient()->uploadDemand('butter-bun', UploadedFile::fake()->createWithContent('demand.csv', "date,demand\n2025-01-01,100\n"));
})->throws(SimulationServiceException::class, 'Layanan simulasi tidak tersedia.');

test('uploadDemand throws with the service detail on a bad request', function () {
    Http::fake(['*/demand/upload' => Http::response(['detail' => 'Need at least 5 rows, got 3'], 400)]);
    Http::preventStrayRequests();

    simulationClient()->uploadDemand('butter-bun', UploadedFile::fake()->createWithContent('demand.csv', "date,demand\n2025-01-01,100\n"));
})->throws(SimulationServiceException::class, 'Need at least 5 rows, got 3');

function trainParams(): array
{
    return [
        'horizon' => 7, 'pmax' => 3, 'qmax' => 3, 'lstm_window' => 14,
        'n_layers' => 2, 'train_split' => 0.6, 'seed' => 0,
    ];
}

function trainResponsePayload(): array
{
    $metrics = fn (float $mae) => [
        'mae' => $mae, 'rmse' => $mae + 0.1, 'mape_conditional' => 9.27,
        'mape_coverage' => 0.8, 'wape' => 10.87, 'mase' => 1.1,
    ];

    return [
        'line_id' => 'butter-bun',
        'horizon' => 7,
        'arima_order' => ['p' => 1, 'd' => 0, 'q' => 1, 'AIC' => 512.5, 'BIC' => 525.0],
        'metrics' => ['arima' => $metrics(2.4), 'lstm' => $metrics(3.1), 'ensemble' => $metrics(2.2)],
        'ensemble_weights' => ['wA' => 0.6, 'wL' => 0.4, 'method' => 'min_var', 'varA' => 5.76, 'varL' => 9.61, 'cov' => 4.0, 'E_A' => 2.4, 'E_L' => 3.1],
        'forecasts' => [
            'line_id' => 'butter-bun',
            'horizon' => 7,
            'dates' => ['2025-09-02'],
            'y_arima' => [108.5],
            'y_lstm' => [111.5],
            'y_ensemble' => [109.5],
            'e_alpha' => 12.5,
        ],
        'artifacts' => [],
    ];
}

test('trainForecast sends train params and returns response', function () {
    Http::fake(['*/forecast/train' => Http::response(trainResponsePayload(), 200)]);
    Http::preventStrayRequests();

    $result = simulationClient()->trainForecast('butter-bun', trainParams());

    expect($result['arima_order']['p'])->toBe(1)
        ->and($result['ensemble_weights']['wA'])->toBe(0.6)
        ->and($result['forecasts']['y_ensemble'][0])->toBe(109.5);
    Http::assertSent(function ($request) {
        return $request->data()['pmax'] === 3 && $request->data()['lstm_window'] === 14
            && array_keys($request->data()) === ['horizon', 'pmax', 'qmax', 'lstm_window', 'n_layers', 'train_split', 'seed'];
    });
});

test('trainForecast returns null when the line does not exist', function () {
    Http::fake(['*/forecast/train' => Http::response(['detail' => 'Line not found'], 404)]);
    Http::preventStrayRequests();

    expect(simulationClient()->trainForecast('missing', trainParams()))->toBeNull();
});

test('trainForecast throws with the service detail on a bad request', function () {
    Http::fake(['*/forecast/train' => Http::response(['detail' => 'No cleaned dataset, upload CSV first via POST /demand/upload'], 400)]);
    Http::preventStrayRequests();

    simulationClient()->trainForecast('butter-bun', trainParams());
})->throws(SimulationServiceException::class, 'No cleaned dataset');

test('trainForecast throws unavailable when the service is unreachable', function () {
    Http::fake(fn () => throw new ConnectionException('Connection timed out'));
    Http::preventStrayRequests();

    simulationClient()->trainForecast('butter-bun', trainParams());
})->throws(SimulationServiceException::class, 'Layanan simulasi tidak tersedia.');

function planPayload(): array
{
    return [
        'target_yield' => null,
        'target_source' => 'forecast',
        'S' => 0,
        'I' => 50,
        'batch' => null,
        'alpha' => 0.9,
        'forecast_horizon' => 7,
    ];
}

function planResponsePayload(): array
{
    return [
        'line_id' => 'butter-bun',
        'target_yield' => 820,
        'result_yield' => 825,
        'gap' => 5,
        'toper' => 7.4,
        'cost' => 18450,
        'xl' => [2, 1, 2, 1, 1, 1],
        'xm' => [2, 1, 2, 1, 1, 1],
        'Lact' => 18,
        'Mact' => 11,
    ];
}

test('runPlan sends plan payload and returns response', function () {
    Http::fake(['*/plan' => Http::response(planResponsePayload(), 200)]);
    Http::preventStrayRequests();

    $result = simulationClient()->runPlan('butter-bun', planPayload());

    expect($result['target_yield'])->toBe(820)
        ->and($result['gap'])->toBe(5);
    Http::assertSent(function ($request) {
        return str_contains($request->url(), '/lines/butter-bun/plan')
            && $request->method() === 'POST'
            && $request->data()['target_source'] === 'forecast'
            && array_key_exists('target_yield', $request->data())
            && $request->data()['target_yield'] === null
            && $request->data()['batch'] === null;
    });
});

test('runPlan returns null when the line does not exist', function () {
    Http::fake(['*/plan' => Http::response(['detail' => 'Line not found'], 404)]);
    Http::preventStrayRequests();

    expect(simulationClient()->runPlan('missing', planPayload()))->toBeNull();
});

test('runPlan throws with the service detail on a bad request', function () {
    Http::fake(['*/plan' => Http::response(['detail' => 'No forecast, train first'], 400)]);
    Http::preventStrayRequests();

    simulationClient()->runPlan('butter-bun', planPayload());
})->throws(SimulationServiceException::class, 'No forecast, train first');

test('runPlan flattens 422 list detail into loc and msg', function () {
    Http::fake([
        '*/plan' => Http::response([
            'detail' => [
                ['loc' => ['body', 'batch'], 'msg' => 'Input should be greater than or equal to 1'],
            ],
        ], 422),
    ]);
    Http::preventStrayRequests();

    simulationClient()->runPlan('butter-bun', planPayload());
})->throws(SimulationServiceException::class, 'body.batch: Input should be greater than or equal to 1');

test('runPlan throws unavailable when the service is unreachable', function () {
    Http::fake(fn () => throw new ConnectionException('Connection timed out'));
    Http::preventStrayRequests();

    simulationClient()->runPlan('butter-bun', planPayload());
})->throws(SimulationServiceException::class, 'Layanan simulasi tidak tersedia.');

test('toTarget sends null batch when batch is null', function () {
    Http::fake(['*/forecast/to-target' => Http::response(['Q_star_batch' => 700], 200)]);
    Http::preventStrayRequests();

    $result = simulationClient()->toTarget('butter-bun', batch: null);

    expect($result['Q_star_batch'])->toBe(700);
    Http::assertSent(fn ($r) => array_key_exists('batch', $r->data()) && $r->data()['batch'] === null);
});

test('toTarget throws with the service detail on a bad request', function () {
    Http::fake(['*/forecast/to-target' => Http::response(['detail' => 'No forecast, train first'], 400)]);
    Http::preventStrayRequests();

    simulationClient()->toTarget('butter-bun', batch: null);
})->throws(SimulationServiceException::class, 'No forecast, train first');

test('forecastMetrics returns metrics and forecasts', function () {
    Http::fake(['*/forecast/metrics' => Http::response([
        'arima' => ['mae' => 2.4],
        'ensemble' => ['mae' => 2.2],
        'ensemble_weights' => ['wA' => 0.6, 'wL' => 0.4, 'method' => 'inverse_error'],
        'forecasts' => ['y_ensemble' => [109.5]],
    ], 200)]);
    Http::preventStrayRequests();

    $result = simulationClient()->forecastMetrics('butter-bun');

    expect($result['ensemble']['mae'])->toBe(2.2)
        ->and($result['forecasts']['y_ensemble'][0])->toBe(109.5);
});

test('forecastMetrics returns null when no forecast has been trained', function () {
    Http::fake(['*/forecast/metrics' => Http::response(['detail' => 'No forecast metrics, train first'], 404)]);
    Http::preventStrayRequests();

    expect(simulationClient()->forecastMetrics('butter-bun'))->toBeNull();
});

/** @return array<string, mixed> */
function grandConfigPayload(): array
{
    return [
        'name' => 'butter-bun-line',
        'processes' => [
            [
                'rho' => 3200, 'alpha' => 7, 'beta' => 91, 'tau_ut' => 0, 'tau_bt' => 1,
                't_ut' => 0, 't_bt' => 1, 't_set' => 0.1, 'Mmax' => 3, 'Mmin' => 1,
                'Mlabor' => 0, 'Lmax' => 3, 'Lmin' => 1, 'Lm' => 1, 'Omega_l' => 0,
                'Omega_lom' => 1, 'Omega_lmi' => 0, 'CMdaily' => 80,
            ],
        ],
        'CLdaily' => 300.0,
        'Tmax' => 18.0,
        'Rmin' => 900,
        'Rmax' => 1700,
        'train_n_samples' => 1000,
        'train_splits' => [0.25, 0.5, 0.75],
    ];
}

test('updateLine puts the bare grand config and returns the train response', function () {
    Http::fake(['*/lines/butter-bun' => Http::response([
        'line_id' => 'butter-bun',
        'train' => ['line_id' => 'butter-bun', 'n_samples' => 1000],
    ], 200)]);
    Http::preventStrayRequests();

    $result = simulationClient()->updateLine('butter-bun', grandConfigPayload());

    expect($result['line_id'])->toBe('butter-bun')
        ->and($result['train']['n_samples'])->toBe(1000);
    Http::assertSent(function ($request) {
        return str_contains($request->url(), '/lines/butter-bun')
            && $request->method() === 'PUT'
            && ! array_key_exists('config', $request->data())
            && array_keys($request->data()) === ['name', 'processes', 'CLdaily', 'Tmax', 'Rmin', 'Rmax', 'train_n_samples', 'train_splits']
            && $request->data()['name'] === 'butter-bun-line'
            && $request->data()['Rmax'] === 1700;
    });
});

test('updateLine flattens 422 list detail into loc and msg', function () {
    Http::fake([
        '*/lines/butter-bun' => Http::response([
            'detail' => [
                ['loc' => ['body', 'name'], 'msg' => 'String should have at least 1 character(s)'],
                ['loc' => ['body', 'Rmin'], 'msg' => 'Input should be greater than or equal to 0'],
            ],
        ], 422),
    ]);
    Http::preventStrayRequests();

    simulationClient()->updateLine('butter-bun', grandConfigPayload());
})->throws(SimulationServiceException::class, 'body.name: String should have at least 1 character(s); body.Rmin: Input should be greater than or equal to 0');

test('updateLine throws with the service detail on a training failure', function () {
    Http::fake(['*/lines/butter-bun' => Http::response(['detail' => 'Training failed after update: boom'], 500)]);
    Http::preventStrayRequests();

    simulationClient()->updateLine('butter-bun', grandConfigPayload());
})->throws(SimulationServiceException::class, 'Training failed after update: boom');

test('updateLine throws unavailable when the service is unreachable', function () {
    Http::fake(fn () => throw new ConnectionException('Connection timed out'));
    Http::preventStrayRequests();

    simulationClient()->updateLine('butter-bun', grandConfigPayload());
})->throws(SimulationServiceException::class, 'Layanan simulasi tidak tersedia.');

test('staffingsSample returns the server count and sample verbatim', function () {
    Http::fake([
        '*/lines/butter-bun/staffings' => Http::response([
            'count' => 37,
            'sample' => [['xl' => [1, 2, 3], 'xm' => [0, 1, 0]]],
        ], 200),
    ]);
    Http::preventStrayRequests();

    expect(simulationClient()->staffingsSample('butter-bun'))
        ->toMatchArray(['count' => 37, 'sample' => [['xl' => [1, 2, 3], 'xm' => [0, 1, 0]]]]);
});

test('staffingsSample returns null when the line does not exist', function () {
    Http::fake(['*/lines/missing/staffings' => Http::response(['detail' => 'Line not found'], 404)]);
    Http::preventStrayRequests();

    expect(simulationClient()->staffingsSample('missing'))->toBeNull();
});

test('staffingsSample throws on a server error', function () {
    Http::fake(['*/lines/butter-bun/staffings' => Http::response(['detail' => 'boom'], 500)]);
    Http::preventStrayRequests();

    simulationClient()->staffingsSample('butter-bun');
})->throws(SimulationServiceException::class);
