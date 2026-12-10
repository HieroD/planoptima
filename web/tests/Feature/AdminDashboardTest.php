<?php

use App\Enums\ActivityAction;
use App\Models\ActivityLog;
use App\Models\ForecastRun;
use App\Models\ProductionPlan;
use App\Models\User;
use GuzzleHttp\Psr7\Response;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Session;

uses(RefreshDatabase::class);

beforeEach(function () {
    config([
        'services.sim.base_url' => 'http://sim.test',
        'services.sim.line_id' => 'butter-bun',
        'services.sim.timeout' => 2,
    ]);

    Http::preventStrayRequests();
});

/**
 * Create the dashboard fixture set: 2 active PMs, 1 waiting PM, 1 active
 * admin (the acting user), 2 completed + 1 failed forecast runs, 2 layak +
 * 1 tidak layak plans, and activity logs that exercise the 14-day trend.
 *
 * @return array{admin: User, activity_user: User}
 */
function adminDashboardFixture(): array
{
    $admin = User::factory()->admin()->create(['is_active' => true]);
    User::factory()->productionManager()->create(['is_active' => true]);
    User::factory()->productionManager()->create(['is_active' => true]);
    User::factory()->productionManager()->create(['is_active' => false]);
    $activityUser = User::factory()->productionManager()->create(['is_active' => true]);

    ForecastRun::factory()->count(2)->create();
    ForecastRun::factory()->failed()->create();

    ProductionPlan::factory()->count(2)->layak()->create();
    ProductionPlan::factory()->tidakLayak()->create();

    ActivityLog::factory()->for($activityUser)->create([
        'action' => ActivityAction::UploadDataset->value,
        'created_at' => now(),
    ]);
    ActivityLog::factory()->for($activityUser)->create([
        'action' => ActivityAction::TrainForecast->value,
        'created_at' => now(),
    ]);
    ActivityLog::factory()->for($activityUser)->create([
        'action' => ActivityAction::CreatePlan->value,
        'created_at' => now()->subDay(),
    ]);
    ActivityLog::factory()->for($activityUser)->create([
        'action' => ActivityAction::Login->value,
        'created_at' => now()->subDays(13)->addHours(1),
    ]);
    ActivityLog::factory()->for($activityUser)->create([
        'action' => ActivityAction::Logout->value,
        'created_at' => now()->subDays(14),
    ]);
    ActivityLog::factory()->for($activityUser)->create([
        'action' => ActivityAction::Login->value,
        'created_at' => now()->subDays(15),
    ]);

    return ['admin' => $admin, 'activity_user' => $activityUser];
}

it('shows the summary counts, service status, trend and recent activity to an admin', function () {
    ['admin' => $admin, 'activity_user' => $activityUser] = adminDashboardFixture();

    Http::fake([
        'sim.test/lines/butter-bun' => Http::response(['line_id' => 'butter-bun', 'trained' => true]),
    ]);

    $this->actingAs($admin)
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertViewHasAll([
            'totalUsers' => 5,
            'activeUsers' => 4,
            'waitingUsers' => 1,
            'adminUsers' => 1,
            'totalForecastRuns' => 6,
            'completedForecastRuns' => 5,
            'totalPlans' => 3,
            'layakPlans' => 2,
            'serviceConnected' => true,
        ])
        ->assertSee('Dashboard Admin')
        ->assertSee('Total Pengguna')
        ->assertSee('Pengguna Aktif')
        ->assertSee('Menunggu Persetujuan')
        ->assertSee('Admin Aktif')
        ->assertSee('Total Pelatihan Forecasting')
        ->assertSee('Forecasting Selesai')
        ->assertSee('Total Rencana Produksi')
        ->assertSee('Rencana Layak')
        ->assertSee('FastAPI terhubung')
        ->assertDontSee('FastAPI tidak terhubung')
        ->assertSee('Aktivitas 14 Hari Terakhir')
        ->assertSee('Aktivitas Terbaru')
        ->assertSee($activityUser->name)
        ->assertSee(e($activityUser->email));

});

it('embeds zero-filled 14-day trend series in the dashboard page', function () {
    ['admin' => $admin] = adminDashboardFixture();

    Http::fake([
        'sim.test/lines/butter-bun' => Http::response(['line_id' => 'butter-bun', 'trained' => true]),
    ]);

    $expectedCounts = array_fill(0, 14, 0);
    $expectedCounts[0] = 1;
    $expectedCounts[12] = 1;
    $expectedCounts[13] = 2;

    $expectedLabels = collect(range(0, 13))
        ->map(fn (int $offset): string => now()->subDays(13 - $offset)->format('Y-m-d'))
        ->all();

    $response = $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk();

    $html = (string) $response->getContent();

    // The chart payload is the only JSON island in the page; extract it.
    $payloadJson = null;

    if (preg_match('/x-data=\'activityTrend\(\{ payload: (\{.*?\}) \}\)\'/s', $html, $matches) === 1) {
        $payloadJson = stripslashes($matches[1]);
    }

    expect($payloadJson)->not->toBeNull('activity trend payload must be embedded in the page');

    $payload = json_decode($payloadJson, true);

    expect($payload['labels'])->toBe($expectedLabels)
        ->and($payload['counts'])->toBe($expectedCounts)
        ->and($payload['labels'][13])->toBe(now()->format('Y-m-d'))
        ->and($payload['counts'][13])->toBe(2);
});

it('still renders when the service probe fails with a connection exception', function () {
    ['admin' => $admin] = adminDashboardFixture();

    Http::fake(fn () => throw new ConnectionException('Connection refused'));

    $this->actingAs($admin)
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee('FastAPI tidak terhubung')
        ->assertDontSee('FastAPI terhubung');
});

it('shows disconnected when the service probe returns an error status', function () {
    ['admin' => $admin] = adminDashboardFixture();

    Http::fake([
        'sim.test/lines/butter-bun' => Http::response('boom', 500),
    ]);

    $this->actingAs($admin)
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee('FastAPI tidak terhubung')
        ->assertDontSee('FastAPI terhubung');
});

it('shows disconnected when the service probe returns a missing line', function () {
    ['admin' => $admin] = adminDashboardFixture();

    Http::fake([
        'sim.test/lines/butter-bun' => Http::response(['detail' => 'missing'], 404),
    ]);

    $this->actingAs($admin)
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee('FastAPI tidak terhubung')
        ->assertDontSee('FastAPI terhubung');
});

it('keeps the dashboard counts reachable when the service throws a request exception', function () {
    ['admin' => $admin] = adminDashboardFixture();

    Http::fake(fn () => throw new RequestException(new Illuminate\Http\Client\Response(new Response(503))));

    $this->actingAs($admin)
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee('FastAPI tidak terhubung')
        ->assertSee('Total Pengguna');
});

it('forbids a production manager from the admin dashboard', function () {
    $manager = User::factory()->productionManager()->create(['is_active' => true]);

    Http::fake([
        'sim.test/lines/butter-bun' => Http::response(['line_id' => 'butter-bun']),
    ]);

    $this->actingAs($manager)
        ->get(route('admin.dashboard'))
        ->assertForbidden();
});

it('requires authentication for the admin dashboard', function () {
    $this->get(route('admin.dashboard'))->assertRedirect(route('auth.login'));
});

it('renders a logout form on the admin dashboard', function () {
    ['admin' => $admin] = adminDashboardFixture();

    Http::fake([
        'sim.test/lines/butter-bun' => Http::response(['line_id' => 'butter-bun', 'trained' => true]),
    ]);

    $this->actingAs($admin)
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee('action="'.route('auth.logout').'"', false)
        ->assertSee('Keluar');
});

it('renders a logout form in the production manager shell', function () {
    $manager = User::factory()->productionManager()->create(['is_active' => true]);

    Http::fake([
        'sim.test/lines/butter-bun' => Http::response(['detail' => 'missing'], 404),
    ]);

    $this->actingAs($manager)
        ->get('/dashboard')
        ->assertOk()
        ->assertSee('action="'.route('auth.logout').'"', false);
});

it('redirects an admin login to the admin dashboard when no intended url exists', function () {
    User::factory()->admin()->create([
        'email' => 'admin-landing@planoptima.test',
        'password' => 'password',
        'is_active' => true,
    ]);

    $this->post(route('auth.login.store'), [
        'email' => 'admin-landing@planoptima.test',
        'password' => 'password',
    ])->assertRedirect(route('admin.dashboard'));

    $this->assertAuthenticated();
});

it('keeps an intended url ahead of the role-aware landing', function () {
    User::factory()->admin()->create([
        'email' => 'admin-intended@planoptima.test',
        'password' => 'password',
        'is_active' => true,
    ]);

    $manager = User::factory()->productionManager()->create(['is_active' => true]);

    $this->withSession(['url.intended' => route('profil.index')])
        ->post(route('auth.login.store'), [
            'email' => 'admin-intended@planoptima.test',
            'password' => 'password',
        ])->assertRedirect(route('profil.index'));

    $this->post(route('auth.logout'));

    $this->withSession(['url.intended' => route('konfigurasi-pabrik.index')])
        ->post(route('auth.login.store'), [
            'email' => $manager->email,
            'password' => 'password',
        ])->assertRedirect(route('konfigurasi-pabrik.index'));
});

it('registers the auth.session middleware on both role route groups', function () {
    $dashboard = Route::getRoutes()->getByName('dashboard');
    $adminDashboard = Route::getRoutes()->getByName('admin.dashboard');

    expect($dashboard?->middleware())->toContain('auth.session')
        ->and($adminDashboard?->middleware())->toContain('auth.session');
});

it('invalidates the other session after a password change through auth.session', function () {
    $owner = User::factory()->productionManager()->create([
        'email' => 'owner-authsession@planoptima.test',
        'password' => 'password-lama-1',
        'is_active' => true,
    ]);

    // Session A (the browser that changes the password) and session B (another device).
    $this->actingAs($owner);
    Session::put('password_hash_web', $owner->getAuthPassword());

    $secondSession = [
        'password_hash_web' => $owner->getAuthPassword(),
        '_token' => Session::token(),
    ];

    app('session.store')->put('password_hash_web', $owner->getAuthPassword());
    $this->withSession($secondSession);

    $this->post(route('profile.password'), [
        'current_password' => 'password-lama-1',
        'password' => 'password-baru-1',
        'password_confirmation' => 'password-baru-1',
    ])->assertRedirect(route('profil.index'));

    $this->assertAuthenticatedAs($owner);

    // The middleware refreshes the changing session to the new hash (stored HMAC'd)...
    expect(Session::get('password_hash_web'))
        ->toBe(Auth::guard('web')->hashPasswordForCookie($owner->fresh()->getAuthPassword()));

    // ...while the other browser still carries the old hash, so its next
    // request through auth.session is logged out.
    $request = Request::create(route('dashboard'));
    $request->setUserResolver(fn () => $owner);
    $request->setLaravelSession(app('session.store'));

    app('session.store')->put('password_hash_web', $secondSession['password_hash_web']);

    $thrown = null;

    try {
        app(AuthenticateSession::class)->handle($request, function () {
            return response('ok');
        });
    } catch (AuthenticationException $exception) {
        $thrown = $exception;
    }

    expect($thrown)->not->toBeNull('the stale second session must be rejected by auth.session')
        ->and(Auth::guard('web')->user())->toBeNull();
});
