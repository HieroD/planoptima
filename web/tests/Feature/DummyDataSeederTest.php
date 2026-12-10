<?php

use App\Enums\TargetSource;
use App\Models\ActivityLog;
use App\Models\DemandDataset;
use App\Models\ForecastRun;
use App\Models\ProductionPlan;

it('seeds dummy demand datasets, forecast runs, plans and activity logs', function (): void {
    $this->artisan('migrate:fresh');
    $this->artisan('db:seed');
    $this->artisan('db:seed --class=DummyDataSeeder');

    expect(DemandDataset::count())->toBeGreaterThan(0)
        ->and(ForecastRun::count())->toBeGreaterThan(0)
        ->and(ProductionPlan::count())->toBeGreaterThan(0)
        ->and(ActivityLog::count())->toBeGreaterThan(0);
});

it('has riwayat with scenario names and mixed sources', function (): void {
    $this->artisan('migrate:fresh');
    $this->artisan('db:seed');
    $this->artisan('db:seed --class=DummyDataSeeder');

    $plans = ProductionPlan::all();

    expect($plans->where('target_source', TargetSource::Forecast)->count())->toBeGreaterThan(0)
        ->and($plans->where('target_source', TargetSource::Manual)->count())->toBeGreaterThan(0)
        ->and($plans->pluck('name')->filter()->count())->toBeGreaterThan(5);
});

it('has activity logs covering upload, train, plan actions', function (): void {
    $this->artisan('migrate:fresh --no-interaction');
    $this->artisan('db:seed --no-interaction');
    $this->artisan('db:seed --class=DummyDataSeeder --no-interaction');

    $actions = ActivityLog::pluck('action')->map(fn ($a) => $a->value)->unique();

    expect($actions->contains('upload_dataset'))->toBeTrue()
        ->and($actions->contains('train_forecast'))->toBeTrue()
        ->and($actions->contains('create_plan'))->toBeTrue();
});
