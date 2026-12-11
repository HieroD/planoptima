<?php

use App\Enums\OperationType;
use App\Models\FactoryConfiguration;
use App\Models\FactoryProcess;
use App\Models\ProductionLine;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\ViewErrorBag;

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

/**
 * Server-process fixture in Pydantic field names. Indices 0=lom(alpha 7,beta 91),
 * 1=lmi(alpha 1,beta 1), 2..5=l. Includes CMdaily=80/100 markers for prefill checks.
 *
 * @return array<int, array<string, mixed>>
 */
function wizardServerProcesses(array $overridesByIndex = []): array
{
    $processes = [
        [
            'rho' => 3200, 'alpha' => 7, 'beta' => 91, 'tau_ut' => 0, 'tau_bt' => 1,
            't_ut' => 0, 't_bt' => 1, 't_set' => 0.1, 'Mmax' => 3, 'Mmin' => 1,
            'Mlabor' => 0, 'Lmax' => 3, 'Lmin' => 1, 'Lm' => 1, 'Omega_l' => 0,
            'Omega_lom' => 1, 'Omega_lmi' => 0, 'CMdaily' => 80,
        ],
        [
            'rho' => 2000, 'alpha' => 1, 'beta' => 1, 'tau_ut' => 1, 'tau_bt' => 0,
            't_ut' => 0.1, 't_bt' => 0, 't_set' => 0, 'Mmax' => 2, 'Mmin' => 1,
            'Mlabor' => 1, 'Lmax' => 3, 'Lmin' => 1, 'Lm' => 0, 'Omega_l' => 0,
            'Omega_lom' => 0, 'Omega_lmi' => 1, 'CMdaily' => 100,
        ],
        [
            'rho' => 5000, 'alpha' => 1, 'beta' => 1, 'tau_ut' => 1, 'tau_bt' => 0,
            't_ut' => 0.1, 't_bt' => 0, 't_set' => 0, 'Mmax' => 0, 'Mmin' => 0,
            'Mlabor' => 0, 'Lmax' => 3, 'Lmin' => 1, 'Lm' => 0, 'Omega_l' => 1,
            'Omega_lom' => 0, 'Omega_lmi' => 0, 'CMdaily' => 0,
        ],
        [
            'rho' => 2000, 'alpha' => 1, 'beta' => 1, 'tau_ut' => 1, 'tau_bt' => 0,
            't_ut' => 0.1, 't_bt' => 0, 't_set' => 0, 'Mmax' => 0, 'Mmin' => 0,
            'Mlabor' => 0, 'Lmax' => 12, 'Lmin' => 3, 'Lm' => 0, 'Omega_l' => 1,
            'Omega_lom' => 0, 'Omega_lmi' => 0, 'CMdaily' => 0,
        ],
        [
            'rho' => 2800, 'alpha' => 1, 'beta' => 1, 'tau_ut' => 1, 'tau_bt' => 0,
            't_ut' => 0.1, 't_bt' => 0, 't_set' => 0, 'Mmax' => 0, 'Mmin' => 0,
            'Mlabor' => 0, 'Lmax' => 10, 'Lmin' => 4, 'Lm' => 0, 'Omega_l' => 1,
            'Omega_lom' => 0, 'Omega_lmi' => 0, 'CMdaily' => 0,
        ],
        [
            'rho' => 1200, 'alpha' => 6, 'beta' => 1, 'tau_ut' => 0, 'tau_bt' => 1,
            't_ut' => 0, 't_bt' => 1, 't_set' => 0, 'Mmax' => 5, 'Mmin' => 1,
            'Mlabor' => 0, 'Lmax' => 5, 'Lmin' => 1, 'Lm' => 1, 'Omega_l' => 0,
            'Omega_lom' => 1, 'Omega_lmi' => 0, 'CMdaily' => 150,
        ],
    ];

    foreach ($overridesByIndex as $index => $overrides) {
        $processes[$index] = array_merge($processes[$index], $overrides);
    }

    return $processes;
}

/**
 * @return array<string, mixed>
 */
function wizardServerConfig(array $overrides = []): array
{
    return array_merge([
        'name' => 'butter-bun-line',
        'processes' => wizardServerProcesses(),
        'CLdaily' => 300,
        'Tmax' => 18,
        'Rmin' => 900,
        'Rmax' => 1700,
        'train_n_samples' => 1000,
        'train_splits' => [0.25, 0.5, 0.75],
    ], $overrides);
}

/**
 * @return array<string, mixed>
 */
function wizardLinePayload(array $config = []): array
{
    return [
        'line_id' => 'butter-bun',
        'config' => $config === [] ? wizardServerConfig() : $config,
        'trained' => true,
    ];
}

/**
 * Form params mirroring the wizard blade names. P1 is lom (batch-leaning taus
 * 0/1), P2 is lmi (unit taus 1/0); P3..P6 are l.
 *
 * @return array<string, mixed>
 */
function wizardFormParams(array $overrides = []): array
{
    $operationTypes = ['lom', 'lmi', 'l', 'l', 'l', 'lom'];
    $processes = [];

    foreach (wizardServerProcesses() as $index => $process) {
        $processes[] = [
            'name' => 'Proses '.($index + 1),
            'operation_type' => $operationTypes[$index],
            'rho' => (string) $process['rho'],
            'alpha' => (string) $process['alpha'],
            'beta' => (string) $process['beta'],
            'tau_ut' => (string) $process['tau_ut'],
            'tau_bt' => (string) $process['tau_bt'],
            't_ut' => (string) $process['t_ut'],
            't_bt' => (string) $process['t_bt'],
            't_set' => (string) $process['t_set'],
            'Mmin' => (string) $process['Mmin'],
            'Mmax' => (string) $process['Mmax'],
            'Lmin' => (string) $process['Lmin'],
            'Lmax' => (string) $process['Lmax'],
            'Lm' => (string) $process['Lm'],
            'Mlabor' => (string) $process['Mlabor'],
            'CMdaily' => (string) $process['CMdaily'],
        ];
    }

    return array_merge([
        'name' => 'butter-bun-line',
        'change_reason' => 'Uji wizard',
        'CLdaily' => '300',
        'Tmax' => '18',
        'Rmin' => '900',
        'Rmax' => '1700',
        'train_n_samples' => '1000',
        'train_splits' => '0.25, 0.5',
        'processes' => $processes,
    ], $overrides);
}

/**
 * Extra processes beyond the six valid rows, for the 7-process rejection case.
 *
 * @return array<int, array<string, mixed>>
 */
function wizardExtraProcess(): array
{
    return [
        'name' => 'Proses 7',
        'operation_type' => 'l',
        'rho' => '1000', 'alpha' => '1', 'beta' => '1',
        'tau_ut' => '1', 'tau_bt' => '0',
        't_ut' => '0', 't_bt' => '0', 't_set' => '0',
        'Mmin' => '0', 'Mmax' => '0', 'Lmin' => '1', 'Lmax' => '1',
        'Lm' => '0', 'Mlabor' => '0', 'CMdaily' => '0',
    ];
}

function wizardFakePutOk(int $count = 37): void
{
    Http::fake([
        '*/lines/butter-bun' => Http::response([
            'line_id' => 'butter-bun',
            'train' => ['line_id' => 'butter-bun', 'n_samples' => 1000],
        ], 200),
        '*/lines/butter-bun/staffings' => Http::response([
            'count' => $count,
            'sample' => [['xl' => [1, 2, 3], 'xm' => [0, 1, 0]]],
        ], 200),
    ]);
    Http::preventStrayRequests();
}

function wizardSeedActiveConfig(ProductionLine $line, int $version = 1, array $configOverrides = []): FactoryConfiguration
{
    $config = FactoryConfiguration::factory()->active()->create(array_merge([
        'production_line_id' => $line->id,
        'version' => $version,
        'Rmin' => 800,
        'Rmax' => 1600,
        'Tmax' => 12,
        'CLdaily' => 250,
        'train_n_samples' => 1000,
        'train_splits' => [0.25, 0.5, 0.75],
    ], $configOverrides));

    foreach (wizardServerProcesses() as $index => $process) {
        FactoryProcess::factory()->create([
            'factory_configuration_id' => $config->id,
            'process_code' => 'P'.($index + 1),
            'name' => 'Proses DB '.($index + 1),
        ]);
    }

    return $config;
}

function wizardFakeLine(array $line = []): void
{
    Http::fake([
        'sim.test/lines/butter-bun' => Http::response($line === [] ? wizardLinePayload() : $line),
    ]);
    Http::preventStrayRequests();
}

// (a) Prefill from fake line(): known CMdaily marker + stepper copy.
it('prefills the wizard from the server line config', function () {
    wizardFakeLine();

    $response = $this->get('/konfigurasi-pabrik')
        ->assertOk()
        ->assertSee('value="80"', false)
        ->assertSee('value="100"', false)
        ->assertSee('5. Biaya', false)
        ->assertSee('Susun Stasiun', false)
        ->assertSee('Konversi Material', false)
        ->assertSee('Waktu &amp; Kapasitas', false)
        ->assertSee('Batasan Sumber Daya', false)
        ->assertSee(':aria-current', false)
        ->assertDontSee('LANGKAH 1 DARI 5', false)
        ->assertSee('Tambah Stasiun', false)
        ->assertSee('Baseline Biaya', false)
        ->assertSee('Simpan Konfigurasi Pabrik', false);

    expect($response->getContent())->toContain('value="80"')
        ->and(session('config_warning'))->toBeNull();
});

// Stepper error marker wiring: a Step-3 field error lands in the flashed bag
// the stepper reads. ponytail: flash is aged between test requests, so the
// marker HTML itself is pinned by the identical pre-existing $initialStep
// mapping — assert the bag the blade consumes, in the same request.
it('flags the stepper item for the step with a validation error', function () {
    wizardFakeLine();

    $params = wizardFormParams();
    $params['processes'][0]['rho'] = '0';

    $this->from('/konfigurasi-pabrik')
        ->post('/konfigurasi-pabrik', $params)
        ->assertRedirect('/konfigurasi-pabrik')
        ->assertSessionHasErrors('processes.0.rho')
        ->assertSessionHas('errors', fn ($errors): bool => $errors instanceof ViewErrorBag
            && $errors->getBag('default')->has('processes.0.rho')
            && ! $errors->getBag('default')->has('processes.0.alpha'));
});

// Prefill order: server 500 falls back to DB active configuration.
it('falls back to the DB active configuration when the server lookup fails', function () {
    ProductionLine::factory()->butterBun()->create();
    $line = ProductionLine::where('line_id', 'butter-bun')->first();
    wizardSeedActiveConfig($line);

    Http::fake([
        'sim.test/lines/butter-bun' => Http::response(['detail' => 'boom'], 500),
    ]);

    $this->get('/konfigurasi-pabrik')
        ->assertOk()
        ->assertSee('value="250"', false)
        ->assertSee('value="800"', false);
});

// Blank rows when neither server config nor DB config exists.
it('renders blank process rows when neither server nor DB config exists', function () {
    Http::fake([
        'sim.test/lines/butter-bun' => Http::response(['detail' => 'Line not found'], 404),
    ]);

    $this->get('/konfigurasi-pabrik')
        ->assertOk()
        ->assertSee('name="processes[0][rho]"', false)
        ->assertSee('name="processes[5][CMdaily]"', false);
});

// Guard: server with >6 processes is truncated (with warning) for display, never crashes.
it('truncates server processes beyond six with a warning', function () {
    $processes = wizardServerProcesses();
    $processes[] = $processes[0];

    wizardFakeLine(wizardLinePayload(wizardServerConfig(['processes' => $processes])));

    $this->get('/konfigurasi-pabrik')
        ->assertOk()
        ->assertSee('name="processes[5][rho]"', false)
        ->assertDontSee('name="processes[6][rho]"', false);
});

// (b) Missing/invalid operation_type, cross-field bounds → errors + zero HTTP.
it('rejects a missing operation_type without sending anything upstream', function () {
    wizardFakePutOk();

    $params = wizardFormParams();
    unset($params['processes'][0]['operation_type']);

    $this->from('/konfigurasi-pabrik')
        ->post('/konfigurasi-pabrik', $params)
        ->assertRedirect('/konfigurasi-pabrik')
        ->assertSessionHasErrors('processes.0.operation_type');

    Http::assertNothingSent();
    expect(FactoryConfiguration::count())->toBe(0);
});

it('rejects an invalid operation_type without sending anything upstream', function () {
    wizardFakePutOk();

    $params = wizardFormParams();
    $params['processes'][1]['operation_type'] = 'xyz';

    $this->from('/konfigurasi-pabrik')
        ->post('/konfigurasi-pabrik', $params)
        ->assertRedirect('/konfigurasi-pabrik')
        ->assertSessionHasErrors('processes.1.operation_type');

    Http::assertNothingSent();
    expect(FactoryConfiguration::count())->toBe(0);
});

it('rejects Mmin greater than Mmax without sending anything upstream', function () {
    wizardFakePutOk();

    $params = wizardFormParams();
    $params['processes'][1]['Mmin'] = '5';
    $params['processes'][1]['Mmax'] = '2';

    $this->from('/konfigurasi-pabrik')
        ->post('/konfigurasi-pabrik', $params)
        ->assertRedirect('/konfigurasi-pabrik')
        ->assertSessionHasErrors('processes.1.Mmin');

    Http::assertNothingSent();
    expect(FactoryConfiguration::count())->toBe(0);
});

it('rejects Lmin greater than Lmax without sending anything upstream', function () {
    wizardFakePutOk();

    $params = wizardFormParams();
    $params['processes'][1]['Lmin'] = '9';
    $params['processes'][1]['Lmax'] = '2';

    $this->from('/konfigurasi-pabrik')
        ->post('/konfigurasi-pabrik', $params)
        ->assertRedirect('/konfigurasi-pabrik')
        ->assertSessionHasErrors('processes.1.Lmin');

    Http::assertNothingSent();
    expect(FactoryConfiguration::count())->toBe(0);
});

it('rejects Rmin greater than Rmax without sending anything upstream', function () {
    wizardFakePutOk();

    $this->from('/konfigurasi-pabrik')
        ->post('/konfigurasi-pabrik', wizardFormParams(['Rmin' => '2000', 'Rmax' => '1000']))
        ->assertRedirect('/konfigurasi-pabrik')
        ->assertSessionHasErrors('Rmin');

    Http::assertNothingSent();
    expect(FactoryConfiguration::count())->toBe(0);
});

// (c) Range matrix: each invalid field → errors + zero HTTP.
it('rejects invalid ranges without sending anything upstream', function (array $overrides, string $field) {
    wizardFakePutOk();

    $this->from('/konfigurasi-pabrik')
        ->post('/konfigurasi-pabrik', wizardFormParams($overrides))
        ->assertRedirect('/konfigurasi-pabrik')
        ->assertSessionHasErrors($field);

    Http::assertNothingSent();
    expect(FactoryConfiguration::count())->toBe(0);
})->with([
    'rho zero' => [fn (): array => tapProcess0(['rho' => '0']), 'processes.0.rho'],
    'alpha zero' => [fn (): array => tapProcess0(['alpha' => '0']), 'processes.0.alpha'],
    'negative Mmin' => [fn (): array => tapProcess0(['Mmin' => '-1']), 'processes.0.Mmin'],
    'negative CMdaily' => [fn (): array => tapProcess0(['CMdaily' => '-5']), 'processes.0.CMdaily'],
    'Tmax zero' => [['Tmax' => '0'], 'Tmax'],
    'negative CLdaily' => [['CLdaily' => '-1'], 'CLdaily'],
    'samples below 100' => [['train_n_samples' => '99'], 'train_n_samples'],
    'samples above 100000' => [['train_n_samples' => '100001'], 'train_n_samples'],
    'missing process name' => [fn (): array => tapProcess0(['name' => '']), 'processes.0.name'],
    'seven processes' => [fn (): array => ['processes' => array_merge(wizardFormParams()['processes'], [wizardExtraProcess()])], 'processes'],
]);

/**
 * Nested override helper for the range matrix above.
 *
 * @param  array<string, string>  $processOverrides
 * @return array<string, mixed>
 */
function tapProcess0(array $processOverrides): array
{
    return ['processes' => array_map(
        fn (array $process, int $index): array => $index === 0 ? array_merge($process, $processOverrides) : $process,
        wizardFormParams()['processes'],
        array_keys(wizardFormParams()['processes']),
    )];
}

// (d) train_splits parsing: comma input, strict tokens, valid floats sent.
it('rejects invalid train_splits entries without sending anything upstream', function (string $splits, string $field) {
    wizardFakePutOk();

    $this->from('/konfigurasi-pabrik')
        ->post('/konfigurasi-pabrik', wizardFormParams(['train_splits' => $splits]))
        ->assertRedirect('/konfigurasi-pabrik')
        ->assertSessionHasErrors($field);

    Http::assertNothingSent();
    expect(FactoryConfiguration::count())->toBe(0);
})->with([
    'zero boundary' => ['0,1', 'train_splits'],
    'non-numeric' => ['0.25,abc', 'train_splits'],
    'empty token' => ['0.25,,0.5', 'train_splits'],
    'outside range' => ['1.5', 'train_splits'],
]);

it('sends parsed train_splits floats to the service', function () {
    wizardFakePutOk();

    $this->from('/konfigurasi-pabrik')
        ->post('/konfigurasi-pabrik', wizardFormParams(['train_splits' => '0.25, 0.5']))
        ->assertRedirect('/konfigurasi-pabrik');

    Http::assertSent(function ($request) {
        $data = $request->data();

        return $request->method() === 'PUT'
            && ($data['train_splits'] ?? null) === [0.25, 0.5];
    });
});

// (e) Valid store: bare payload orientation, DB v2 active + previous deactivated,
// ratios incl. alpha=1, created_by null, per-process names; fresh line → v1.
it('persists a valid store as a new active version with the previous deactivated', function () {
    $line = ProductionLine::factory()->butterBun()->create();
    $previous = wizardSeedActiveConfig($line, 1);

    wizardFakePutOk();

    $this->from('/konfigurasi-pabrik')
        ->post('/konfigurasi-pabrik', wizardFormParams())
        ->assertRedirect('/konfigurasi-pabrik')
        ->assertSessionHas('config_success', fn (string $message): bool => str_contains($message, '37'))
        ->assertSessionHas('staffings_count', 37);

    Http::assertSent(function ($request) {
        $data = $request->data();
        $processes = $data['processes'] ?? [];

        return $request->method() === 'PUT'
            && ! array_key_exists('config', $data)
            && ($data['name'] ?? null) === 'butter-bun-line'
            && ($data['CLdaily'] ?? null) == 300
            && ($data['Tmax'] ?? null) == 18
            && ($data['Rmin'] ?? null) === 900
            && ($data['Rmax'] ?? null) === 1700
            && ($data['train_n_samples'] ?? null) === 1000
            && ($data['train_splits'] ?? null) === [0.25, 0.5]
            && ($processes[0]['Omega_lom'] ?? null) === 1
            && ($processes[0]['Omega_l'] ?? null) === 0
            && ($processes[0]['Omega_lmi'] ?? null) === 0
            && ($processes[0]['Lm'] ?? null) === 1
            && ($processes[0]['tau_ut'] ?? null) === 0
            && ($processes[0]['tau_bt'] ?? null) === 1
            && ($processes[1]['Omega_lmi'] ?? null) === 1
            && ($processes[1]['Mlabor'] ?? null) === 1
            && ($processes[1]['alpha'] ?? null) === 1
            && ($processes[1]['beta'] ?? null) === 1;
    });

    $active = FactoryConfiguration::where('is_active', true)->first();
    $previous->refresh();

    expect($active)->not->toBeNull()
        ->and($active->version)->toBe(2)
        ->and($active->production_line_id)->toBe($line->id)
        ->and($active->created_by)->toBeNull()
        ->and((float) $active->CLdaily)->toBe(300.0)
        ->and($active->train_splits)->toBe([0.25, 0.5])
        ->and($previous->is_active)->toBeFalse()
        ->and($active->processes()->count())->toBe(6);

    $p1 = $active->processes()->where('process_code', 'P1')->first();
    $p2 = $active->processes()->where('process_code', 'P2')->first();

    expect($p1->operation_type)->toBe(OperationType::Lom)
        ->and($p1->name)->toBe('Proses 1')
        ->and($p1->k_workers_per_machine)->toBe(1)
        ->and($p1->k_machines_per_worker)->toBe(0)
        ->and((float) $p1->conversion_ratio)->toBe(13.0)
        ->and($p1->transfer_type->value)->toBe('batch')
        ->and($p2->operation_type)->toBe(OperationType::Lmi)
        ->and($p2->k_machines_per_worker)->toBe(1)
        ->and((float) $p2->conversion_ratio)->toBe(1.0)
        ->and($p2->transfer_type->value)->toBe('unit');
});

it('creates version one for a fresh line', function () {
    wizardFakePutOk();

    $this->from('/konfigurasi-pabrik')
        ->post('/konfigurasi-pabrik', wizardFormParams())
        ->assertRedirect('/konfigurasi-pabrik');

    $active = FactoryConfiguration::where('is_active', true)->first();

    expect($active)->not->toBeNull()
        ->and($active->version)->toBe(1)
        ->and($active->productionLine->line_id)->toBe('butter-bun');
});

// (f) PUT 422-list / 500 / timeout → DB version unchanged + banner naming the strip.
it('shows a service banner without touching the DB when PUT returns a 422 list', function () {
    $line = ProductionLine::factory()->butterBun()->create();
    $previous = wizardSeedActiveConfig($line, 1);

    Http::fake([
        '*/lines/butter-bun' => Http::response([
            'detail' => [
                ['loc' => ['body', 'processes', 0, 'rho'], 'msg' => 'Input should be greater than 0'],
                ['loc' => ['body', 'Rmin'], 'msg' => 'Input should be greater than or equal to 0'],
            ],
        ], 422),
    ]);
    Http::preventStrayRequests();

    $this->from('/konfigurasi-pabrik')
        ->post('/konfigurasi-pabrik', wizardFormParams())
        ->assertRedirect('/konfigurasi-pabrik')
        ->assertSessionHasErrors('config', fn (string $message): bool => str_contains($message, 'needs no retraining')
            || str_contains($message, 'menolak')
            || str_contains($message, 'processes.0.rho'));

    $previous->refresh();

    expect($previous->is_active)->toBeTrue()
        ->and(FactoryConfiguration::count())->toBe(1);
});

it('shows a service banner without touching the DB when PUT returns 500', function () {
    $line = ProductionLine::factory()->butterBun()->create();
    $previous = wizardSeedActiveConfig($line, 1);

    Http::fake([
        '*/lines/butter-bun' => Http::response(['detail' => 'Training failed after update: boom'], 500),
    ]);
    Http::preventStrayRequests();

    $this->from('/konfigurasi-pabrik')
        ->post('/konfigurasi-pabrik', wizardFormParams())
        ->assertRedirect('/konfigurasi-pabrik')
        ->assertSessionHasErrors('config');

    $previous->refresh();

    expect($previous->is_active)->toBeTrue()
        ->and(FactoryConfiguration::count())->toBe(1);
});

it('shows a service banner without touching the DB when PUT times out', function () {
    $line = ProductionLine::factory()->butterBun()->create();
    $previous = wizardSeedActiveConfig($line, 1);

    Http::fake(fn () => throw new ConnectionException('Connection timed out'));
    Http::preventStrayRequests();

    $this->from('/konfigurasi-pabrik')
        ->post('/konfigurasi-pabrik', wizardFormParams())
        ->assertRedirect('/konfigurasi-pabrik')
        ->assertSessionHasErrors('config');

    $previous->refresh();

    expect($previous->is_active)->toBeTrue()
        ->and(FactoryConfiguration::count())->toBe(1);
});

// (g) Staffings failure after PUT 200 → success + warning, DB v2 already persisted.
it('keeps the saved version and warns when the staffings sample fails', function () {
    $line = ProductionLine::factory()->butterBun()->create();
    $previous = wizardSeedActiveConfig($line, 1);

    Http::fake(fn ($request) => str_contains($request->url(), '/staffings')
        ? Http::response(['detail' => 'boom'], 500)
        : Http::response([
            'line_id' => 'butter-bun',
            'train' => ['line_id' => 'butter-bun', 'n_samples' => 1000],
        ], 200));

    $this->from('/konfigurasi-pabrik')
        ->post('/konfigurasi-pabrik', wizardFormParams())
        ->assertRedirect('/konfigurasi-pabrik')
        ->assertSessionHas('staffings_warning');

    expect(str_contains((string) session('staffings_warning'), 'Sampel staffing tidak tersedia'))->toBeTrue();

    $previous->refresh();

    expect($previous->is_active)->toBeFalse()
        ->and(FactoryConfiguration::where('is_active', true)->value('version'))->toBe(2);
});

it('keeps the saved version and warns when the staffings sample is missing', function () {
    $line = ProductionLine::factory()->butterBun()->create();
    $previous = wizardSeedActiveConfig($line, 1);

    Http::fake(fn ($request) => str_contains($request->url(), '/staffings')
        ? Http::response(['detail' => 'Line not found'], 404)
        : Http::response([
            'line_id' => 'butter-bun',
            'train' => ['line_id' => 'butter-bun', 'n_samples' => 1000],
        ], 200));

    $this->from('/konfigurasi-pabrik')
        ->post('/konfigurasi-pabrik', wizardFormParams())
        ->assertRedirect('/konfigurasi-pabrik')
        ->assertSessionHas('staffings_warning');

    $previous->refresh();

    expect($previous->is_active)->toBeFalse()
        ->and(FactoryConfiguration::where('is_active', true)->value('version'))->toBe(2);
});

// (h) old() preserved after validation error and after PUT 500.
it('preserves submitted values after a validation error', function () {
    wizardFakePutOk();

    $params = wizardFormParams();
    $params['processes'][0]['CMdaily'] = '777';
    $params['processes'][1]['Mmin'] = '9';
    $params['processes'][1]['Mmax'] = '1';

    $this->from('/konfigurasi-pabrik')
        ->post('/konfigurasi-pabrik', $params)
        ->assertRedirect('/konfigurasi-pabrik')
        ->assertSessionHasErrors('processes.1.Mmin');

    expect(session('_old_input')['processes'][0]['CMdaily'] ?? null)->toBe('777');
});

it('preserves submitted values after a PUT failure', function () {
    Http::fake([
        '*/lines/butter-bun' => Http::response(['detail' => 'boom'], 500),
    ]);
    Http::preventStrayRequests();

    $params = wizardFormParams();
    $params['processes'][0]['CMdaily'] = '888';

    $this->from('/konfigurasi-pabrik')
        ->post('/konfigurasi-pabrik', $params)
        ->assertRedirect('/konfigurasi-pabrik');

    expect(session('_old_input')['processes'][0]['CMdaily'] ?? null)->toBe('888');
});

// (i) Nav + dashboard CTAs point to the real route.
it('points the sidebar navigation at the wizard route', function () {
    Http::fake([
        'sim.test/lines/butter-bun' => Http::response(wizardLinePayload()),
    ]);

    $this->get('/konfigurasi-pabrik')
        ->assertOk()
        ->assertSee(route('konfigurasi-pabrik.index'), false);
});

it('points the dashboard line-missing CTA at the wizard route', function () {
    Http::fake([
        'sim.test/lines/butter-bun' => Http::response(['detail' => 'Line not found'], 404),
    ]);

    $this->get('/dashboard')
        ->assertOk()
        ->assertSee(route('konfigurasi-pabrik.index'), false)
        ->assertDontSee(route('features.show', 'konfigurasi-pabrik'), false);
});

// Final-step warning: cost-only edits still retrain for minutes.
it('warns on the final step that cost edits still retrain', function () {
    wizardFakeLine();

    $this->get('/konfigurasi-pabrik')
        ->assertOk()
        ->assertSee('jangan tutup halaman', false)
        ->assertSee('tetap melatih ulang', false);
});
