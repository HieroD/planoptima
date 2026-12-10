<?php

use App\Enums\ForecastStatus;
use App\Models\ForecastRun;

it('stores ensemble weights and metrics', function (): void {
    $fr = ForecastRun::factory()->create([
        'ensemble_weights' => ['wA' => 0.6, 'wL' => 0.4, 'method' => 'inverse_error'],
        'metrics' => ['arima' => ['mae' => 8]],
    ]);

    expect($fr->ensemble_weights['wA'])->toBe(0.6)
        ->and($fr->status)->toBe(ForecastStatus::Completed);
});

it('can be marked as failed with error message', function (): void {
    $fr = ForecastRun::factory()->failed()->create();

    expect($fr->status)->toBe(ForecastStatus::Failed)
        ->and($fr->error_message)->toBeString();
});
