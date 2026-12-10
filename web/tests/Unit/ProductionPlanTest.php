<?php

use App\Enums\PlanStatus;
use App\Enums\TargetSource;
use App\Models\ProductionLine;
use App\Models\ProductionPlan;

it('stores plan with scenario_name and staffing snapshot', function (): void {
    $plan = ProductionPlan::factory()->create([
        'name' => 'Skenario Lebaran',
        'xl' => [1, 1, 1, 3, 4, 1],
        'xm' => [1, 1, 0, 0, 0, 1],
    ]);

    expect($plan->xl)->toHaveCount(6)
        ->and($plan->xm)->toHaveCount(6)
        ->and($plan->name)->toBe('Skenario Lebaran');
});

it('allows manual source without forecast_run', function (): void {
    $plan = ProductionPlan::factory()->manual()->create();

    expect($plan->forecast_run_id)->toBeNull()
        ->and($plan->target_source)->toBe(TargetSource::Manual);
});

it('stores status as layak enum', function (): void {
    $plan = ProductionPlan::factory()->layak()->create();

    expect($plan->status)->toBe(PlanStatus::Layak);
});

it('can query riwayat by line', function (): void {
    $line = ProductionLine::factory()->create();
    ProductionPlan::factory()->count(3)->create(['production_line_id' => $line->id]);

    expect($line->productionPlans()->count())->toBeGreaterThanOrEqual(3);
});
