<?php

use App\Enums\ActivityAction;
use App\Enums\UserRole;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

function authSignupPayload(array $overrides = []): array
{
    return array_merge([
        'name' => 'Sari Pabrik',
        'facility_name' => 'Roti Sari',
        'industry_type' => 'roti',
        'email' => 'sari@roti.test',
        'password' => 'rahasia123',
        'password_confirmation' => 'rahasia123',
        'tos' => '1',
    ], $overrides);
}

it('shows the login and signup pages to guests', function () {
    $this->get(route('auth.login'))->assertOk()->assertSee('Masuk');
    $this->get(route('auth.signup'))->assertOk()
        ->assertSee('Pendaftaran akun Admin hanya melalui administrator organisasi.');
});

it('logs in an active production manager and redirects to the dashboard', function () {
    Http::fake([
        'sim.test/lines/*' => Http::response([
            'line_id' => 'butter-bun',
            'name' => 'Roti Manis',
            'trained' => true,
            'weeks' => 12,
            'dataset_exists' => false,
            'forecast_exists' => false,
            'e_alpha' => null,
            'dates' => [],
            'actual' => [],
            'forecast' => [],
            'lower' => [],
            'upper' => [],
        ]),
    ]);
    config([
        'services.sim.base_url' => 'http://sim.test',
        'services.sim.line_id' => 'butter-bun',
        'services.sim.timeout' => 2,
    ]);

    $manager = User::factory()->productionManager()->create([
        'email' => 'manager@planoptima.test',
        'password' => 'password',
        'is_active' => true,
    ]);

    $this->post(route('auth.login.store'), [
        'email' => 'manager@planoptima.test',
        'password' => 'password',
    ])->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($manager);

    $this->assertDatabaseHas('activity_logs', [
        'user_id' => $manager->id,
        'action' => ActivityAction::Login->value,
    ]);
    expect(ActivityLog::where('action', ActivityAction::Login->value)->first()?->metadata['status'])->toBe('success');
});

it('keeps a wrong password on the login page with errors', function () {
    User::factory()->productionManager()->create([
        'email' => 'manager@planoptima.test',
        'password' => 'password',
        'is_active' => true,
    ]);

    $this->post(route('auth.login.store'), [
        'email' => 'manager@planoptima.test',
        'password' => 'salah-password',
    ])->assertRedirect(route('auth.login'))
        ->assertSessionHasErrors('email');

    $this->assertGuest();
});

it('blocks an inactive account with the waiting message', function () {
    User::factory()->productionManager()->create([
        'email' => 'menunggu@planoptima.test',
        'password' => 'password',
        'is_active' => false,
    ]);

    $this->post(route('auth.login.store'), [
        'email' => 'menunggu@planoptima.test',
        'password' => 'password',
    ])->assertRedirect(route('auth.login'))
        ->assertSessionHasErrors(['email' => 'Akun menunggu persetujuan admin.']);

    $this->assertGuest();

    $log = ActivityLog::where('action', ActivityAction::Login->value)->first();
    expect($log?->user_id)->toBeNull()
        ->and($log?->metadata['status'])->toBe('failed_inactive')
        ->and($log?->metadata['email'])->toBe('menunggu@planoptima.test');
});

it('signs up a waiting production manager with facility fields', function () {
    $this->post(route('auth.signup.store'), authSignupPayload())
        ->assertRedirect(route('auth.login'))
        ->assertSessionHas('success');

    $this->assertGuest();

    $this->assertDatabaseHas('users', [
        'email' => 'sari@roti.test',
        'name' => 'Sari Pabrik',
        'facility_name' => 'Roti Sari',
        'industry_type' => 'roti',
        'role' => UserRole::ProductionManager->value,
        'is_active' => false,
    ]);
});

it('requires the terms acceptance on signup', function () {
    $payload = authSignupPayload();
    unset($payload['tos']);

    $this->post(route('auth.signup.store'), $payload)
        ->assertSessionHasErrors('tos');

    $this->assertDatabaseMissing('users', ['email' => 'sari@roti.test']);
});

it('ignores a smuggled admin role and active flag on signup', function () {
    $this->post(route('auth.signup.store'), authSignupPayload([
        'role' => 'admin',
        'is_active' => true,
    ]))->assertRedirect(route('auth.login'));

    $this->assertDatabaseHas('users', [
        'email' => 'sari@roti.test',
        'role' => UserRole::ProductionManager->value,
        'is_active' => false,
    ]);
    $this->assertDatabaseMissing('users', ['email' => 'sari@roti.test', 'role' => 'admin']);
});

it('redirects guests from the dashboard to login', function () {
    $this->get(route('dashboard'))->assertRedirect(route('auth.login'));
    $this->get('/')->assertRedirect(route('auth.login'));
});

it('forbids a production manager from the admin area', function () {
    $this->actingAs(User::factory()->productionManager()->create())
        ->get(route('admin.dashboard'))->assertForbidden();
});

it('allows an admin into the admin area but not the manager workspace', function () {
    $admin = User::factory()->admin()->create(['is_active' => true]);

    $this->actingAs($admin)
        ->get(route('admin.dashboard'))->assertOk();

    $this->actingAs($admin)
        ->get(route('dashboard'))->assertForbidden();
});

it('forbids an admin from the manager profil area', function () {
    $admin = User::factory()->admin()->create(['is_active' => true]);

    $this->actingAs($admin)
        ->get(route('profil.index'))->assertForbidden();

    $this->actingAs($admin)
        ->put(route('profile.update'), [
            'name' => 'Admin Coba',
            'facility_name' => 'Bajak',
            'industry_type' => 'bajak',
        ])->assertForbidden();

    $this->actingAs($admin)
        ->post(route('profile.password'), [
            'current_password' => 'password',
            'password' => 'baru-rahasia-123',
            'password_confirmation' => 'baru-rahasia-123',
        ])->assertForbidden();
});

it('logs out and becomes a guest again', function () {
    $manager = User::factory()->productionManager()->create(['is_active' => true]);

    $this->actingAs($manager)
        ->post(route('auth.logout'))->assertRedirect(route('auth.login'));

    $this->assertGuest();

    $this->assertDatabaseHas('activity_logs', [
        'user_id' => $manager->id,
        'action' => ActivityAction::Logout->value,
    ]);
    expect(ActivityLog::where('action', ActivityAction::Logout->value)->first()?->metadata['status'])->toBe('success');
});

it('ends live session access when an admin deactivates the account and restores it on reactivation', function () {
    Http::fake(fn () => throw new ConnectionException('Connection refused'));
    config([
        'services.sim.base_url' => 'http://sim.test',
        'services.sim.line_id' => 'butter-bun',
        'services.sim.timeout' => 2,
    ]);

    $manager = User::factory()->productionManager()->create(['is_active' => true]);

    $this->actingAs($manager)->get(route('dashboard'))->assertOk();

    // Direct model toggle stands in for the admin deactivation action.
    $manager->forceFill(['is_active' => false])->save();

    $this->actingAs($manager->fresh())->get(route('dashboard'))->assertForbidden();

    $manager->forceFill(['is_active' => true])->save();

    $this->actingAs($manager->fresh())->get(route('dashboard'))->assertOk();
});
