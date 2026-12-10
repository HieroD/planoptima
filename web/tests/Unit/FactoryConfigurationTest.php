<?php

use App\Enums\ProcessCode;
use App\Models\FactoryConfiguration;
use App\Models\FactoryProcess;
use App\Models\ProductionLine;

it('creates config versioned with 6 processes', function (): void {
    $line = ProductionLine::factory()->create();
    $config = FactoryConfiguration::factory()->create([
        'production_line_id' => $line->id,
        'version' => 1,
        'is_active' => true,
    ]);

    foreach (ProcessCode::cases() as $code) {
        FactoryProcess::factory()->table5($code->value)->create([
            'factory_configuration_id' => $config->id,
            'process_code' => $code->value,
        ]);
    }

    expect($config->processes()->count())->toBe(6);
    expect($config->processes)->toHaveCount(6);
});

it('enforces unique process_code per config', function (): void {
    $config = FactoryConfiguration::factory()->create();

    FactoryProcess::factory()->create([
        'factory_configuration_id' => $config->id,
        'process_code' => 'P1',
    ]);

    expect(fn () => FactoryProcess::factory()->create([
        'factory_configuration_id' => $config->id,
        'process_code' => 'P1',
    ]))->toThrow(Exception::class);
});

it('stores paper Table 5 defaults via table5 factory state', function (): void {
    $config = FactoryConfiguration::factory()->create();

    $p1 = FactoryProcess::factory()->table5('P1')->create([
        'factory_configuration_id' => $config->id,
        'process_code' => 'P1',
    ]);

    expect($p1->XLmin)->toBe(1)
        ->and($p1->XLmax)->toBe(3)
        ->and($p1->process_code)->toBe(ProcessCode::P1);
});
