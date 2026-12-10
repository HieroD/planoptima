<?php

use App\Models\FactoryConfiguration;
use App\Models\ProductionLine;
use App\Models\User;

it('seeds default line and admin/manager with active config and 6 processes', function (): void {
    $this->artisan('migrate:fresh --seed');

    expect(User::where('role', 'admin')->exists())->toBeTrue()
        ->and(User::where('role', 'production_manager')->exists())->toBeTrue()
        ->and(ProductionLine::where('line_id', 'butter-bun')->exists())->toBeTrue()
        ->and(FactoryConfiguration::where('is_active', true)->exists())->toBeTrue();

    $config = FactoryConfiguration::where('is_active', true)->first();
    expect($config->processes()->count())->toBe(6);

    $line = ProductionLine::where('line_id', 'butter-bun')->first();
    expect($line->factoryConfigurations()->count())->toBe(1);
});
