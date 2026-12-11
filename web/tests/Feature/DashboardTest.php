<?php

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

function dashboardLinePayload(): array
{
    return [
        'line_id' => 'butter-bun',
        'config' => ['name' => 'Roti Manis', 'Tmax' => 8],
        'trained' => true,
    ];
}

function dashboardSeriesPayload(bool $dataset = true, bool $forecast = true): array
{
    if (! $dataset) {
        return [
            'line_id' => 'butter-bun',
            'weeks' => 12,
            'dataset_exists' => false,
            'forecast_exists' => false,
            'forecast_horizon' => 0,
            'e_alpha' => 0,
            'dates' => [],
            'actual' => [],
            'forecast' => [],
            'lower' => [],
            'upper' => [],
        ];
    }

    $actual = array_fill(0, 14, 100.0);
    $forecastValues = [120.0, 121.0, 122.0, 123.0, 124.0, 125.0, 126.0];
    $forecastDates = ['2025-01-15', '2025-01-16', '2025-01-17', '2025-01-18', '2025-01-19', '2025-01-20', '2025-01-21'];
    $forecastArrays = $forecast ? $forecastValues : [];
    $forecastDates = $forecast ? $forecastDates : [];

    return [
        'line_id' => 'butter-bun',
        'weeks' => 12,
        'dataset_exists' => true,
        'forecast_exists' => $forecast,
        'forecast_horizon' => $forecast ? 7 : 0,
        'e_alpha' => $forecast ? 10.0 : 0,
        'dates' => array_merge(
            array_map(fn (int $i) => sprintf('2025-01-%02d', $i + 1), range(0, 13)),
            $forecastDates,
        ),
        'actual' => array_merge($actual, array_fill(0, count($forecastArrays), null)),
        'forecast' => array_merge(array_fill(0, 14, null), $forecastArrays),
        'lower' => array_merge(array_fill(0, 14, null), array_map(fn (float $v) => max(0, $v - 10), $forecastArrays)),
        'upper' => array_merge(array_fill(0, 14, null), array_map(fn (float $v) => $v + 10, $forecastArrays)),
    ];
}

function dashboardTargetPayload(): array
{
    return [
        'line_id' => 'butter-bun',
        'Dhat' => 861,
        'e_alpha' => 10,
        'Q_star_deterministic' => 811,
        'Q_star_batch' => 820,
        'S' => 0,
        'I' => 50,
        'batch' => 20,
        'alpha' => 0.9,
        'daily_breakdown' => null,
        'pi_day' => null,
    ];
}

function dashboardPlanPayload(): array
{
    return [
        'target_yield' => 820,
        'result_yield' => 825,
        'gap' => 5,
        'toper' => 7.4,
        'cost' => 18450,
        'xl' => [2, 1, 2, 1, 1, 1],
        'xm' => [2, 1, 2, 1, 1, 1],
        'Lact' => 18,
        'Mact' => 11,
        'created_at' => '2025-09-01 09:42:00',
    ];
}

it('shows the service unavailable state when the simulation service is unreachable', function () {
    Http::fake(fn () => throw new ConnectionException('Connection refused'));

    $this->get('/dashboard')
        ->assertOk()
        ->assertSee('Layanan simulasi tidak tersedia')
        ->assertSee('Coba lagi');
});

it('shows the page-level empty state when the line is missing', function () {
    Http::fake([
        'sim.test/lines/butter-bun' => Http::response(['detail' => 'Line not found'], 404),
    ]);

    $this->get('/dashboard')
        ->assertOk()
        ->assertSee('Line produksi belum dikonfigurasi')
        ->assertDontSee('Prediksi Permintaan');
});

it('shows the page-level empty state when the demand dataset is missing', function () {
    Http::fake([
        'sim.test/lines/butter-bun' => Http::response(dashboardLinePayload()),
        'sim.test/lines/butter-bun/demand/series*' => Http::response(dashboardSeriesPayload(dataset: false)),
    ]);

    $this->get('/dashboard')
        ->assertOk()
        ->assertSee('Belum ada data permintaan')
        ->assertSee('Unggah Data Permintaan')
        ->assertDontSee('Prediksi Permintaan');
});

it('shows the dashboard with per-card empty states when forecast is missing', function () {
    Http::fake([
        'sim.test/lines/butter-bun' => Http::response(dashboardLinePayload()),
        'sim.test/lines/butter-bun/demand/series*' => Http::response(dashboardSeriesPayload(forecast: false)),
        'sim.test/lines/butter-bun/plan/latest' => Http::response([], 404),
    ]);

    $this->get('/dashboard')
        ->assertOk()
        ->assertSee('Prediksi Permintaan')
        ->assertSee('Forecast belum dilatih')
        ->assertSee('Belum ada rekomendasi produksi')
        ->assertSee(route('demand-forecasting.index'), false)
        ->assertSee('Latih Forecasting')
        ->assertSee('Latih forecasting')
        ->assertDontSee(route('features.show', 'demand-forecasting'), false)
        ->assertDontSee('/features/demand-forecasting', false)
        ->assertDontSee('LAYAK');
});

it('renders forecast KPI values and the chart when a forecast exists', function () {
    Http::fake([
        'sim.test/lines/butter-bun' => Http::response(dashboardLinePayload()),
        'sim.test/lines/butter-bun/demand/series*' => Http::response(dashboardSeriesPayload()),
        'sim.test/lines/butter-bun/forecast/to-target' => Http::response(dashboardTargetPayload()),
        'sim.test/lines/butter-bun/plan/latest' => Http::response([], 404),
    ]);

    $this->get('/dashboard')
        ->assertOk()
        ->assertSee('861')
        ->assertSee('820')
        ->assertSee('23,0%')
        ->assertSee('Tren Permintaan &amp; Prediksi', false)
        ->assertSee('Menunggu rencana');
});

it('renders the latest plan recommendation from the session', function () {
    Http::fake([
        'sim.test/lines/butter-bun' => Http::response(dashboardLinePayload()),
        'sim.test/lines/butter-bun/demand/series*' => Http::response(dashboardSeriesPayload()),
        'sim.test/lines/butter-bun/forecast/to-target' => Http::response(dashboardTargetPayload()),
        'sim.test/lines/butter-bun/plan/latest' => Http::response([], 404),
    ]);

    $this->withSession(['latest_plan' => dashboardPlanPayload()])
        ->get('/dashboard')
        ->assertOk()
        ->assertSee('Rekomendasi Produksi Terakhir')
        ->assertSee('LAYAK')
        ->assertSee('Rp 18,45jt')
        ->assertSee('7,4 jam')
        ->assertSee('18')
        ->assertSee('11');
});

it('marks a recommendation as TIDAK LAYAK when the yield gap exceeds tolerance', function () {
    Http::fake([
        'sim.test/lines/butter-bun' => Http::response(dashboardLinePayload()),
        'sim.test/lines/butter-bun/demand/series*' => Http::response(dashboardSeriesPayload()),
        'sim.test/lines/butter-bun/forecast/to-target' => Http::response(dashboardTargetPayload()),
        'sim.test/lines/butter-bun/plan/latest' => Http::response([], 404),
    ]);

    $plan = dashboardPlanPayload();
    $plan['gap'] = 120;

    $this->withSession(['latest_plan' => $plan])
        ->get('/dashboard')
        ->assertOk()
        ->assertSee('TIDAK LAYAK');
});

it('renders the latest plan from the simulation service without a session', function () {
    Http::fake([
        'sim.test/lines/butter-bun' => Http::response(dashboardLinePayload()),
        'sim.test/lines/butter-bun/demand/series*' => Http::response(dashboardSeriesPayload()),
        'sim.test/lines/butter-bun/forecast/to-target' => Http::response(dashboardTargetPayload()),
        'sim.test/lines/butter-bun/plan/latest' => Http::response(dashboardPlanPayload()),
    ]);

    $this->get('/dashboard')
        ->assertOk()
        ->assertSee('LAYAK')
        ->assertSee('Rp 18,45jt');
});

it('marks a recommendation TIDAK LAYAK when duration exceeds the maximum hours', function () {
    Http::fake([
        'sim.test/lines/butter-bun' => Http::response(dashboardLinePayload()),
        'sim.test/lines/butter-bun/demand/series*' => Http::response(dashboardSeriesPayload()),
        'sim.test/lines/butter-bun/forecast/to-target' => Http::response(dashboardTargetPayload()),
        'sim.test/lines/butter-bun/plan/latest' => Http::response([], 404),
    ]);

    $plan = dashboardPlanPayload();
    $plan['toper'] = 9.0;

    $this->withSession(['latest_plan' => $plan])
        ->get('/dashboard')
        ->assertOk()
        ->assertSee('TIDAK LAYAK');
});

it('returns 404 for the dropped profil placeholder and serves profil instead', function () {
    $this->get('/features/profil')
        ->assertNotFound();

    $this->get('/profil')
        ->assertOk()
        ->assertSee('Profil &amp; Pengaturan', false);
});
