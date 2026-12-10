<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->actingAs(User::factory()->productionManager()->create());
});

test('the application redirects the root to the dashboard', function () {
    $this->get('/')->assertRedirect('/dashboard');
});
