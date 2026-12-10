<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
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

it('returns the chart series json for a valid week window', function () {
    Http::fake([
        'sim.test/lines/butter-bun/demand/series*' => Http::response([
            'line_id' => 'butter-bun',
            'weeks' => 12,
            'dataset_exists' => true,
            'forecast_exists' => true,
            'forecast_horizon' => 7,
            'e_alpha' => 10,
            'dates' => ['2025-01-01', '2025-01-02'],
            'actual' => [100, null],
            'forecast' => [null, 120],
            'lower' => [null, 110],
            'upper' => [null, 130],
        ]),
    ]);

    $this->getJson('/dashboard/trend?weeks=12')
        ->assertOk()
        ->assertJsonPath('weeks', 12)
        ->assertJsonPath('forecast_exists', true)
        ->assertJsonCount(2, 'dates')
        ->assertJsonPath('forecast.1', 120);

    Http::assertNotSent(fn ($request) => str_contains($request->url(), '/forecast/predict'));
});

it('rejects an unsupported week window', function () {
    $this->getJson('/dashboard/trend?weeks=10')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('weeks');
});

it('returns 503 when the chart service is unavailable', function () {
    Http::fake(fn () => throw new ConnectionException('Connection refused'));

    $this->getJson('/dashboard/trend?weeks=12')
        ->assertStatus(503)
        ->assertJsonPath('message', 'Layanan simulasi tidak tersedia.');
});
