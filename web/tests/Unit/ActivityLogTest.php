<?php

use App\Models\ActivityLog;
use App\Models\ProductionPlan;

it('logs activity with polymorphic subject', function (): void {
    $plan = ProductionPlan::factory()->create();

    $log = ActivityLog::factory()->create([
        'action' => 'create_plan',
        'subject_type' => ProductionPlan::class,
        'subject_id' => $plan->id,
    ]);

    expect($log->subject_type)->toBe(ProductionPlan::class)
        ->and($log->subject_id)->toBe($plan->id);
});

it('allows null subject for generic actions', function (): void {
    $log = ActivityLog::factory()->create([
        'action' => 'login',
        'subject_type' => null,
        'subject_id' => null,
    ]);

    expect($log->subject_type)->toBeNull()
        ->and($log->action->value)->toBe('login');
});
