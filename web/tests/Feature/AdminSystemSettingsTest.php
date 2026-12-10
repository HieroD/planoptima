<?php

use App\Models\User;
use Illuminate\Contracts\Foundation\MaintenanceMode;
use Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

beforeEach(function () {
    config([
        'app.name' => 'PlanOptimaUji',
        'app.env' => 'testing',
        'planoptima.facility_name' => 'Roti Uji Makmur',
        'services.sim.base_url' => 'http://sim-uji.test:9999',
        'services.sim.line_id' => 'line-uji-42',
        'services.sim.timeout' => 17,
    ]);
});

function setAdmin(): User
{
    return User::factory()->admin()->create(['is_active' => true]);
}

it('shows the real config values and maintenance off status to an admin', function () {
    $admin = setAdmin();

    $response = $this->actingAs($admin)->get(route('admin.settings'));

    $response->assertOk()
        ->assertViewHas('appName', 'PlanOptimaUji')
        ->assertViewHas('appEnv', 'testing')
        ->assertViewHas('facilityName', 'Roti Uji Makmur')
        ->assertViewHas('simBaseUrl', 'http://sim-uji.test:9999')
        ->assertViewHas('simLineId', 'line-uji-42')
        ->assertViewHas('simTimeout', 17)
        ->assertViewHas('isMaintenance', false)
        ->assertViewHas('maintenanceStatusText', 'Mode perawatan nonaktif')
        ->assertViewHas('registrationPolicy', 'PM mendaftar -> menunggu persetujuan admin; admin hanya dibuat admin')
        ->assertSee('Pengaturan Sistem', false)
        ->assertSee('PlanOptimaUji', false)
        ->assertSee('testing', false)
        ->assertSee('Roti Uji Makmur', false)
        ->assertSee('http://sim-uji.test:9999', false)
        ->assertSee('line-uji-42', false)
        ->assertSee('PM mendaftar -&gt; menunggu persetujuan admin; admin hanya dibuat admin', false)
        ->assertSee('Mode perawatan nonaktif', false)
        ->assertSee('date', false)
        ->assertSee('demand', false)
        ->assertSee('Satu berkas wajib diunggah', false)
        ->assertSee('minimal 5 baris', false)
        ->assertSee('peringatan jika kurang dari 50 baris', false)
        ->assertSee('Aktifkan Mode Perawatan', false);

    $html = (string) $response->getContent();

    // Row-scoped: the maintenance status label must sit with its badge tone.
    expect($html)->toMatch('/bg-success-soft text-success[\s\S]*?<span>Mode perawatan nonaktif<\/span>/')
        ->and($html)->not->toContain('Mode perawatan aktif');
});

it('shows maintenance on status and the off form when the app is down for maintenance', function () {
    $admin = setAdmin();

    // Contract mock only: no artisan down, no storage/framework files.
    // isDownForMaintenance() delegates to MaintenanceMode::active().
    $this->mock(MaintenanceMode::class, fn ($mock) => $mock
        ->shouldReceive('active')->andReturn(true)
        ->shouldReceive('data')->andReturn([]));

    // Real middleware stack (auth/session/role + maintenance prevention with
    // the settings exemption): the admin must still reach the recovery page.
    $response = $this->actingAs($admin)->get(route('admin.settings'));

    $response->assertOk()
        ->assertViewHas('isMaintenance', true)
        ->assertViewHas('maintenanceStatusText', 'Mode perawatan aktif')
        ->assertSee('Mode perawatan aktif', false)
        ->assertSee('Nonaktifkan Mode Perawatan', false)
        ->assertDontSee('Aktifkan Mode Perawatan', false);

    $html = (string) $response->getContent();

    expect($html)->toMatch('/bg-danger-soft text-danger[\s\S]*?<span>Mode perawatan aktif<\/span>/')
        ->and($html)->not->toContain('Mode perawatan nonaktif')
        ->and($html)->toContain('<input type="hidden" name="enabled" value="0">');
});

it('turns maintenance on through the mocked Artisan facade', function () {
    $admin = setAdmin();

    Artisan::shouldReceive('call')->once()->with('down')->andReturn(0);

    $this->actingAs($admin)
        ->from(route('admin.settings'))
        ->post(route('admin.settings.maintenance'), ['enabled' => true])
        ->assertRedirect(route('admin.settings'))
        ->assertSessionHas('success', 'Mode perawatan berhasil diaktifkan.');
});

it('turns maintenance off through the mocked Artisan facade', function () {
    $admin = setAdmin();

    Artisan::shouldReceive('call')->once()->with('up')->andReturn(0);

    $this->actingAs($admin)
        ->from(route('admin.settings'))
        ->post(route('admin.settings.maintenance'), ['enabled' => false])
        ->assertRedirect(route('admin.settings'))
        ->assertSessionHas('success', 'Mode perawatan berhasil dinonaktifkan.');
});

it('rejects a non-boolean enabled flag without calling Artisan', function () {
    $admin = setAdmin();

    Artisan::shouldReceive('call')->never();

    $this->actingAs($admin)
        ->from(route('admin.settings'))
        ->post(route('admin.settings.maintenance'), ['enabled' => 'mungkin'])
        ->assertSessionHasErrors('enabled');
});

it('forbids a production manager from the settings page', function () {
    $manager = User::factory()->productionManager()->create(['is_active' => true]);

    $this->actingAs($manager)
        ->get(route('admin.settings'))
        ->assertForbidden();
});

it('forbids a production manager from toggling maintenance', function () {
    $manager = User::factory()->productionManager()->create(['is_active' => true]);

    Artisan::shouldReceive('call')->never();

    $this->actingAs($manager)
        ->post(route('admin.settings.maintenance'), ['enabled' => true])
        ->assertForbidden();
});

it('requires authentication for the settings page', function () {
    $this->get(route('admin.settings'))->assertRedirect(route('auth.login'));
});

it('registers the settings routes inside the auth session admin middleware group', function () {
    $index = Route::getRoutes()->getByName('admin.settings');
    $maintenance = Route::getRoutes()->getByName('admin.settings.maintenance');

    expect($index?->middleware())->toContain('auth.session')
        ->and($index?->middleware())->toContain('role:admin')
        ->and($maintenance?->middleware())->toContain('auth.session')
        ->and($maintenance?->middleware())->toContain('role:admin');
});

it('exempts the settings routes from maintenance prevention while other paths stay blocked', function () {
    $admin = setAdmin();

    // Contract mock only: no artisan down, no storage/framework files.
    $this->mock(MaintenanceMode::class, fn ($mock) => $mock
        ->shouldReceive('active')->andReturnTrue()
        ->shouldReceive('data')->andReturn([]));

    // Exempt recovery path stays reachable with the real middleware stack.
    $this->actingAs($admin)->get(route('admin.settings'))->assertOk();

    // A non-exempt path is still blocked by the maintenance middleware.
    $this->actingAs($admin)->get(route('admin.dashboard'))->assertStatus(503);
});

it('configures the maintenance prevention exemption for the settings paths', function () {
    $middleware = app(PreventRequestsDuringMaintenance::class);

    expect($middleware->getExcludedPaths())->toContain('admin/settings')
        ->and($middleware->getExcludedPaths())->toContain('admin/settings/maintenance');
});
