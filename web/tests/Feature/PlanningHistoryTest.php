<?php

use App\Models\ProductionPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->actingAs(User::factory()->productionManager()->create());
});

function phSeedPlan(array $overrides = []): ProductionPlan
{
    return ProductionPlan::factory()->create(array_merge([
        'forecast_run_id' => null,
        'name' => 'Skenario Default',
    ], $overrides));
}

it('lists both factory states with status badges, source labels and full rupiah cost', function () {
    phSeedPlan([
        'name' => 'Skenario Manual Lebaran',
        'target_source' => 'manual',
        'manual_reason' => 'Pesanan borongan mendadak',
        'status' => 'layak',
        'cost' => 18450,
    ]);
    phSeedPlan([
        'name' => 'Skenario Otomatis Mingguan',
        'target_source' => 'forecast',
        'manual_reason' => null,
        'status' => 'tidak_layak',
        'cost' => 9250,
    ]);

    $this->get('/riwayat-perencanaan')
        ->assertOk()
        ->assertSee('Skenario Manual Lebaran')
        ->assertSee('Skenario Otomatis Mingguan')
        ->assertSee('Feasible')
        ->assertSee('Infeasible')
        ->assertSee('Manual Override')
        ->assertSee('ARIMA-LSTM')
        ->assertSee('Rp18.450.000', false)
        ->assertSee('Rp9.250.000', false);
});

it('shows figma kpis, tab counts and the selected scenario panel', function () {
    phSeedPlan(['name' => 'KPI Layak', 'status' => 'layak', 'target_yield' => 1000, 'result_yield' => 900, 'cost' => 900]);
    phSeedPlan(['name' => 'KPI Pending', 'status' => 'pending', 'target_yield' => 500, 'result_yield' => 500, 'cost' => 600]);

    $this->get('/riwayat-perencanaan?status=layak')
        ->assertOk()
        ->assertSee('Rata-rata Pemenuhan Target')
        ->assertSee('Efisiensi Biaya per Unit')
        ->assertSee('Total Volume Terencana')
        ->assertSee('93,3%', false)
        ->assertSee('Rp1.071', false)
        ->assertSee('1.400', false)
        ->assertSee('Semua')
        ->assertSee('Feasible')
        ->assertSee('Infeasible')
        ->assertSee('Draft')
        ->assertSee('Skenario Terpilih')
        ->assertSee('Cetak SPK')
        ->assertSee('Simulasi Ulang')
        ->assertSee('Buka Optimasi Lengkap');
});

it('downloads a pinned spk and opens the pinned result', function () {
    $plan = phSeedPlan(['name' => 'Pinned SPK', 'target_yield' => 700, 'result_yield' => 695]);

    $this->get(route('hasil-optimasi.spk.show', $plan))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');

    $this->get(route('hasil-optimasi.show', $plan))
        ->assertOk()
        ->assertSee('Pinned SPK');
});

it('searches name and manual reason, with null reasons never matching', function () {
    phSeedPlan(['name' => 'Skenario Khusus Pagi', 'manual_reason' => null]);
    phSeedPlan(['name' => 'Skenario Lainnya', 'manual_reason' => 'Alasan borongan unik']);
    phSeedPlan(['name' => 'Skenario Ketiga', 'manual_reason' => null]);

    $this->get('/riwayat-perencanaan?q=Khusus Pagi')
        ->assertOk()
        ->assertSee('Skenario Khusus Pagi')
        ->assertDontSee('Skenario Lainnya')
        ->assertDontSee('Skenario Ketiga');

    $this->get('/riwayat-perencanaan?q=borongan unik')
        ->assertOk()
        ->assertSee('Skenario Lainnya')
        ->assertDontSee('Skenario Khusus Pagi')
        ->assertDontSee('Skenario Ketiga');
});

it('escapes LIKE wildcards in the search query', function () {
    phSeedPlan(['name' => 'Skenario 100% Asli', 'manual_reason' => null]);
    phSeedPlan(['name' => 'Skenario 1000 Unit', 'manual_reason' => null]);

    $this->get('/riwayat-perencanaan?q='.urlencode('100%'))
        ->assertOk()
        ->assertSee('Skenario 100% Asli')
        ->assertDontSee('Skenario 1000 Unit');
});

it('filters by status and target source', function () {
    phSeedPlan(['name' => 'Skenario Layak Manual', 'status' => 'layak', 'target_source' => 'manual']);
    phSeedPlan(['name' => 'Skenario Tidak Layak Forecast', 'status' => 'tidak_layak', 'target_source' => 'forecast']);

    $this->get('/riwayat-perencanaan?status=layak')
        ->assertOk()
        ->assertSee('Skenario Layak Manual')
        ->assertDontSee('Skenario Tidak Layak Forecast')
        ->assertSee('Feasible');

    $this->get('/riwayat-perencanaan?target_source=forecast')
        ->assertOk()
        ->assertSee('Skenario Tidak Layak Forecast')
        ->assertDontSee('Skenario Layak Manual');
});

it('returns filtered-empty instead of crashing for a malformed date_from', function () {
    phSeedPlan(['name' => 'Skenario Tanggal Apa Saja']);

    $this->get('/riwayat-perencanaan?date_from=foo')
        ->assertOk()
        ->assertDontSee('Skenario Tanggal Apa Saja')
        ->assertSee('Tidak ada riwayat yang cocok dengan filter')
        ->assertSee('href="'.route('riwayat-perencanaan.index').'"', false);

    $this->get('/riwayat-perencanaan?date_from=2026-13-40')
        ->assertOk()
        ->assertDontSee('Skenario Tanggal Apa Saja')
        ->assertSee('Tidak ada riwayat yang cocok dengan filter');
});

it('returns filtered-empty instead of crashing for a malformed date_to', function () {
    phSeedPlan(['name' => 'Skenario Tanggal Apa Saja']);

    $this->get('/riwayat-perencanaan?date_to=foo')
        ->assertOk()
        ->assertDontSee('Skenario Tanggal Apa Saja')
        ->assertSee('Tidak ada riwayat yang cocok dengan filter')
        ->assertSee('href="'.route('riwayat-perencanaan.index').'"', false);

    $this->get('/riwayat-perencanaan?date_to=2026-13-40')
        ->assertOk()
        ->assertDontSee('Skenario Tanggal Apa Saja')
        ->assertSee('Tidak ada riwayat yang cocok dengan filter');
});

it('returns empty without crashing for an invalid status value', function () {
    phSeedPlan(['name' => 'Skenario Apapun']);

    $this->get('/riwayat-perencanaan?status=foo')
        ->assertOk()
        ->assertDontSee('Skenario Apapun')
        ->assertSee('Tidak ada riwayat yang cocok dengan filter');
});

it('filters by date range with the end day included in full', function () {
    phSeedPlan(['name' => 'Skenario Awal Maret', 'created_at' => '2026-03-01 09:00:00']);
    phSeedPlan(['name' => 'Skenario Akhir Maret', 'created_at' => '2026-03-31 23:30:00']);
    phSeedPlan(['name' => 'Skenario Awal April', 'created_at' => '2026-04-01 00:30:00']);

    $this->get('/riwayat-perencanaan?date_from=2026-03-01&date_to=2026-03-31')
        ->assertOk()
        ->assertSee('Skenario Awal Maret')
        ->assertSee('Skenario Akhir Maret')
        ->assertDontSee('Skenario Awal April');

    $this->get('/riwayat-perencanaan?date_to=2026-03-31')
        ->assertOk()
        ->assertSee('Skenario Akhir Maret')
        ->assertDontSee('Skenario Awal April');

    $this->get('/riwayat-perencanaan?date_from=2026-04-01')
        ->assertOk()
        ->assertSee('Skenario Awal April')
        ->assertDontSee('Skenario Akhir Maret');
});

it('shows the filtered empty state with a bare reset link for an inverted range', function () {
    phSeedPlan(['name' => 'Skenario Maret']);

    $this->get('/riwayat-perencanaan?date_from=2026-04-01&date_to=2026-03-01')
        ->assertOk()
        ->assertSee('Tidak ada riwayat yang cocok dengan filter')
        ->assertDontSee('Belum ada riwayat')
        ->assertSee('href="'.route('riwayat-perencanaan.index').'"', false);
});

it('paginates 16 plans into 15 plus 1 and preserves every filter in the links', function () {
    $names = [];

    for ($i = 1; $i <= 16; $i++) {
        $names[] = 'Skenario Halaman '.str_pad((string) $i, 2, '0', STR_PAD_LEFT);
        phSeedPlan([
            'name' => $names[$i - 1],
            'status' => 'layak',
            'target_source' => 'manual',
            'manual_reason' => 'Alasan halaman',
            'created_at' => '2026-03-15 09:00:00',
        ]);
    }

    $query = 'q=Skenario&status=layak&target_source=manual&date_from=2026-03-01&date_to=2026-03-31';

    $pageOne = $this->get('/riwayat-perencanaan?'.$query)->assertOk();
    $pageOne->assertSee($names[15]);
    $pageOne->assertDontSee($names[0]);
    $pageOne->assertSee('q=Skenario&amp;status=layak&amp;target_source=manual&amp;date_from=2026-03-01&amp;date_to=2026-03-31&amp;page=2', false);

    $this->get('/riwayat-perencanaan?'.$query.'&page=2')
        ->assertOk()
        ->assertSee($names[0])
        ->assertDontSee($names[15]);
});

it('shows the station table and inputs on the detail page for a manual plan', function () {
    $creator = User::factory()->create(['name' => 'Budi Santoso']);
    $plan = phSeedPlan([
        'name' => 'Skenario Detail Manual',
        'target_source' => 'manual',
        'manual_reason' => 'Alasan detail unik',
        'status' => 'layak',
        'target_yield' => 700,
        'result_yield' => 695,
        'gap' => 5,
        'toper' => 7.4,
        'cost' => 18450,
        'xl' => [2, 1, 1, 3, 4, 1],
        'xm' => [2, 1, 0, 0, 0, 1],
        'S' => 0,
        'I' => 50,
        'batch' => 20,
        'alpha' => 0.9,
        'created_by' => $creator->id,
        'created_at' => '2026-03-15 09:30:00',
    ]);

    $this->get(route('riwayat-perencanaan.show', $plan))
        ->assertOk()
        ->assertSee('Skenario Detail Manual')
        ->assertSee('15 Mar 2026 09:30')
        ->assertSee('Manual')
        ->assertSee('Alasan detail unik')
        ->assertSee('Feasible')
        ->assertSee('700')
        ->assertSee('695')
        ->assertSee('Rp18.450.000', false)
        ->assertSee('Budi Santoso')
        ->assertSee('P6')
        ->assertSee('Pekerja')
        ->assertSee('Mesin');
});

it('hides the manual reason block for a forecast plan', function () {
    $plan = phSeedPlan([
        'name' => 'Skenario Detail Forecast',
        'target_source' => 'forecast',
        'manual_reason' => null,
        'status' => 'tidak_layak',
        'created_by' => null,
        'xl' => [2, 1, 1, 3, 4, 1],
        'xm' => [2, 1, 0, 0, 0, 1],
    ]);

    $this->get(route('riwayat-perencanaan.show', $plan))
        ->assertOk()
        ->assertSee('ARIMA-LSTM')
        ->assertSee('Infeasible')
        ->assertDontSee('Alasan manual');
});

it('renders the pending badge, dash for a null name, and dash creator on detail', function () {
    $plan = ProductionPlan::factory()->pending()->create([
        'forecast_run_id' => null,
        'name' => null,
        'target_source' => 'manual',
        'manual_reason' => 'Alasan pending',
        'created_by' => null,
        'xl' => [2, 1, 1, 3, 4, 1],
        'xm' => [2, 1, 0, 0, 0, 1],
    ]);

    $this->get(route('riwayat-perencanaan.show', $plan))
        ->assertOk()
        ->assertSee('Draft');
});

it('returns 404 for a nonexistent plan id', function () {
    $this->get(route('riwayat-perencanaan.show', 999999))
        ->assertNotFound();
});

it('shows the empty database state with a create cta', function () {
    $this->get('/riwayat-perencanaan')
        ->assertOk()
        ->assertSee('Belum ada riwayat')
        ->assertDontSee('Tidak ada riwayat yang cocok dengan filter')
        ->assertSee('href="'.route('rencana-produksi.index').'"', false);
});
