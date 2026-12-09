<?php

use App\Support\Dashboard\DashboardSnapshot;
use App\Support\Dashboard\DashboardState;

it('formats dashboard values with Indonesian conventions', function () {
    $snapshot = new DashboardSnapshot(
        state: DashboardState::Ready,
        lineId: 'butter-bun',
        periodLabel: '01-21 Jan 2025',
        trend: null,
        forecastTotal: 861.0,
        forecastDelta: 23.0,
        targetBatch: 820,
        targetFeasible: null,
        maxHours: 8.0,
        plan: null,
    );

    expect($snapshot->forecastValue())->toBe('861')
        ->and($snapshot->forecastHint())->toBe('+23,0% dari periode sebelumnya · unit')
        ->and($snapshot->targetValue())->toBe('820')
        ->and($snapshot->targetBadge())->toBe(['label' => 'Menunggu rencana', 'tone' => 'neutral'])
        ->and($snapshot->costValue())->toBe('—')
        ->and($snapshot->toperValue())->toBe('—')
        ->and($snapshot->toperHint())->toBe('Belum ada rencana');
});

it('formats plan values and feasibility badges', function () {
    $snapshot = new DashboardSnapshot(
        state: DashboardState::Ready,
        lineId: 'butter-bun',
        periodLabel: '01-21 Jan 2025',
        trend: null,
        forecastTotal: 861.0,
        forecastDelta: null,
        targetBatch: 820,
        targetFeasible: true,
        cost: 18450.0,
        toper: 7.4,
        maxHours: 8.0,
        plan: [
            'target_yield' => 820,
            'result_yield' => 825,
            'gap' => 5,
            'toper' => 7.4,
            'cost' => 18450,
            'Lact' => 18,
            'Mact' => 11,
            'created_at' => '2025-09-01 09:42:00',
        ],
    );

    expect($snapshot->costValue())->toBe('Rp 18,45jt')
        ->and($snapshot->toperValue())->toBe('7,4 jam')
        ->and($snapshot->targetBadge())->toBe(['label' => 'LAYAK', 'tone' => 'success'])
        ->and($snapshot->planDate())->toBe('01 Sep 2025, 09:42')
        ->and($snapshot->planFeasible())->toBeTrue();
});

it('renders an unfeasible plan badge when the gap exceeds tolerance', function () {
    $snapshot = new DashboardSnapshot(
        state: DashboardState::Ready,
        lineId: 'butter-bun',
        targetFeasible: false,
        plan: ['gap' => 120, 'created_at' => null],
    );

    expect($snapshot->targetBadge())->toBe(['label' => 'TIDAK LAYAK', 'tone' => 'danger'])
        ->and($snapshot->planFeasible())->toBeFalse();
});
