<?php

use App\Exceptions\SimulationServiceException;
use App\Services\SimulationServiceClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

function simulationClient(): SimulationServiceClient
{
    return new SimulationServiceClient('http://sim.test', 2);
}

it('returns null when a line does not exist', function () {
    Http::fake(['sim.test/lines/missing' => Http::response(['detail' => 'Line not found'], 404)]);
    Http::preventStrayRequests();

    expect(simulationClient()->line('missing'))->toBeNull();
});

it('returns parsed json for a line', function () {
    Http::fake(['sim.test/lines/butter-bun' => Http::response(['line_id' => 'butter-bun'])]);
    Http::preventStrayRequests();

    expect(simulationClient()->line('butter-bun'))->toMatchArray(['line_id' => 'butter-bun']);
});

it('throws a domain exception when the service is unreachable', function () {
    Http::fake(fn () => throw new ConnectionException('Connection refused'));
    Http::preventStrayRequests();

    simulationClient()->line('butter-bun');
})->throws(SimulationServiceException::class, 'Layanan simulasi tidak tersedia.');

it('throws a domain exception for server errors', function () {
    Http::fake(['sim.test/lines/butter-bun' => Http::response(['detail' => 'boom'], 500)]);
    Http::preventStrayRequests();

    simulationClient()->line('butter-bun');
})->throws(SimulationServiceException::class);

it('returns the latest plan when it exists', function () {
    Http::fake([
        'sim.test/lines/butter-bun/plan/latest' => Http::response([
            'target_yield' => 820,
            'result_yield' => 825,
            'gap' => 5,
            'created_at' => '2025-09-01T09:42:00+00:00',
        ]),
    ]);
    Http::preventStrayRequests();

    expect(simulationClient()->latestPlan('butter-bun'))
        ->toMatchArray(['target_yield' => 820, 'gap' => 5]);
});

it('returns null when no plan exists', function () {
    Http::fake([
        'sim.test/lines/butter-bun/plan/latest' => Http::response(['detail' => 'No plan yet'], 404),
    ]);
    Http::preventStrayRequests();

    expect(simulationClient()->latestPlan('butter-bun'))->toBeNull();
});
