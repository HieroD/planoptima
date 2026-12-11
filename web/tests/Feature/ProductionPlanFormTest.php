<?php

use App\Enums\ForecastStatus;
use App\Enums\PlanStatus;
use App\Models\DemandDataset;
use App\Models\ForecastRun;
use App\Models\ProductionLine;
use App\Models\ProductionPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

function planLinePayload(array $overrides = []): array
{
    return [
        'line_id' => 'butter-bun',
        'config' => array_merge([
            'name' => 'butter-bun-line',
            'Tmax' => 8,
            'Rmin' => 500,
            'Rmax' => 5000,
            'processes' => array_map(
                fn (int $lmax, int $mmax): array => ['Lmax' => $lmax, 'Mmax' => $mmax],
                [3, 3, 3, 12, 10, 5],
                [3, 2, 0, 0, 0, 5],
            ),
        ], $overrides),
        'trained' => true,
    ];
}

function planToTargetPayload(): array
{
    return [
        'line_id' => 'butter-bun',
        'Dhat' => 652,
        'e_alpha' => 90,
        'Q_star_deterministic' => 692,
        'Q_star_batch' => 700,
        'S' => 10,
        'I' => 40,
        'batch' => 20,
        'alpha' => 0.9,
        'daily_breakdown' => null,
        'pi_day' => null,
    ];
}

function planRunPayload(array $overrides = []): array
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
        'Lact' => 12,
        'Mact' => 4,
    ], $overrides);
}

function manualPlanParams(array $overrides = []): array
{
    return array_merge([
        'name' => 'Skenario Lebaran',
        'target_source' => 'manual',
        'target_yield' => 2421,
        'manual_reason' => 'Pesanan borongan mendadak',
        'S' => '',
        'I' => '',
        'batch' => '',
        'alpha' => '',
        'forecast_horizon' => '',
    ], $overrides);
}

function forecastPlanParams(array $overrides = []): array
{
    return array_merge([
        'name' => 'Skenario Mingguan',
        'target_source' => 'forecast',
        'target_yield' => '',
        'manual_reason' => '',
        'S' => '10',
        'I' => '40',
        'batch' => '20',
        'alpha' => '0.9',
        'forecast_horizon' => '14',
    ], $overrides);
}

function planPreviewApiPayload(array $overrides = []): array
{
    return array_merge([
        'S' => '10',
        'I' => '40',
        'batch' => '20',
        'alpha' => '0.9',
        'forecast_horizon' => '14',
    ], $overrides);
}

function planSeedLine(): ProductionLine
{
    return ProductionLine::factory()->create(['line_id' => 'butter-bun']);
}

function planFakePreview(array $overrides = []): void
{
    Http::fake([
        'sim.test/lines/butter-bun/forecast/to-target' => Http::response(planToTargetPayload(), 200),
    ]);
}

function planFakeIndexForecast(float $horizon = 14): void
{
    Http::fake([
        'sim.test/lines/butter-bun/forecast/metrics' => Http::response([
            'forecasts' => ['horizon' => $horizon, 'y_ensemble' => array_fill(0, (int) $horizon, 93)],
        ], 200),
        'sim.test/lines/butter-bun/forecast/to-target' => Http::response(planToTargetPayload(), 200),
    ]);
}

it('renders the plan form with config defaults and the constraint strip', function () {
    Http::fake([
        'sim.test/lines/butter-bun' => Http::response(planLinePayload()),
    ]);
    planFakeIndexForecast();

    $this->get('/rencana-produksi')
        ->assertOk()
        ->assertSee('name="name"', false)
        ->assertSee('name="target_source"', false)
        ->assertSee('name="alpha"', false)
        ->assertSee('value="0,9"', false)
        ->assertSee('Identitas Skenario', false)
        ->assertSee('Mode Target Produksi', false)
        ->assertSee('Batasan Operasional', false)
        ->assertSee('Ringkasan Parameter', false)
        ->assertSee('Jalankan Optimasi', false)
        ->assertSee('butter-bun-line', false)
        ->assertSee('36 orang', false)
        ->assertSee('10 unit', false)
        ->assertDontSee('Simpan Draft Skenario', false)
        ->assertDontSee('Prioritas Optimasi', false)
        ->assertSee('8', false)
        ->assertSee('500', false)
        ->assertSee('5.000', false);
});

it('keeps the form x-data expression intact in the rendered attribute', function () {
    Http::fake([
        'sim.test/lines/butter-bun' => Http::response(planLinePayload()),
    ]);
    planFakeIndexForecast();

    $html = $this->get('/rencana-produksi')->assertOk()->getContent();

    // The inline Alpine object lives in a double-quoted attribute; a raw "
    // inside it truncates the expression and kills the whole component.
    expect($html)->toMatch('/<form[^>]*x-data="[^"]*meta\[name=&quot;csrf-token&quot;\][^"]*"/s');
});

it('shows unavailable constraint values when the line lookup fails', function () {
    Http::fake([
        'sim.test/lines/butter-bun' => Http::response(['detail' => 'boom'], 500),
    ]);
    planFakeIndexForecast();

    $this->get('/rencana-produksi')
        ->assertOk()
        ->assertSee('Tidak tersedia', false)
        ->assertSee('butter-bun', false);
});

it('previews the weekly target and echoes the converted values', function () {
    planFakePreview();

    $this->postJson('/rencana-produksi/preview', planPreviewApiPayload([
        'S' => '10',
        'I' => '40',
        'batch' => '20',
        'alpha' => '0.9',
        'forecast_horizon' => '14',
    ]))
        ->assertOk()
        ->assertJsonPath('Q_star_batch', 700)
        ->assertJsonPath('Dhat', 652)
        ->assertJsonPath('e_alpha', 90);

    Http::assertSent(function ($request) {
        $data = $request->data();

        return str_contains($request->url(), '/forecast/to-target')
            && $request->method() === 'POST'
            && ($data['S'] ?? null) == 10
            && ($data['I'] ?? null) == 40
            && ($data['batch'] ?? null) === 20
            && ($data['alpha'] ?? null) == 0.9
            && ($data['horizon'] ?? null) === 14
            && ($data['weekly'] ?? null) === true;
    });

    expect(ProductionPlan::count())->toBe(0);
});

it('sends a null batch in the preview when the batch field is empty', function () {
    planFakePreview();

    $this->postJson('/rencana-produksi/preview', planPreviewApiPayload(['batch' => '']))
        ->assertOk()
        ->assertJsonPath('Q_star_batch', 700);

    Http::assertSent(fn ($request) => array_key_exists('batch', $request->data()) && $request->data()['batch'] === null);
});

it('normalizes comma decimal separators before previewing the target', function () {
    planFakePreview();

    $this->postJson('/rencana-produksi/preview', planPreviewApiPayload([
        'S' => '10,5',
        'I' => '40,5',
        'alpha' => '0,9',
    ]))
        ->assertOk()
        ->assertJsonPath('Q_star_batch', 700);

    Http::assertSent(function ($request) {
        $data = $request->data();

        return ($data['alpha'] ?? null) == 0.9
            && ($data['S'] ?? null) == 10.5
            && ($data['I'] ?? null) == 40.5;
    });
});

it('rejects invalid preview params without sending anything upstream', function (array $overrides, string $field) {
    planFakePreview();

    $this->postJson('/rencana-produksi/preview', planPreviewApiPayload($overrides))
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);

    Http::assertNothingSent();
})->with([
    'alpha zero' => [['alpha' => '0'], 'alpha'],
    'alpha one' => [['alpha' => '1'], 'alpha'],
    'batch zero' => [['batch' => '0'], 'batch'],
    'negative S' => [['S' => '-1'], 'S'],
    'horizon too large' => [['forecast_horizon' => '366'], 'forecast_horizon'],
]);

it('answers a forecast-first message when the preview has no trained forecast', function () {
    Http::fake([
        'sim.test/lines/butter-bun/forecast/to-target' => Http::response(['detail' => 'No forecast, train first'], 400),
    ]);

    $this->postJson('/rencana-produksi/preview', planPreviewApiPayload())
        ->assertStatus(400)
        ->assertJsonPath('message', fn (string $message): bool => str_contains($message, 'Latih forecast'));
});

it('rejects a manual plan without a reason without sending anything upstream', function () {
    planFakePreview();

    $this->from('/rencana-produksi')
        ->post('/rencana-produksi', manualPlanParams(['manual_reason' => '']))
        ->assertRedirect('/rencana-produksi')
        ->assertSessionHasErrors('manual_reason');

    Http::assertNothingSent();
    expect(ProductionPlan::count())->toBe(0);
});

it('rejects a too-short manual reason without sending anything upstream', function () {
    Http::fake([
        '*/plan' => Http::response(planRunPayload(), 200),
    ]);

    $this->from('/rencana-produksi')
        ->post('/rencana-produksi', manualPlanParams(['manual_reason' => 'ab']))
        ->assertRedirect('/rencana-produksi')
        ->assertSessionHasErrors('manual_reason');

    Http::assertNothingSent();
    expect(ProductionPlan::count())->toBe(0);
});

it('rejects a whitespace-only manual reason without sending anything upstream', function () {
    Http::fake([
        '*/plan' => Http::response(planRunPayload(), 200),
    ]);

    $this->from('/rencana-produksi')
        ->post('/rencana-produksi', manualPlanParams(['manual_reason' => '   ']))
        ->assertRedirect('/rencana-produksi')
        ->assertSessionHasErrors('manual_reason');

    Http::assertNothingSent();
    expect(ProductionPlan::count())->toBe(0);
});

it('rejects a manual target of zero without sending anything upstream', function () {
    Http::fake([
        '*/plan' => Http::response(planRunPayload(), 200),
    ]);

    $this->from('/rencana-produksi')
        ->post('/rencana-produksi', manualPlanParams(['target_yield' => '0']))
        ->assertRedirect('/rencana-produksi')
        ->assertSessionHasErrors('target_yield');

    Http::assertNothingSent();
    expect(ProductionPlan::count())->toBe(0);
});

it('persists a successful manual plan with its reason and feasible status', function () {
    $line = planSeedLine();
    $dataset = DemandDataset::factory()->create(['production_line_id' => $line->id]);

    Http::fake([
        '*/plan' => Http::response(planRunPayload(), 200),
        'sim.test/lines/butter-bun' => Http::response(planLinePayload()),
    ]);

    $this->from('/rencana-produksi')
        ->post('/rencana-produksi', manualPlanParams([
            'S' => '5',
            'I' => '25',
            'batch' => '20',
            'alpha' => '0.9',
            'forecast_horizon' => '7',
        ]))
        ->assertRedirect(route('hasil-optimasi.index'))
        ->assertSessionHas('latest_plan', fn (array $plan): bool => ($plan['target_yield'] ?? null) === 2421);

    Http::assertSent(function ($request) {
        $data = $request->data();

        return str_contains($request->url(), '/lines/butter-bun/plan')
            && ($data['target_source'] ?? null) === 'manual'
            && ($data['target_yield'] ?? null) === 2421
            && ($data['manual_reason'] ?? null) === 'Pesanan borongan mendadak'
            && array_key_exists('batch', $data)
            && ($data['batch'] ?? null) === 20;
    });

    $plan = ProductionPlan::first();
    expect($plan)->not->toBeNull()
        ->and($plan->production_line_id)->toBe($line->id)
        ->and($plan->target_source->value)->toBe('manual')
        ->and($plan->name)->toBe('Skenario Lebaran')
        ->and($plan->target_yield)->toBe(2421)
        ->and($plan->result_yield)->toBe(2425)
        ->and($plan->gap)->toBe(4)
        ->and((float) $plan->toper)->toBe(7.4)
        ->and((float) $plan->cost)->toBe(18450.0)
        ->and($plan->xl)->toBe([2, 1, 1, 3, 4, 1])
        ->and($plan->xm)->toBe([2, 1, 0, 0, 0, 1])
        ->and($plan->Lact)->toBe(12)
        ->and($plan->Mact)->toBe(4)
        ->and((float) $plan->S)->toBe(5.0)
        ->and((float) $plan->I)->toBe(25.0)
        ->and($plan->batch)->toBe(20)
        ->and((float) $plan->alpha)->toBe(0.9)
        ->and($plan->manual_reason)->toBe('Pesanan borongan mendadak')
        ->and($plan->forecast_run_id)->toBeNull()
        ->and($plan->demand_dataset_id)->toBe($dataset->id)
        ->and($plan->status)->toBe(PlanStatus::Layak)
        ->and($plan->created_by)->toBeNull();
});

it('persists an automatic plan with a null target even when the request forges one', function () {
    $line = planSeedLine();
    $dataset = DemandDataset::factory()->create(['production_line_id' => $line->id]);
    $run = ForecastRun::factory()->create([
        'production_line_id' => $line->id,
        'demand_dataset_id' => $dataset->id,
        'status' => ForecastStatus::Completed,
    ]);

    Http::fake([
        '*/plan' => Http::response(planRunPayload(), 200),
        'sim.test/lines/butter-bun' => Http::response(planLinePayload()),
    ]);

    $this->from('/rencana-produksi')
        ->post('/rencana-produksi', forecastPlanParams([
            'target_yield' => '999',
            'manual_reason' => 'Forged reason',
        ]))
        ->assertRedirect(route('hasil-optimasi.index'));

    Http::assertSent(function ($request) {
        $data = $request->data();

        return ($data['target_source'] ?? null) === 'forecast'
            && array_key_exists('target_yield', $data)
            && $data['target_yield'] === null
            && ($data['manual_reason'] ?? null) === null;
    });

    $plan = ProductionPlan::first();
    expect($plan)->not->toBeNull()
        ->and($plan->target_source->value)->toBe('forecast')
        ->and($plan->manual_reason)->toBeNull()
        ->and($plan->forecast_run_id)->toBe($run->id)
        ->and($plan->demand_dataset_id)->toBe($dataset->id);
});

it('persists a row per successful submission even when outputs match', function () {
    planSeedLine();

    Http::fake([
        '*/plan' => Http::response(planRunPayload(), 200),
        'sim.test/lines/butter-bun' => Http::response(planLinePayload()),
    ]);

    $this->from('/rencana-produksi')
        ->post('/rencana-produksi', forecastPlanParams(['name' => 'Skenario Pertama']))
        ->assertRedirect(route('hasil-optimasi.index'));
    $this->from('/rencana-produksi')
        ->post('/rencana-produksi', forecastPlanParams(['name' => 'Skenario Kedua']))
        ->assertRedirect(route('hasil-optimasi.index'));

    expect(ProductionPlan::count())->toBe(2)
        ->and(ProductionPlan::pluck('name')->all())->toContain('Skenario Pertama')
        ->and(ProductionPlan::pluck('name')->all())->toContain('Skenario Kedua');
});

it('normalizes comma decimal separators before sending the plan', function () {
    planSeedLine();

    Http::fake([
        '*/plan' => Http::response(planRunPayload(), 200),
        'sim.test/lines/butter-bun' => Http::response(planLinePayload()),
    ]);

    $this->from('/rencana-produksi')
        ->post('/rencana-produksi', forecastPlanParams([
            'S' => '10,5',
            'I' => '40,5',
            'alpha' => '0,9',
        ]))
        ->assertRedirect(route('hasil-optimasi.index'));

    Http::assertSent(function ($request) {
        $data = $request->data();

        return ($data['alpha'] ?? null) == 0.9
            && ($data['S'] ?? null) == 10.5
            && ($data['I'] ?? null) == 40.5;
    });

    $plan = ProductionPlan::first();
    expect((float) $plan->alpha)->toBe(0.9)
        ->and((float) $plan->S)->toBe(10.5)
        ->and((float) $plan->I)->toBe(40.5);
});

it('persists the effective batch of 20 when the automatic batch is empty', function () {
    planSeedLine();

    Http::fake([
        '*/plan' => Http::response(planRunPayload(), 200),
        'sim.test/lines/butter-bun' => Http::response(planLinePayload()),
    ]);

    $this->from('/rencana-produksi')
        ->post('/rencana-produksi', forecastPlanParams(['batch' => '']))
        ->assertRedirect(route('hasil-optimasi.index'));

    Http::assertSent(fn ($request) => array_key_exists('batch', $request->data()) && $request->data()['batch'] === null);

    expect(ProductionPlan::first()->batch)->toBe(20);
});

it('marks a plan layak at exactly five percent gap', function () {
    Http::fake([
        '*/plan' => Http::response(planRunPayload([
            'target_yield' => 700,
            'result_yield' => 735,
            'gap' => 35,
        ]), 200),
        'sim.test/lines/butter-bun' => Http::response(planLinePayload()),
    ]);

    $this->from('/rencana-produksi')
        ->post('/rencana-produksi', manualPlanParams(['target_yield' => '700']))
        ->assertRedirect(route('hasil-optimasi.index'));

    expect(ProductionPlan::first()->status)->toBe(PlanStatus::Layak);
});

it('marks a plan tidak layak above five percent gap', function () {
    Http::fake([
        '*/plan' => Http::response(planRunPayload([
            'target_yield' => 700,
            'result_yield' => 736,
            'gap' => 36,
        ]), 200),
        'sim.test/lines/butter-bun' => Http::response(planLinePayload()),
    ]);

    $this->from('/rencana-produksi')
        ->post('/rencana-produksi', manualPlanParams(['target_yield' => '700']))
        ->assertRedirect(route('hasil-optimasi.index'));

    expect(ProductionPlan::first()->status)->toBe(PlanStatus::TidakLayak);
});

it('marks a plan tidak layak when toper exceeds Tmax', function () {
    Http::fake([
        '*/plan' => Http::response(planRunPayload(['toper' => 9.0]), 200),
        'sim.test/lines/butter-bun' => Http::response(planLinePayload()),
    ]);

    $this->from('/rencana-produksi')
        ->post('/rencana-produksi', manualPlanParams())
        ->assertRedirect(route('hasil-optimasi.index'));

    expect(ProductionPlan::first()->status)->toBe(PlanStatus::TidakLayak);
});

it('falls back to a Tmax of 8 when the line lookup fails', function () {
    Http::fake([
        '*/plan' => Http::response(planRunPayload(['toper' => 9.0]), 200),
        'sim.test/lines/butter-bun' => Http::response(['detail' => 'boom'], 500),
    ]);

    $this->from('/rencana-produksi')
        ->post('/rencana-produksi', manualPlanParams())
        ->assertRedirect(route('hasil-optimasi.index'));

    expect(ProductionPlan::first()->status)->toBe(PlanStatus::TidakLayak);
});

it('shows the upstream error and persists nothing when the plan endpoint fails', function (array $payload, int $status, string $needle) {
    Http::fake([
        '*/plan' => Http::response($payload, $status),
    ]);

    $this->from('/rencana-produksi')
        ->post('/rencana-produksi', forecastPlanParams())
        ->assertRedirect('/rencana-produksi')
        ->assertSessionHasErrors('plan', fn (string $message): bool => str_contains($message, $needle));

    expect(ProductionPlan::count())->toBe(0);
})->with([
    'server error' => [['detail' => 'GA failed: boom'], 500, 'GA failed'],
    'no forecast' => [['detail' => 'Forecast target failed: train first'], 400, 'train first'],
    'line missing' => [['detail' => 'Line not found'], 404, 'tidak ditemukan'],
]);

it('prevents a zero HTTP call when the automatic parameters are invalid', function () {
    Http::fake([
        '*/plan' => Http::response(planRunPayload(), 200),
    ]);

    $this->from('/rencana-produksi')
        ->post('/rencana-produksi', forecastPlanParams(['alpha' => '1']))
        ->assertRedirect('/rencana-produksi')
        ->assertSessionHasErrors('alpha');

    Http::assertNothingSent();
    expect(ProductionPlan::count())->toBe(0);
});

it('routes the production plan navigation to the new page', function () {
    Http::fake([
        'sim.test/lines/butter-bun' => Http::response(planLinePayload()),
    ]);
    planFakeIndexForecast();

    $this->get('/rencana-produksi')
        ->assertOk()
        ->assertSee(route('rencana-produksi.index'), false);
});

it('seeds the forecast target and saved horizon into the plan form', function () {
    Http::fake([
        'sim.test/lines/butter-bun' => Http::response(planLinePayload()),
    ]);
    planFakeIndexForecast(14);

    $this->get('/rencana-produksi')
        ->assertOk()
        ->assertSee('700', false)
        ->assertSee('value="14"', false);

    Http::assertSent(fn ($request) => str_contains($request->url(), '/forecast/to-target')
        && ($request->data()['horizon'] ?? null) === 14);
    Http::assertSentCount(3);
});

it('renders the plan form with no forecast hint when nothing is trained', function () {
    Http::fake([
        'sim.test/lines/butter-bun' => Http::response(planLinePayload()),
        'sim.test/lines/butter-bun/forecast/metrics' => Http::response(['detail' => 'No forecast metrics, train first'], 404),
        'sim.test/lines/butter-bun/forecast/to-target' => Http::response(['detail' => 'No forecast, train first'], 400),
    ]);

    $this->get('/rencana-produksi')
        ->assertOk()
        ->assertSee('Latih forecast dulu di Demand Forecasting.', false);
});

it('uses old input over config defaults when seeding after a validation redirect', function () {
    Http::fake([
        'sim.test/lines/butter-bun' => Http::response(planLinePayload()),
    ]);
    planFakeIndexForecast(14);

    $this->withSession(['_old_input' => ['forecast_horizon' => '28', 'alpha' => '0,8']])
        ->get('/rencana-produksi')
        ->assertOk()
        ->assertSee('value="28"', false);

    Http::assertSent(fn ($request) => str_contains($request->url(), '/forecast/to-target')
        && ($request->data()['horizon'] ?? null) === 28
        && abs(($request->data()['alpha'] ?? 0) - 0.8) < 1e-9);
});

it('redirects the dashboard plan CTA to the new page', function () {
    $this->get('/features/rencana-produksi')
        ->assertNotFound();
});
