<?php

beforeEach(function () {
    config([
        'planoptima.facility_name' => 'Fasilitas Uji Coba',
        'planoptima.manager_fallback' => 'Manager Uji Coba',
        'services.sim.line_id' => 'uji-coba-line',
        'services.sim.base_url' => 'http://sim-uji.test:9999/path',
        'services.sim.timeout' => 7,
    ]);
});

it('shows facility, manager fallback, role and system params from config', function () {
    $this->get(route('profil.index'))
        ->assertOk()
        ->assertSee('Fasilitas Uji Coba')
        ->assertSee('Manager Uji Coba')
        ->assertSee('Manajer Produksi')
        ->assertSee('uji-coba-line')
        ->assertSee('sim-uji.test:9999')
        ->assertSee('7')
        ->assertSee('Permintaan standar');
});

it('shows the facility, manager fallback and line id from config defaults', function () {
    config([
        'planoptima.facility_name' => 'Roti Makmur',
        'planoptima.manager_fallback' => 'Andi Pratama',
        'services.sim.line_id' => 'butter-bun',
    ]);

    $this->get('/profil')
        ->assertOk()
        ->assertSee('Roti Makmur')
        ->assertSee('Andi Pratama')
        ->assertSee('butter-bun');
});

it('shows the disabled security note', function () {
    $this->get(route('profil.index'))
        ->assertOk()
        ->assertSee('Pengaturan akun &amp; kata sandi tersedia setelah login (#15)', false);
});

it('renders no form with password or editable fields', function () {
    $response = $this->get(route('profil.index'))
        ->assertOk()
        ->assertDontSee('type="password"', false)
        ->assertDontSee('<form', false)
        ->assertDontSee('<input', false)
        ->assertDontSee('<textarea', false)
        ->assertDontSee('<select', false);

    $this->assertStringNotContainsString('type="password"', $response->getContent());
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
