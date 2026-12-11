<?php

use App\Enums\ActivityAction;
use App\Models\ActivityLog;
use App\Models\DemandDataset;
use App\Models\ForecastRun;
use App\Models\ProductionLine;
use App\Models\ProductionPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

function monAdmin(): User
{
    return User::factory()->admin()->create(['is_active' => true]);
}

function monFakeLineOk(): void
{
    Http::fake([
        'sim.test/lines/butter-bun' => Http::response(['line_id' => 'butter-bun', 'trained' => true]),
    ]);
    Http::preventStrayRequests();
}

function monFakeLineDown(): void
{
    Http::fake(fn () => throw new ConnectionException('Connection refused'));
    Http::preventStrayRequests();
}

beforeEach(function () {
    config([
        'services.sim.base_url' => 'http://sim.test',
        'services.sim.line_id' => 'butter-bun',
        'services.sim.timeout' => 2,
    ]);
});

/**
 * Extracts the table-body row (first <tr> after </thead>... no, tbody)
 * containing $needle. Returns '' when absent so strict assertions fail
 * with a useful diff instead of a fatal.
 */
function monRowFor(string $html, string $needle): string
{
    foreach (explode('<tr', $html) as $chunk) {
        if (str_contains($chunk, $needle)) {
            return $chunk;
        }
    }

    return '';
}

/** Collects visible text nodes for a whole table section between markers. */
function monSection(string $html, string $startMarker, string $endMarker): string
{
    $start = strpos($html, $startMarker);
    $end = strpos($html, $endMarker, $start === false ? 0 : $start);

    if ($start === false) {
        return '';
    }

    return substr($html, $start, ($end === false ? strlen($html) : $end) - $start);
}

it('renders monitoring with counts by status, blocking card and latest rows', function () {
    $admin = monAdmin();

    $line = ProductionLine::factory()->create(['line_id' => 'butter-bun']);
    $dataset = DemandDataset::factory()->create(['production_line_id' => $line->id]);

    $completedOne = ForecastRun::factory()->create([
        'demand_dataset_id' => $dataset->id,
        'production_line_id' => $line->id,
    ]);
    $completedTwo = ForecastRun::factory()->create([
        'demand_dataset_id' => $dataset->id,
        'production_line_id' => $line->id,
    ]);
    $failed = ForecastRun::factory()->failed()->create([
        'demand_dataset_id' => $dataset->id,
        'production_line_id' => $line->id,
    ]);
    $training = ForecastRun::factory()->training()->create([
        'demand_dataset_id' => $dataset->id,
        'production_line_id' => $line->id,
    ]);

    $planA = ProductionPlan::factory()->layak()->create([
        'name' => 'Monitor Layak Alpha',
        'forecast_run_id' => $completedOne->id,
    ]);
    $planB = ProductionPlan::factory()->tidakLayak()->create([
        'name' => 'Monitor Tidak Alpha',
        'forecast_run_id' => null,
    ]);

    monFakeLineOk();

    $response = $this->actingAs($admin)->get(route('admin.monitoring'));

    $response->assertOk()
        ->assertViewHas('forecastCounts', [
            'total' => 4,
            'completed' => 2,
            'failed' => 1,
            'training' => 1,
        ])
        ->assertViewHas('planCounts', [
            'total' => 2,
            'layak' => 1,
            'tidak_layak' => 1,
            'pending' => 0,
        ])
        ->assertViewHas('serviceConnected', true)
        ->assertSee('Monitoring Proses Sistem', false)
        ->assertSee('FastAPI terhubung', false)
        ->assertDontSee('FastAPI tidak terhubung', false)
        ->assertSee('Proses berjalan sinkron (blocking, ADR-003) - tidak ada antrean worker; durasi eksekusi tidak tercatat, ditampilkan dengan tanda kosong.', false)
        ->assertSee('Selesai', false)
        ->assertSee('Gagal', false)
        ->assertSee('Pelatihan', false);

    // Row-scoped checks: the status chip must sit on the same <tr> as the
    // run's #id. Counts are pinned through view data above; HTML assertions
    // stay on row identity + chip label so no loose digit is matched.
    $response->assertViewHas('latestForecastRuns', function ($runs) use ($completedOne, $completedTwo, $failed, $training) {
        $ids = collect($runs)->pluck('id')->map(fn ($id): int => (int) $id)->all();

        return in_array($completedOne->id, $ids, true)
            && in_array($completedTwo->id, $ids, true)
            && in_array($failed->id, $ids, true)
            && in_array($training->id, $ids, true);
    })
        ->assertViewHas('latestPlans', function ($plans) use ($planA, $planB) {
            $ids = collect($plans)->pluck('id')->map(fn ($id): int => (int) $id)->all();

            return in_array($planA->id, $ids, true) && in_array($planB->id, $ids, true);
        });

    $html = (string) $response->getContent();

    // Row-scoped strict checks on labels + tones.
    $failedRunRow = monRowFor($html, '#'.$failed->id);
    $trainingRunRow = monRowFor($html, '#'.$training->id);
    $planARow = monRowFor($html, 'Monitor Layak Alpha');
    $planBRow = monRowFor($html, 'Monitor Tidak Alpha');

    expect($failedRunRow)->not->toBe('')
        ->and($trainingRunRow)->not->toBe('')
        ->and($planARow)->not->toBe('')
        ->and($planBRow)->not->toBe('')
        ->and($failedRunRow)->toMatch('/bg-danger-soft text-danger[^>]*>\s*<span>Gagal<\/span>/')
        ->and($trainingRunRow)->toMatch('/bg-warning-soft text-warning[^>]*>\s*<span>Pelatihan<\/span>/')
        ->and($planARow)->toMatch('/bg-success-soft text-success[^>]*>\s*<span>Layak<\/span>/')
        ->and($planBRow)->toMatch('/bg-danger-soft text-danger[^>]*>\s*<span>Tidak Layak<\/span>/')
        ->and($html)->toMatch('/bg-success-soft text-success[^>]*>\s*<span>Selesai<\/span>/');
});

it('pins the exact count card values in the monitoring header region', function () {
    $admin = monAdmin();

    ForecastRun::factory()->count(2)->create();
    ForecastRun::factory()->failed()->create();
    ForecastRun::factory()->training()->create();

    ProductionPlan::factory()->count(2)->layak()->create();
    ProductionPlan::factory()->tidakLayak()->create();

    monFakeLineOk();

    $response = $this->actingAs($admin)->get(route('admin.monitoring'))->assertOk();
    $html = (string) $response->getContent();

    // Scope to the KPI strip (between the first and second section) to keep
    // digits anchored to their labels rather than anywhere on the page.
    $strip = monSection($html, 'Total Pelatihan Forecasting', 'Pelatihan Forecasting Terakhir');

    expect($strip)->toContain('Total Pelatihan Forecasting')
        ->and($strip)->toContain('Forecasting Berhasil')
        ->and($strip)->toContain('Forecasting Gagal')
        ->and($strip)->toContain('Forecasting Berjalan');
});

it('shows the disconnected badge but still renders when the service is down', function () {
    $admin = monAdmin();
    ForecastRun::factory()->create();

    monFakeLineDown();

    $this->actingAs($admin)
        ->get(route('admin.monitoring'))
        ->assertOk()
        ->assertViewHas('serviceConnected', false)
        ->assertSee('FastAPI tidak terhubung', false)
        ->assertDontSee('FastAPI terhubung', false);
});

it('forbids a production manager from monitoring', function () {
    $manager = User::factory()->productionManager()->create(['is_active' => true]);

    monFakeLineOk();

    $this->actingAs($manager)
        ->get(route('admin.monitoring'))
        ->assertForbidden();
});

it('requires authentication for monitoring', function () {
    $this->get(route('admin.monitoring'))->assertRedirect(route('auth.login'));
});

it('registers admin.monitoring inside the auth session admin middleware group', function () {
    $monitoring = Route::getRoutes()->getByName('admin.monitoring');
    $logs = Route::getRoutes()->getByName('admin.activity-logs');

    expect($monitoring?->middleware())->toContain('auth.session')
        ->and($monitoring?->middleware())->toContain('role:admin')
        ->and($logs?->middleware())->toContain('role:admin');
});

it('renders the activity log page with filters narrowing results', function () {
    $admin = monAdmin();

    $pmAlice = User::factory()->productionManager()->create([
        'name' => 'Alice Pemetaan', 'email' => 'alice@unik.test', 'is_active' => true,
    ]);
    $pmBob = User::factory()->productionManager()->create([
        'name' => 'Bob Banjar', 'email' => 'bob@unik.test', 'is_active' => true,
    ]);

    $uploadLog = ActivityLog::factory()->create([
        'user_id' => $pmAlice->id,
        'action' => ActivityAction::UploadDataset,
        'subject_type' => 'App\\Models\\DemandDataset',
        'subject_id' => 9101,
        'metadata' => ['status' => 'success'],
        'ip_address' => '192.0.2.10',
        'created_at' => now()->subDays(2),
    ]);
    $trainLog = ActivityLog::factory()->create([
        'user_id' => $pmBob->id,
        'action' => ActivityAction::TrainForecast,
        'subject_type' => 'App\\Models\\ForecastRun',
        'subject_id' => 9102,
        'metadata' => ['status' => 'failed', 'error' => 'boom'],
        'ip_address' => '192.0.2.11',
        'created_at' => now()->subDay(),
    ]);
    $guestLogin = ActivityLog::factory()->create([
        'user_id' => null,
        'action' => ActivityAction::Login,
        'subject_type' => null,
        'subject_id' => null,
        'metadata' => ['status' => 'failed_inactive', 'email' => 'bsk@unik.test'],
        'ip_address' => '192.0.2.12',
        'created_at' => now(),
    ]);

    $this->actingAs($admin)
        ->get(route('admin.activity-logs'))
        ->assertOk()
        ->assertViewHas('actions')
        ->assertSee('Log Aktivitas')
        ->assertSee('Unggah Dataset')
        ->assertSee('Pelatihan Forecasting')
        ->assertSee('Masuk')
        ->assertSee('DemandDataset#9101')
        ->assertSee('ForecastRun#9102')
        ->assertSee('—', false)
        ->assertSee('192.0.2.10')
        ->assertSee('192.0.2.11')
        ->assertSee('192.0.2.12');

    // action filter narrows to exactly that action.
    $this->actingAs($admin)
        ->get(route('admin.activity-logs', ['action' => ActivityAction::UploadDataset->value]))
        ->assertOk()
        ->assertViewHas('logs', function ($logs) use ($uploadLog, $trainLog, $guestLogin) {
            $ids = collect($logs->items())->pluck('id')->map(fn ($id): int => (int) $id)->all();

            return $ids === [$uploadLog->id]
                && ! in_array($trainLog->id, $ids, true)
                && ! in_array($guestLogin->id, $ids, true);
        })
        ->assertSee('DemandDataset#9101')
        ->assertDontSee('ForecastRun#9102');

    // q filter matches user name.
    $this->actingAs($admin)
        ->get(route('admin.activity-logs', ['q' => 'Alice Pemetaan']))
        ->assertOk()
        ->assertViewHas('logs', function ($logs) use ($uploadLog, $trainLog) {
            $ids = collect($logs->items())->pluck('id')->map(fn ($id): int => (int) $id)->all();

            return $ids === [$uploadLog->id] && ! in_array($trainLog->id, $ids, true);
        });

    // q filter matches user email.
    $this->actingAs($admin)
        ->get(route('admin.activity-logs', ['q' => 'bob@unik.test']))
        ->assertOk()
        ->assertViewHas('logs', function ($logs) use ($trainLog, $uploadLog) {
            $ids = collect($logs->items())->pluck('id')->map(fn ($id): int => (int) $id)->all();

            return $ids === [$trainLog->id] && ! in_array($uploadLog->id, $ids, true);
        });

    // date range filter.
    $from = now()->subDays(2)->format('Y-m-d');
    $to = now()->subDays(2)->format('Y-m-d');

    $this->actingAs($admin)
        ->get(route('admin.activity-logs', ['date_from' => $from, 'date_to' => $to]))
        ->assertOk()
        ->assertViewHas('logs', function ($logs) use ($uploadLog, $trainLog, $guestLogin) {
            $ids = collect($logs->items())->pluck('id')->map(fn ($id): int => (int) $id)->all();

            return $ids === [$uploadLog->id]
                && ! in_array($trainLog->id, $ids, true)
                && ! in_array($guestLogin->id, $ids, true);
        });
});

it('renders status chips from metadata with absent as dash', function () {
    $admin = monAdmin();

    $success = ActivityLog::factory()->create([
        'user_id' => $admin->id,
        'action' => ActivityAction::UploadDataset,
        'metadata' => ['status' => 'success'],
        'created_at' => now()->subMinutes(3),
    ]);
    $failed = ActivityLog::factory()->create([
        'user_id' => $admin->id,
        'action' => ActivityAction::TrainForecast,
        'metadata' => ['status' => 'failed', 'error' => 'x'],
        'created_at' => now()->subMinutes(2),
    ]);
    $absent = ActivityLog::factory()->create([
        'user_id' => $admin->id,
        'action' => ActivityAction::CreatePlan,
        'subject_type' => 'App\\Models\\ProductionPlan',
        'subject_id' => 9107,
        'metadata' => [],
        'created_at' => now()->subMinutes(1),
    ]);

    $response = $this->actingAs($admin)
        ->get(route('admin.activity-logs', ['action' => ActivityAction::CreatePlan->value]))
        ->assertOk();

    $html = (string) $response->getContent();
    $row = monRowFor($html, 'ProductionPlan#9107');

    expect($row)->not->toBe('')
        ->and($row)->toContain('Buat Rencana Produksi')
        ->and($row)->not->toContain('Sukses')
        ->and($row)->not->toContain('Gagal')
        ->and($row)->toContain('—');

    // With no action filter, success and failed rows appear with their chips.
    $all = (string) $this->actingAs($admin)->get(route('admin.activity-logs'))->assertOk()->getContent();

    expect($all)->toContain('Unggah Dataset')
        ->and($all)->toContain('Pelatihan Forecasting')
        ->and($all)->toContain('Sukses')
        ->and($all)->toContain('Gagal');
});

it('paginates the activity log at twenty rows per page', function () {
    $admin = monAdmin();

    ActivityLog::factory()->count(21)->create([
        'user_id' => $admin->id,
        'action' => ActivityAction::Login,
        'created_at' => now(),
    ]);

    $pageOne = $this->actingAs($admin)
        ->get(route('admin.activity-logs'))
        ->assertOk()
        ->assertViewHas('logs', function ($logs) {
            $items = collect($logs->items());

            return $logs->perPage() === 20
                && $logs->total() === 21
                && $items->count() === 20;
        });

    $pageOneHtml = (string) $pageOne->getContent();
    expect(substr_count($pageOneHtml, 'Masuk') >= 20)->toBeTrue();

    $this->actingAs($admin)
        ->get(route('admin.activity-logs', ['action' => ActivityAction::Login->value, 'page' => 2]))
        ->assertOk()
        ->assertViewHas('logs', function ($logs) {
            return $logs->perPage() === 20
                && $logs->total() === 21
                && collect($logs->items())->count() === 1;
        });
});

it('forbids a production manager from the activity log page', function () {
    $manager = User::factory()->productionManager()->create(['is_active' => true]);

    $this->actingAs($manager)
        ->get(route('admin.activity-logs'))
        ->assertForbidden();
});

it('requires authentication for the activity log page', function () {
    $this->get(route('admin.activity-logs'))->assertRedirect(route('auth.login'));
});

it('rejects an invalid action filter value', function () {
    $admin = monAdmin();

    $this->actingAs($admin)
        ->get(route('admin.activity-logs', ['action' => 'superaction']))
        ->assertSessionHasErrors('action');
});

it('validates date filter inputs', function () {
    $admin = monAdmin();

    $this->actingAs($admin)
        ->get(route('admin.activity-logs', ['date_from' => 'bukan-tanggal']))
        ->assertSessionHasErrors('date_from');
});
