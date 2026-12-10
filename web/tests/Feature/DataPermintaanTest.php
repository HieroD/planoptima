<?php

use App\Models\DemandDataset;
use App\Models\ProductionLine;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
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

function dpReportPayload(array $overrides = []): array
{
    return array_merge([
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
    ], $overrides);
}

function dpDatasetPayload(array $overrides = []): array
{
    return array_merge([
        'line_id' => 'butter-bun',
        'weeks' => 12,
        'dataset_exists' => true,
        'forecast_exists' => false,
        'forecast_horizon' => 0,
        'e_alpha' => 0,
        'dates' => [],
        'actual' => [],
        'forecast' => [],
        'lower' => [],
        'upper' => [],
    ], $overrides);
}

function dpMultiDaySeries(int $days = 84): array
{
    $start = Carbon::parse('2025-01-01');
    $dates = [];
    $actual = [];

    for ($i = 0; $i < $days; $i++) {
        $dates[] = $start->copy()->addDays($i)->format('Y-m-d');
        $actual[] = 100.0 + $i;
    }

    return [
        'line_id' => 'butter-bun',
        'weeks' => 12,
        'dataset_exists' => true,
        'forecast_exists' => false,
        'forecast_horizon' => 0,
        'e_alpha' => 0,
        'dates' => $dates,
        'actual' => $actual,
        'forecast' => array_fill(0, $days, null),
        'lower' => array_fill(0, $days, null),
        'upper' => array_fill(0, $days, null),
    ];
}

function dpSeriesWithZero(): array
{
    $payload = dpMultiDaySeries(84);
    $payload['actual'][2] = 0.0;

    return $payload;
}

function dpSeedDataset(array $attributes = []): DemandDataset
{
    $line = ProductionLine::factory()->create(['line_id' => 'butter-bun']);

    return DemandDataset::factory()->create(array_merge([
        'production_line_id' => $line->id,
    ], $attributes));
}

it('shows the empty state with upload form when no dataset exists', function () {
    Http::fake([
        'sim.test/lines/butter-bun/demand/series*' => Http::response(dpDatasetPayload(['dataset_exists' => false])),
    ]);

    $this->get('/data-permintaan')
        ->assertOk()
        ->assertSee('Belum ada data permintaan')
        ->assertSee('Unggah data permintaan')
        ->assertSee('Latih forecasting')
        ->assertSee('Buat rencana produksi')
        ->assertSee('Tarik file CSV ke sini atau klik untuk memilih')
        ->assertSee('Pilih File CSV')
        ->assertSee('name="file"', false);
});

it('shows the unavailable state but still renders the upload form when the service is down', function () {
    Http::fake(fn () => throw new ConnectionException('Connection refused'));

    $this->get('/data-permintaan')
        ->assertOk()
        ->assertSee('Layanan simulasi tidak tersedia')
        ->assertSee('name="file"', false);
});

it('shows the cleaned dataset table with the 12-week caption', function () {
    Http::fake([
        'sim.test/lines/butter-bun/demand/series*' => Http::response(dpMultiDaySeries(84)),
    ]);

    $this->get('/data-permintaan')
        ->assertOk()
        ->assertSee('Pratinjau Data Permintaan')
        ->assertSee('25 Mar 2025')
        ->assertSee('20 Mar 2025');
});

it('filters rows by search query', function () {
    Http::fake([
        'sim.test/lines/butter-bun/demand/series*' => Http::response(dpMultiDaySeries(84)),
    ]);

    $this->get('/data-permintaan?q=2025-01-05')
        ->assertOk()
        ->assertSee('05 Jan 2025')
        ->assertDontSee('02 Jan 2025');
});

it('paginates rows 6 per page server-side newest first', function () {
    Http::fake([
        'sim.test/lines/butter-bun/demand/series*' => Http::response(dpMultiDaySeries(84)),
    ]);

    $pageOne = $this->get('/data-permintaan')->assertOk();
    $pageOne->assertSee('25 Mar 2025');
    $pageOne->assertDontSee('19 Mar 2025');

    $pageTwo = $this->get('/data-permintaan?page=2')->assertOk();
    $pageTwo->assertSee('19 Mar 2025');
    $pageTwo->assertDontSee('20 Mar 2025');
});

it('renders dataset aktif, KPI strip and forecasting CTA from the latest dataset', function () {
    dpSeedDataset([
        'original_filename' => 'Permintaan_Roti_2022-2025.csv',
        'row_count' => 168,
        'date_start' => '2022-06-06',
        'date_end' => '2025-08-25',
        'n_missing' => 4,
        'n_zero' => 1,
        'metadata' => ['warnings' => [], 'min_n_ok' => true],
    ]);
    Http::fake([
        'sim.test/lines/butter-bun/demand/series*' => Http::response(dpDatasetPayload()),
    ]);

    $this->get('/data-permintaan')
        ->assertOk()
        ->assertSee('Dataset Aktif')
        ->assertSee('Informasi data permintaan yang digunakan.')
        ->assertSee('Permintaan_Roti_2022-2025.csv')
        ->assertSee('168 record')
        ->assertSee('06 Jun 2022 - 25 Agu 2025')
        ->assertSee('Total Data')
        ->assertSee('Data Valid')
        ->assertSee('Tidak Valid')
        ->assertSee('Nilai Hilang')
        ->assertSee('Duplikasi')
        ->assertSee('Gunakan untuk Forecasting')
        ->assertSee(route('demand-forecasting.index'), false)
        ->assertSee('Hapus Dataset')
        ->assertSee('Validasi Data Ulang')
        ->assertSee('disabled', false);
});

it('renders null demand as an invalid row with unit placeholder', function () {
    $payload = dpMultiDaySeries(84);
    $payload['actual'][83] = null;
    Http::fake([
        'sim.test/lines/butter-bun/demand/series*' => Http::response($payload),
    ]);

    $this->get('/data-permintaan')
        ->assertOk()
        ->assertSee('Tidak Valid')
        ->assertSee('- unit')
        ->assertSee('Nilai permintaan kosong');
});

it('stores the upload and redirects with the report flash', function () {
    Http::fake([
        '*/demand/upload' => Http::response(dpReportPayload(['warnings' => ['Satu tanggal kosong diisi (imputasi).']]), 200),
    ]);

    $file = UploadedFile::fake()->createWithContent('demand.csv', "date,demand\n2025-01-01,100\n");

    $response = $this->post('/data-permintaan/upload', ['file' => $file]);

    $response->assertRedirect(route('data-permintaan.index'))
        ->assertSessionHas('report', fn (array $report): bool => $report['train_split']['train'] === 36
            && $report['n_after_calendar'] === 62);

    $line = ProductionLine::where('line_id', 'butter-bun')->first();
    expect($line)->not->toBeNull();

    $dataset = DemandDataset::first();
    expect($dataset)->not->toBeNull()
        ->and($dataset->production_line_id)->toBe($line->id)
        ->and($dataset->original_filename)->toBe('demand.csv')
        ->and($dataset->row_count)->toBe(62)
        ->and($dataset->date_start->format('Y-m-d'))->toBe('2025-01-01')
        ->and($dataset->date_end->format('Y-m-d'))->toBe('2025-03-02')
        ->and($dataset->n_missing)->toBe(2)
        ->and($dataset->n_zero)->toBe(1)
        ->and($dataset->pi_day)->toBe(['0' => 0.14, '1' => 0.15, '2' => 0.14, '3' => 0.15, '4' => 0.16, '5' => 0.12, '6' => 0.14])
        ->and(abs(array_sum($dataset->pi_day) - 1.0))->toBeLessThan(0.001)
        ->and($dataset->uploaded_by)->toBeNull()
        ->and($dataset->metadata['n_original'])->toBe(60)
        ->and($dataset->metadata['n_imputed'])->toBe(2)
        ->and($dataset->metadata['min_n_ok'])->toBeTrue()
        ->and($dataset->metadata['warnings'])->toBe(['Satu tanggal kosong diisi (imputasi).'])
        ->and($dataset->metadata['train_split'])->toBe(['train' => 36, 'val' => 12, 'test' => 12]);

    Http::assertSent(fn ($r) => str_contains($r->url(), '/lines/butter-bun/demand/upload') && $r->hasFile('file'));
});

it('renders the report flash with counts, splits, pi_day and warnings', function () {
    Http::fake([
        '*/demand/upload' => Http::response(dpReportPayload(['warnings' => ['Satu tanggal kosong diisi (imputasi).']]), 200),
        'sim.test/lines/butter-bun/demand/series*' => Http::response(dpDatasetPayload(['dataset_exists' => false])),
    ]);

    $file = UploadedFile::fake()->createWithContent('demand.csv', "date,demand\n2025-01-01,100\n");

    $this->post('/data-permintaan/upload', ['file' => $file])
        ->assertRedirect(route('data-permintaan.index'));

    $this->get('/data-permintaan')
        ->assertOk()
        ->assertSee('2025-01-01')
        ->assertSee('2025-03-02')
        ->assertSee('Senin')
        ->assertSee('Minggu')
        ->assertSee('Satu tanggal kosong diisi (imputasi).');
});

it('requires a file and sends nothing without one', function () {
    Http::fake();

    $this->from('/data-permintaan')
        ->post('/data-permintaan/upload', [])
        ->assertRedirect('/data-permintaan')
        ->assertSessionHasErrors('file');

    Http::assertNothingSent();

    expect(DemandDataset::count())->toBe(0);
});

it('shows the FastAPI detail verbatim on a bad upload and persists nothing', function () {
    Http::fake([
        '*/demand/upload' => Http::response(['detail' => 'Need at least 5 rows, got 3'], 400),
    ]);

    $file = UploadedFile::fake()->createWithContent('demand.csv', "date,demand\n2025-01-01,100\n");

    $this->from('/data-permintaan')
        ->post('/data-permintaan/upload', ['file' => $file])
        ->assertRedirect('/data-permintaan')
        ->assertSessionHasErrors('file', fn (string $message): bool => str_contains($message, 'Need at least 5 rows, got 3'));

    expect(DemandDataset::count())->toBe(0);
});

it('shows a yellow warning for a short series from the latest dataset metadata', function () {
    dpSeedDataset([
        'row_count' => 42,
        'metadata' => ['warnings' => ['Short series N=42 <50, LSTM may overfit, use simple ARIMA'], 'min_n_ok' => false],
    ]);
    Http::fake([
        'sim.test/lines/butter-bun/demand/series*' => Http::response(dpDatasetPayload()),
    ]);

    $this->get('/data-permintaan')
        ->assertOk()
        ->assertSee('N=42')
        ->assertSee('risiko overfit', false);
});

it('shows a yellow warning when more than 20 percent of rows were missing', function () {
    dpSeedDataset([
        'row_count' => 100,
        'n_missing' => 21,
        'metadata' => ['warnings' => ['High missing rate 21/100'], 'min_n_ok' => true],
    ]);
    Http::fake([
        'sim.test/lines/butter-bun/demand/series*' => Http::response(dpDatasetPayload()),
    ]);

    $this->get('/data-permintaan')
        ->assertOk()
        ->assertSee('21/100');
});

it('shows no high-missing warning when exactly 20 percent of rows were missing', function () {
    dpSeedDataset([
        'row_count' => 100,
        'n_missing' => 20,
        'metadata' => ['warnings' => [], 'min_n_ok' => true],
    ]);
    Http::fake([
        'sim.test/lines/butter-bun/demand/series*' => Http::response(dpDatasetPayload()),
    ]);

    $this->get('/data-permintaan')
        ->assertOk()
        ->assertDontSee('Peringatan data bermasalah')
        ->assertDontSee('21/100');
});

it('shows only the valid-zero info note when the series has zeros but no warnings', function () {
    dpSeedDataset([
        'row_count' => 62,
        'n_zero' => 1,
        'metadata' => ['warnings' => [], 'min_n_ok' => true],
    ]);
    Http::fake([
        'sim.test/lines/butter-bun/demand/series*' => Http::response(dpSeriesWithZero()),
    ]);

    $this->get('/data-permintaan?q=2025-01-03')
        ->assertOk()
        ->assertSee('0 valid')
        ->assertSee('0 unit')
        ->assertSee('demand valid 0 (bukan data hilang)')
        ->assertDontSee('Peringatan data bermasalah')
        ->assertDontSee('stockout');
});

it('does not render stale warnings when the service is unavailable', function () {
    dpSeedDataset([
        'row_count' => 100,
        'n_missing' => 21,
        'metadata' => ['warnings' => ['High missing rate 21/100'], 'min_n_ok' => true],
    ]);
    Http::fake(fn () => throw new ConnectionException('Connection refused'));

    $this->get('/data-permintaan')
        ->assertOk()
        ->assertSee('Layanan simulasi tidak tersedia')
        ->assertDontSee('Peringatan data bermasalah')
        ->assertDontSee('21/100');
});

it('links Data Permintaan navigation to the real route', function () {
    Http::fake([
        'sim.test/lines/butter-bun/demand/series*' => Http::response(dpDatasetPayload(['dataset_exists' => false])),
    ]);

    $this->get('/data-permintaan')
        ->assertOk()
        ->assertSee(route('data-permintaan.index'), false);
});
