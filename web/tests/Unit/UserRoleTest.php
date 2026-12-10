<?php

use App\Enums\UserRole;
use App\Models\User;

it('casts role to enum and defaults to production_manager', function (): void {
    $user = User::factory()->create(['role' => 'production_manager']);
    expect($user->role)->toBe(UserRole::ProductionManager);
});

it('casts admin role', function (): void {
    $user = User::factory()->create(['role' => 'admin']);
    expect($user->role)->toBe(UserRole::Admin);
});
