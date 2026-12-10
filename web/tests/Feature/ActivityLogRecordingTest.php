<?php

use App\Enums\ActivityAction;
use App\Models\ActivityLog;
use App\Models\DemandDataset;
use App\Models\FactoryConfiguration;
use App\Models\ForecastRun;
use App\Models\ProductionLine;
use App\Models\ProductionPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

function logRecUploadPayload(): array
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

/** @return array<string, int|string> */
function logRecTrainParams(): array
{
    return [
        'horizon' => 7, 'pmax' => 3, 'qmax' => 3, 'lstm_window' => 14,
        'n_layers' => 2, 'train_split' => '0.6', 'seed' => 0,
    ];
}

function logRecUploadFile(): UploadedFile
{
    return UploadedFile::fake()->createWithContent('demand.csv', "date,demand\n2025-01-01,100\n");
}

function logRecCfgParams(): array
{
    $processes = [];

    for ($i = 0; $i < 6; $i++) {
        $processes[] = [
            'name' => 'Proses '.($i + 1),
            'operation_type' => 'l',
            'rho' => '1000', 'alpha' => '1', 'beta' => '1',
            'tau_ut' => '1', 'tau_bt' => '0',
            't_ut' => '0', 't_bt' => '0', 't_set' => '0',
            'Mmin' => '0', 'Mmax' => '0', 'Lmin' => '1', 'Lmax' => '1',
            'Lm' => '0', 'Mlabor' => '0', 'CMdaily' => '0',
        ];
    }

    return [
        'name' => 'butter-bun-line',
        'change_reason' => 'Uji log konfigurasi',
        'CLdaily' => '300',
        'Tmax' => '18',
        'Rmin' => '500',
        'Rmax' => '5000',
        'train_n_samples' => '1000',
        'train_splits' => '0.25, 0.5',
        'processes' => $processes,
    ];
}

function logRecLatestLog(string $action): ?ActivityLog
{
    return ActivityLog::query()
        ->where('action', $action)
        ->latest('id')
        ->first();
}

function logRecLatestWithStatus(string $action, string $status): ?ActivityLog
{
    return ActivityLog::query()
        ->where('action', $action)
        ->where('metadata->status', $status)
        ->latest('id')
        ->first();
}

beforeEach(function (): void {
    $pm = User::factory()->productionManager()->create(['is_active' => true]);
    $this->actingAs($pm);

    config([
        'services.sim.base_url' => 'http://sim.test',
        'services.sim.line_id' => 'butter-bun',
        'services.sim.timeout' => 2,
    ]);

    Http::preventStrayRequests();
});

it('records a successful upload with the dataset subject and pm actor', function () {
    $user = Auth::user();

    Http::fake([
        '*/demand/upload' => Http::response(logRecUploadPayload(), 200),
    ]);

    $this->post('/data-permintaan/upload', ['file' => logRecUploadFile()])
        ->assertRedirect(route('data-permintaan.index'));

    $dataset = DemandDataset::first();
    expect($dataset)->not->toBeNull();

    $log = logRecLatestLog(ActivityAction::UploadDataset->value);
    expect($log)->not->toBeNull()
        ->and($log->user_id)->toBe($user->id)
        ->and($log->action)->toBe(ActivityAction::UploadDataset)
        ->and($log->subject_type)->toBe(DemandDataset::class)
        ->and($log->subject_id)->toBe($dataset->id)
        ->and($log->metadata['status'] ?? null)->toBe('success')
        ->and($log->ip_address)->toBe('127.0.0.1');
});

it('records a failed upload with status failed and the error message', function () {
    Http::fake([
        '*/demand/upload' => Http::response(['detail' => 'Need at least 5 rows, got 3'], 400),
    ]);

    $this->from('/data-permintaan')
        ->post('/data-permintaan/upload', ['file' => logRecUploadFile()])
        ->assertRedirect('/data-permintaan')
        ->assertSessionHasErrors('file');

    $log = logRecLatestLog(ActivityAction::UploadDataset->value);
    expect($log)->not->toBeNull()
        ->and($log->metadata['status'] ?? null)->toBe('failed')
        ->and($log->metadata['error'] ?? '')->toContain('Need at least 5 rows');
    expect(DemandDataset::count())->toBe(0);
});

it('does not throw a broken table insert back into the host request', function () {
    Schema::drop('activity_logs');

    Http::fake([
        '*/demand/upload' => Http::response(logRecUploadPayload(), 200),
    ]);

    $this->from('/data-permintaan')
        ->post('/data-permintaan/upload', ['file' => logRecUploadFile()])
        ->assertRedirect(route('data-permintaan.index'));

    expect(DemandDataset::count())->toBe(1);
});

it('records a successful train with the forecast run subject', function () {
    $line = ProductionLine::factory()->create(['line_id' => 'butter-bun']);
    DemandDataset::factory()->create(['production_line_id' => $line->id]);

    $trainPayload = [
        'line_id' => 'butter-bun',
        'horizon' => 7,
        'arima_order' => ['p' => 1, 'd' => 0, 'q' => 1, 'AIC' => 512.5, 'BIC' => 525.0],
        'metrics' => [],
        'ensemble_weights' => ['wA' => 0.6, 'wL' => 0.4, 'method' => 'min_var'],
        'forecasts' => ['dates' => ['2025-09-02'], 'y_arima' => [108.5], 'y_lstm' => [111.5], 'y_ensemble' => [109.5], 'e_alpha' => 12.5],
        'artifacts' => [],
    ];

    Http::fake([
        '*/forecast/train' => Http::response($trainPayload, 200),
    ]);

    $this->post('/demand-forecasting/train', logRecTrainParams())
        ->assertRedirect(route('demand-forecasting.index'));

    $run = ForecastRun::first();
    expect($run)->not->toBeNull();

    $log = logRecLatestLog(ActivityAction::TrainForecast->value);
    expect($log)->not->toBeNull()
        ->and($log->subject_type)->toBe(ForecastRun::class)
        ->and($log->subject_id)->toBe($run->id)
        ->and($log->metadata['status'] ?? null)->toBe('success');
});

it('records a failed train with status failed and the error message', function () {
    $line = ProductionLine::factory()->create(['line_id' => 'butter-bun']);
    DemandDataset::factory()->create(['production_line_id' => $line->id]);

    Http::fake([
        '*/forecast/train' => Http::response(['detail' => 'No cleaned dataset, upload CSV first'], 400),
    ]);

    $this->from('/demand-forecasting')
        ->post('/demand-forecasting/train', logRecTrainParams())
        ->assertRedirect('/demand-forecasting')
        ->assertSessionHasErrors('train');

    $run = ForecastRun::first();
    expect($run)->not->toBeNull();

    $log = logRecLatestLog(ActivityAction::TrainForecast->value);
    expect($log)->not->toBeNull()
        ->and($log->subject_id)->toBe($run->id)
        ->and($log->metadata['status'] ?? null)->toBe('failed')
        ->and($log->metadata['error'] ?? '')->toContain('No cleaned dataset');
});

it('records a successful plan creation with the production plan subject', function () {
    $user = Auth::user();

    $line = ProductionLine::factory()->create(['line_id' => 'butter-bun']);
    DemandDataset::factory()->create(['production_line_id' => $line->id]);

    Http::fake([
        '*/plan' => Http::response([
            'line_id' => 'butter-bun',
            'target_yield' => 700,
            'result_yield' => 735,
            'gap' => 35,
            'toper' => 7.4,
            'cost' => 18450,
            'xl' => [2, 1, 1, 3, 4, 1],
            'xm' => [2, 1, 0, 0, 0, 1],
            'Lact' => 12,
            'Mact' => 4,
        ], 200),
        'sim.test/lines/butter-bun' => Http::response([
            'line_id' => 'butter-bun',
            'config' => ['name' => 'butter-bun-line', 'Tmax' => 8, 'Rmin' => 500, 'Rmax' => 5000],
            'trained' => true,
        ]),
    ]);

    $params = [
        'name' => 'Skenario Log Sukses',
        'target_source' => 'manual',
        'target_yield' => '700',
        'manual_reason' => 'Pesanan borongan mendadak',
        'S' => '', 'I' => '', 'batch' => '', 'alpha' => '', 'forecast_horizon' => '',
    ];

    $this->from('/rencana-produksi')
        ->post('/rencana-produksi', $params)
        ->assertRedirect(route('hasil-optimasi.index'));

    $plan = ProductionPlan::first();
    expect($plan)->not->toBeNull();

    $log = logRecLatestLog(ActivityAction::CreatePlan->value);
    expect($log)->not->toBeNull()
        ->and($log->user_id)->toBe($user->id)
        ->and($log->subject_type)->toBe(ProductionPlan::class)
        ->and($log->subject_id)->toBe($plan->id)
        ->and($log->metadata['status'] ?? null)->toBe('success');
});

it('records a failed plan with status failed and the error message', function () {
    Http::fake([
        '*/plan' => Http::response(['detail' => 'GA failed: boom'], 500),
    ]);

    $params = [
        'name' => 'Skenario Gagal Log Gap',
        'target_source' => 'manual',
        'target_yield' => '700',
        'manual_reason' => 'Pesanan borongan mendadak',
        'S' => '', 'I' => '', 'batch' => '', 'alpha' => '', 'forecast_horizon' => '',
    ];

    $this->from('/rencana-produksi')
        ->post('/rencana-produksi', $params)
        ->assertRedirect('/rencana-produksi')
        ->assertSessionHasErrors('plan');

    $log = logRecLatestLog(ActivityAction::CreatePlan->value);
    expect($log)->not->toBeNull()
        ->and($log->metadata['status'] ?? null)->toBe('failed')
        ->and($log->metadata['error'] ?? '')->toContain('GA failed');
    expect(ProductionPlan::count())->toBe(0);
});

it('records a successful configuration save with the configuration subject', function () {
    Http::fake([
        '*/lines/butter-bun' => Http::response([
            'line_id' => 'butter-bun',
            'train' => ['line_id' => 'butter-bun', 'n_samples' => 1000],
        ], 200),
        '*/lines/butter-bun/staffings' => Http::response([
            'count' => 37,
            'sample' => [['xl' => [1], 'xm' => [0]]],
        ], 200),
    ]);

    $this->from('/konfigurasi-pabrik')
        ->post('/konfigurasi-pabrik', logRecCfgParams())
        ->assertRedirect(route('konfigurasi-pabrik.index'));

    $configuration = FactoryConfiguration::query()->where('is_active', true)->first();
    expect($configuration)->not->toBeNull();

    $log = logRecLatestLog(ActivityAction::UpdateConfig->value);
    expect($log)->not->toBeNull()
        ->and($log->subject_type)->toBe(FactoryConfiguration::class)
        ->and($log->subject_id)->toBe($configuration->id)
        ->and($log->metadata['status'] ?? null)->toBe('success');
});

it('records a failed configuration save where the controller already catches', function () {
    Http::fake([
        '*/lines/butter-bun' => Http::response(['detail' => 'Training failed after update: boom'], 500),
    ]);

    $this->from('/konfigurasi-pabrik')
        ->post('/konfigurasi-pabrik', logRecCfgParams())
        ->assertRedirect('/konfigurasi-pabrik')
        ->assertSessionHasErrors('config');

    $log = logRecLatestWithStatus(ActivityAction::UpdateConfig->value, 'failed');
    expect($log)->not->toBeNull()
        ->and($log->metadata['error'] ?? '')->toContain('Training failed');
    expect(FactoryConfiguration::count())->toBe(0);
});

it('records a manage-user approve with operation and target_user_id metadata', function () {
    $admin = User::factory()->admin()->create(['is_active' => true]);
    $waiting = User::factory()->productionManager()->create(['is_active' => false]);

    $this->actingAs($admin)
        ->post(route('admin.users.approve', $waiting))
        ->assertRedirect(route('admin.users.index'));

    $log = logRecLatestLog(ActivityAction::ManageUser->value);
    expect($log)->not->toBeNull()
        ->and($log->user_id)->toBe($admin->id)
        ->and($log->metadata['operation'] ?? null)->toBe('approve')
        ->and($log->metadata['target_user_id'] ?? null)->toBe($waiting->id)
        ->and($log->metadata['status'] ?? null)->toBe('success')
        ->and($log->subject_type)->toBe(User::class)
        ->and($log->subject_id)->toBe($waiting->id);
});

it('persists the inactive-blocked login with guest user and email metadata', function () {
    Auth::logout();

    User::factory()->productionManager()->create([
        'email' => 'menunggu-log@planoptima.test',
        'password' => 'password',
        'is_active' => false,
    ]);

    $this->post(route('auth.login.store'), [
        'email' => 'menunggu-log@planoptima.test',
        'password' => 'password',
    ])->assertRedirect(route('auth.login'));

    $log = logRecLatestLog(ActivityAction::Login->value);
    expect($log)->not->toBeNull()
        ->and($log->user_id)->toBeNull()
        ->and($log->metadata['status'] ?? null)->toBe('failed_inactive')
        ->and($log->metadata['email'] ?? null)->toBe('menunggu-log@planoptima.test');
});

it('does not write a manage-user log when a guard blocks reject', function () {
    $admin = User::factory()->admin()->create(['is_active' => true]);
    $active = User::factory()->productionManager()->create(['is_active' => true]);

    $this->actingAs($admin)
        ->post(route('admin.users.reject', $active))
        ->assertSessionHas('error');

    $count = ActivityLog::query()
        ->where('user_id', $admin->id)
        ->where('action', ActivityAction::ManageUser->value)
        ->count();

    expect($count)->toBe(0);
});
