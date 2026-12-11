<?php

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->actingAs(User::factory()->productionManager()->create([
        'name' => 'Manajer Profil',
        'facility_name' => 'Fasilitas Profil',
        'industry_type' => 'roti profil',
        'email' => 'profil@planoptima.test',
        'password' => 'password-rahasia',
    ]));
    config([
        'planoptima.facility_name' => 'Fasilitas Uji Coba',
        'planoptima.manager_fallback' => 'Manager Uji Coba',
        'services.sim.line_id' => 'uji-coba-line',
        'services.sim.base_url' => 'http://sim-uji.test:9999/path',
        'services.sim.timeout' => 7,
    ]);
});

it('shows facility, manager, role and system params from the acting user', function () {
    $this->get(route('profil.index'))
        ->assertOk()
        ->assertSee('Fasilitas Profil')
        ->assertSee('Manajer Profil')
        ->assertSee('Manajer Produksi')
        ->assertSee('roti profil')
        ->assertDontSee('Manager Uji Coba');
});

it('shows the new figma sections, tab labels and disabled placeholder fields', function () {
    $this->get(route('profil.index'))
        ->assertOk()
        ->assertSee('Profil &amp; Pengaturan', false)
        ->assertSee('Kelola akun, profil UMKM, keamanan, dan preferensi sistem.')
        ->assertSee('Profil Pengguna &amp; UMKM', false)
        ->assertSee('Keamanan &amp; Kata Sandi', false)
        ->assertSee('Preferensi Sistem')
        ->assertSee('Notifikasi')
        ->assertSee('Akun Aktif')
        ->assertSee('Ubah Foto')
        ->assertSee('Terdaftar sejak')
        ->assertSee('Informasi Pribadi')
        ->assertSee('Profil UMKM &amp; Fasilitas', false)
        ->assertSee('Nomor Telepon')
        ->assertSee('Nomor telepon belum tersedia')
        ->assertSee('Lokasi Fasilitas')
        ->assertSee('Ubah Kata Sandi')
        ->assertSee('Kekuatan kata sandi')
        ->assertSee('Parameter DSS Default')
        ->assertSee('Horizon Forecasting')
        ->assertSee('Preferensi Notifikasi')
        ->assertDontSee('Layanan simulasi')
        ->assertDontSee('Timeout permintaan standar')
        ->assertSee('Forecasting selesai diproses');
});

it('shows the acting manager and facility instead of config defaults', function () {
    $this->actingAs(User::factory()->productionManager()->create([
        'name' => 'Andi Profil',
        'facility_name' => 'Roti Profil',
        'industry_type' => 'kue profil',
    ]));
    config([
        'services.sim.line_id' => 'butter-bun',
    ]);

    $this->get('/profil')
        ->assertOk()
        ->assertSee('Roti Profil')
        ->assertSee('Andi Profil')
        ->assertDontSee('butter-bun');
});

it('shows editable profile and password forms bound to the current user', function () {
    $this->get(route('profil.index'))
        ->assertOk()
        ->assertSee('action="'.route('profile.update').'"', false)
        ->assertSee('action="'.route('profile.password').'"', false)
        ->assertSee('name="name"', false)
        ->assertSee('name="facility_name"', false)
        ->assertSee('name="industry_type"', false)
        ->assertSee('name="current_password"', false)
        ->assertSee('name="password"', false)
        ->assertSee('name="password_confirmation"', false)
        ->assertSee('value="Manajer Profil"', false)
        ->assertSee('value="Fasilitas Profil"', false)
        ->assertDontSee('Pengaturan akun & kata sandi tersedia setelah login (#15)', false);
});

it('renders password fields in the security form', function () {
    $this->get(route('profil.index'))
        ->assertOk()
        ->assertSee('type="password"', false);
});

it('updates the current user facility fields and ignores smuggled account fields', function () {
    $user = auth()->user();

    $this->put(route('profile.update'), [
        'name' => 'Nama Baru',
        'facility_name' => 'Fasilitas Baru',
        'industry_type' => 'kue baru',
        'email' => 'bajak@evil.test',
        'role' => 'admin',
        'is_active' => false,
        'id' => 999,
    ])->assertRedirect(route('profil.index'))
        ->assertSessionHas('success');

    $this->assertDatabaseHas('users', [
        'id' => $user->id,
        'name' => 'Nama Baru',
        'facility_name' => 'Fasilitas Baru',
        'industry_type' => 'kue baru',
        'email' => 'profil@planoptima.test',
        'role' => UserRole::ProductionManager->value,
        'is_active' => true,
    ]);

    expect($user->fresh()->name)->toBe('Nama Baru');
});

it('requires name, facility and industry on profile update', function () {
    $user = auth()->user();

    $this->put(route('profile.update'), [
        'name' => '',
        'facility_name' => '',
        'industry_type' => '',
    ])->assertSessionHasErrors(['name', 'facility_name', 'industry_type']);

    expect($user->fresh()->name)->toBe('Manajer Profil');
});

it('rejects a password change with the wrong current password', function () {
    $user = auth()->user();

    $this->from(route('profil.index'))->post(route('profile.password'), [
        'current_password' => 'bukan-password',
        'password' => 'baru-rahasia-123',
        'password_confirmation' => 'baru-rahasia-123',
    ])->assertRedirect(route('profil.index'))
        ->assertSessionHasErrors('current_password');

    expect(Hash::check('password-rahasia', $user->fresh()->password))->toBeTrue();
});

it('changes the password with the correct current password and can login with it', function () {
    $user = auth()->user();

    $this->post(route('profile.password'), [
        'current_password' => 'password-rahasia',
        'password' => 'baru-rahasia-123',
        'password_confirmation' => 'baru-rahasia-123',
    ])->assertRedirect(route('profil.index'))
        ->assertSessionHas('success');

    $this->assertAuthenticatedAs($user);

    expect(Hash::check('baru-rahasia-123', $user->fresh()->password))->toBeTrue()
        ->and(Hash::check('password-rahasia', $user->fresh()->password))->toBeFalse();

    $this->post(route('auth.logout'));
    $this->assertGuest();

    $this->post(route('auth.login.store'), [
        'email' => 'profil@planoptima.test',
        'password' => 'baru-rahasia-123',
    ])->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($user);
});

it('rejects short or unconfirmed new passwords', function () {
    $user = auth()->user();

    $this->post(route('profile.password'), [
        'current_password' => 'password-rahasia',
        'password' => 'pendek',
        'password_confirmation' => 'pendek',
    ])->assertSessionHasErrors('password');

    $this->post(route('profile.password'), [
        'current_password' => 'password-rahasia',
        'password' => 'baru-rahasia-123',
        'password_confirmation' => 'beda-rahasia-123',
    ])->assertSessionHasErrors('password');

    expect(Hash::check('password-rahasia', $user->fresh()->password))->toBeTrue();
});

it('links the header avatar to profil instead of the removed features placeholder', function () {
    $response = $this->get(route('profil.index'))
        ->assertOk()
        ->assertSee('href="'.route('profil.index').'"', false)
        ->assertDontSee('href="'.route('features.show', 'profil').'"', false)
        ->assertDontSee('/features/profil', false);

    // nav switch: profil placeholder entry dropped from the features map
    $this->assertNull(config('planoptima.features.profil'));
});

it('keeps profil navigation after riwayat perencanaan with the user icon', function () {
    $navigation = config('planoptima.navigation', []);

    $labels = array_column($navigation, 'label');
    $riwayatIndex = array_search('Riwayat Perencanaan', $labels, true);
    $profilIndex = array_search('Profil', $labels, true);

    expect($profilIndex)->toBe($riwayatIndex + 1);

    expect($navigation[$profilIndex]['icon'])->toBe('fas-user')
        ->and($navigation[$profilIndex]['route'])->toBe('profil.index');
});

it('returns 404 for the dropped features placeholder', function () {
    $this->get('/features/profil')
        ->assertNotFound();

    $this->get(route('features.show', 'profil'))
        ->assertNotFound();
});
