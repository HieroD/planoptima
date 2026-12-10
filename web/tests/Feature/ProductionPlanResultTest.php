<?php

use App\Enums\PlanStatus;
use App\Models\ProductionLine;
use App\Models\ProductionPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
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

function resultLinePayload(array $processes = []): array
{
    return [
        'line_id' => 'butter-bun',
        'config' => [
            'name' => 'butter-bun-line',
            'Tmax' => 8,
            'Rmin' => 500,
            'Rmax' => 5000,
            'processes' => $processes,
        ],
        'trained' => true,
    ];
}

function resultProcesses(int $count = 6): array
{
    return array_map(
        fn (int $index): array => [
            'Lmin' => 1,
            'Lmax' => 5,
            'Mmin' => 0,
            'Mmax' => $index === 3 ? 0 : 5,
        ],
        range(0, $count - 1),
    );
}

function resultFakeLine(array $processes = []): void
{
    Http::fake([
        'sim.test/lines/butter-bun' => Http::response(resultLinePayload($processes === [] ? resultProcesses() : $processes), 200),
    ]);
}

function resultFakeLatestPlan(array $payload, int $status = 200): void
{
    Http::fake([
        'sim.test/lines/butter-bun/plan/latest' => Http::response($payload, $status),
    ]);
}

function resultApiPlan(array $overrides = []): array
{
    return array_merge([
        'line_id' => 'butter-bun',
        'target_yield' => 2421,
        'result_yield' => 2425,
        'gap' => 4,
        'toper' => 7.4,
        'cost' => 18450,
        'xl' => [2, 1, 1, 3, 4, 1],
        'xm' => [2, 1, 0, 0, 0, 1],
        'Lact' => 18,
        'Mact' => 11,
        'ann_predicted_yield' => 2420.5,
        'ann_predicted_toper' => 7.5,
        'fitness_history' => [100.0, 50.0],
        'created_at' => '2025-12-01T09:42:00+00:00',
    ], $overrides);
}

function resultSeedLine(): ProductionLine
{
    return ProductionLine::factory()->create(['line_id' => 'butter-bun']);
}

function resultSeedDbPlan(array $overrides = []): ProductionPlan
{
    $line = $overrides['production_line_id'] ?? null;

    if ($line instanceof ProductionLine) {
        $overrides['production_line_id'] = $line->id;
    }

    if (! isset($overrides['production_line_id'])) {
        $overrides['production_line_id'] = ProductionLine::factory()->create(['line_id' => 'butter-bun'])->id;
    }

    return ProductionPlan::factory()->create(array_merge([
        'forecast_run_id' => null,
        'target_source' => 'manual',
        'name' => 'Skenario Lebaran',
        'target_yield' => 2421,
        'result_yield' => 2425,
        'gap' => 4,
        'toper' => 7.4,
        'cost' => 18450,
        'xl' => [2, 1, 1, 3, 4, 1],
        'xm' => [2, 1, 0, 0, 0, 1],
        'Lact' => 18,
        'Mact' => 11,
        'status' => PlanStatus::Layak,
    ], $overrides));
}

it('shows a database plan with target, result, signed gap, full cost and staffing totals', function () {
    resultFakeLine();
    $line = resultSeedLine();
    $plan = resultSeedDbPlan(['production_line_id' => $line]);

    $this->get('/hasil-optimasi')
        ->assertOk()
        ->assertSee('Hasil Optimasi')
        ->assertSee('Skenario Lebaran')
        ->assertSee('2.421')
        ->assertSee('2.425')
        ->assertSee('Rp18.450.000', false)
        ->assertSee('18 pekerja')
        ->assertSee('11 mesin')
        ->assertSee('LAYAK');
});

it('passes the padded chart payload to the view', function () {
    resultFakeLine();
    $line = resultSeedLine();
    resultSeedDbPlan(['production_line_id' => $line]);

    $this->get('/hasil-optimasi')
        ->assertOk()
        ->assertViewHas('staffingChartPayload', fn (array $payload): bool => $payload['labels'] === ['P1', 'P2', 'P3', 'P4', 'P5', 'P6']
            && $payload['xl'] === [2, 1, 1, 3, 4, 1]
            && $payload['xm'] === [2, 1, 0, 0, 0, 1]);
});

it('renders from the api when no database plan exists and shows the ann small print', function () {
    resultFakeLine();
    resultFakeLatestPlan(resultApiPlan());

    $this->get('/hasil-optimasi')
        ->assertOk()
        ->assertSee('2.421')
        ->assertSee('Rp18.450.000', false)
        ->assertSee('LAYAK')
        ->assertSee('Prediksi ANN')
        ->assertViewHas('source', 'api')
        ->assertViewHas('state', 'ready');
});

it('shows the empty state with a cta when nothing exists anywhere', function () {
    resultFakeLine();
    resultFakeLatestPlan(['detail' => 'No plan yet'], 404);

    $this->get('/hasil-optimasi')
        ->assertOk()
        ->assertSee('Belum ada rencana optimasi')
        ->assertSee(route('rencana-produksi.index'), false)
        ->assertViewHas('state', 'empty');
});

it('shows an unavailable state distinct from empty when the simulation service is down', function () {
    Http::fake(fn () => throw new ConnectionException('Connection refused'));

    $this->get('/hasil-optimasi')
        ->assertOk()
        ->assertSee('Layanan simulasi tidak tersedia')
        ->assertDontSee('Belum ada rencana optimasi')
        ->assertViewHas('state', 'unavailable');
});

it('still renders a database plan when the line lookup fails, with bounds unavailable', function () {
    Http::fake([
        'sim.test/lines/butter-bun' => Http::response(['detail' => 'boom'], 500),
    ]);

    $line = resultSeedLine();
    resultSeedDbPlan(['production_line_id' => $line]);

    $this->get('/hasil-optimasi')
        ->assertOk()
        ->assertSee('2.421')
        ->assertSee('LAYAK')
        ->assertSee('Tidak tersedia')
        ->assertViewHas('feasible', true);
});

it('shows a negative signed gap and layak when the absolute gap percent is within tolerance', function () {
    resultFakeLine();
    $line = resultSeedLine();
    resultSeedDbPlan(['production_line_id' => $line, 'gap' => -4, 'result_yield' => 2425]);

    $this->get('/hasil-optimasi')
        ->assertOk()
        ->assertSee('-4')
        ->assertSee('LAYAK');
});

it('shows a station violation note when a machine count exceeds its bound', function () {
    resultFakeLine(resultProcesses());
    $line = resultSeedLine();
    resultSeedDbPlan(['production_line_id' => $line, 'xm' => [2, 1, 0, 1, 0, 1]]);

    $this->get('/hasil-optimasi')
        ->assertOk()
        ->assertSee('P4')
        ->assertSee('melebihi batas');
});

it('shows a station violation note when a worker count is below its bound', function () {
    $processes = resultProcesses();
    $processes[4]['Lmin'] = 5;
    resultFakeLine($processes);
    $line = resultSeedLine();
    resultSeedDbPlan(['production_line_id' => $line]);

    $this->get('/hasil-optimasi')
        ->assertOk()
        ->assertSee('P5')
        ->assertSee('di bawah batas');
});

it('marks a plan tidak layak when toper exceeds the line maximum', function () {
    resultFakeLine();
    $line = resultSeedLine();
    resultSeedDbPlan(['production_line_id' => $line, 'toper' => 9.0, 'status' => PlanStatus::TidakLayak]);

    $this->get('/hasil-optimasi')
        ->assertOk()
        ->assertSee('TIDAK LAYAK');
});

it('pads unequal xl and xm lengths without crashing', function () {
    resultFakeLine(resultProcesses(3));
    $line = resultSeedLine();
    resultSeedDbPlan(['production_line_id' => $line, 'xl' => [2, 1, 1], 'xm' => [2, 1]]);

    $this->get('/hasil-optimasi')
        ->assertOk()
        ->assertViewHas('staffingChartPayload', function (array $payload): bool {
            return $payload['labels'] === ['P1', 'P2', 'P3']
                && $payload['xl'] === [2, 1, 1]
                && $payload['xm'] === [2, 1, null];
        });
});

it('degrades station bounds to unavailable when processes are shorter than xl', function () {
    resultFakeLine(resultProcesses(2));
    $line = resultSeedLine();
    resultSeedDbPlan(['production_line_id' => $line, 'xl' => [2, 1, 1, 3], 'xm' => [2, 1, 0, 0]]);

    $this->get('/hasil-optimasi')
        ->assertOk()
        ->assertSee('Tidak tersedia')
        ->assertViewHas('stations', function (array $stations): bool {
            return ($stations[2]['boundsAvailable'] ?? null) === false
                && ($stations[0]['boundsAvailable'] ?? null) === true;
        });
});

it('ignores a newer plan belonging to another line', function () {
    resultFakeLine();
    resultFakeLatestPlan(['detail' => 'No plan yet'], 404);

    $ownLine = resultSeedLine();
    $otherLine = ProductionLine::factory()->create(['line_id' => 'other-line']);
    resultSeedDbPlan(['production_line_id' => $ownLine, 'target_yield' => 1000, 'result_yield' => 1000]);
    resultSeedDbPlan(['production_line_id' => $otherLine, 'target_yield' => 9999, 'result_yield' => 9999]);

    $this->get('/hasil-optimasi')
        ->assertOk()
        ->assertSee('1.000')
        ->assertDontSee('9.999');
});

it('shows a neutral badge for a pending database plan', function () {
    resultFakeLine();
    $line = resultSeedLine();
    resultSeedDbPlan(['production_line_id' => $line, 'status' => PlanStatus::Pending]);

    $this->get('/hasil-optimasi')
        ->assertOk()
        ->assertSee('MENUNGGU')
        ->assertViewHas('feasible', null);
});

it('does not render demo staffing numbers in the empty state', function () {
    resultFakeLine();
    resultFakeLatestPlan(['detail' => 'No plan yet'], 404);

    $response = $this->get('/hasil-optimasi')
        ->assertOk()
        ->assertSee('Belum ada rencana optimasi')
        ->assertDontSee('Konfigurasi Sumber Daya Optimal');

    expect($response->viewData('staffingChartPayload')['labels'])->toBe([]);
});

it('renders zero counts and bound ranges in the staffing table', function () {
    resultFakeLine();
    $line = resultSeedLine();
    resultSeedDbPlan(['production_line_id' => $line, 'xl' => [2, 0, 1, 3, 4, 1], 'xm' => [2, 1, 0, 0, 0, 1]]);

    $this->get('/hasil-optimasi')
        ->assertOk()
        ->assertSee('Konfigurasi Sumber Daya Optimal')
        ->assertSee('0 orang')
        ->assertSee('0 unit', false)
        ->assertSee('batas 1–5', false);
});

it('shows unavailable status in the staffing table when bounds are missing', function () {
    Http::fake([
        'sim.test/lines/butter-bun' => Http::response(['detail' => 'boom'], 500),
    ]);

    $line = resultSeedLine();
    resultSeedDbPlan(['production_line_id' => $line]);

    $this->get('/hasil-optimasi')
        ->assertOk()
        ->assertSee('Tidak tersedia');
});

it('does not create a production line when a get request finds none', function () {
    resultFakeLine();
    resultFakeLatestPlan(resultApiPlan());

    $this->get('/hasil-optimasi')->assertOk();

    expect(ProductionLine::count())->toBe(0);
});

it('downloads the spk pdf for a seeded database plan without any http call', function () {
    Http::fake();
    $line = resultSeedLine();
    resultSeedDbPlan(['production_line_id' => $line]);

    Carbon::setTestNow('2026-12-10 09:42:05');

    $response = $this->get('/hasil-optimasi/spk');

    Carbon::setTestNow();

    $response->assertOk();
    expect($response->headers->get('Content-Type'))->toContain('application/pdf');
    expect($response->headers->get('Content-Disposition'))->toContain('spk-butter-bun-20261210-094205.pdf');
    expect($response->getContent())->toStartWith('%PDF-');

    Http::assertNothingSent();
});

it('downloads the spk pdf from the api latest plan when no database plan exists', function () {
    resultFakeLatestPlan(resultApiPlan());

    $response = $this->get('/hasil-optimasi/spk');

    $response->assertOk();
    expect($response->headers->get('Content-Type'))->toContain('application/pdf');
    expect($response->getContent())->toStartWith('%PDF-');
});

it('redirects to hasil optimasi when the simulation service is unavailable', function () {
    Http::fake(fn () => throw new ConnectionException('Connection refused'));

    $this->get('/hasil-optimasi/spk')
        ->assertRedirect(route('hasil-optimasi.index'))
        ->assertSessionHasErrors('spk');
});

it('keeps the spk view standalone without app chrome or vite assets', function () {
    $source = file_get_contents(resource_path('views/spk.blade.php'));

    expect($source)
        ->toContain('Surat Perintah Kerja (SPK)')
        ->toContain('config(\'planoptima.facility_name\')')
        ->not->toContain('x-layouts.app')
        ->not->toContain('@vite')
        ->not->toContain('<script');
});

it('redirects to hasil optimasi with an error flash when no plan exists anywhere', function () {
    resultFakeLatestPlan(['detail' => 'No plan yet'], 404);

    $this->get('/hasil-optimasi/spk')
        ->assertRedirect(route('hasil-optimasi.index'))
        ->assertSessionHasErrors('spk');
});
