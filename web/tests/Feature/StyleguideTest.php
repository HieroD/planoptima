<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->actingAs(User::factory()->productionManager()->create());
});

it('renders the local design token styleguide', function () {
    $this->get('/styleguide')
        ->assertOk()
        ->assertSee('Design Tokens')
        ->assertSee('#4893c6')
        ->assertSee('Inter')
        ->assertSee('Poppins');
});

it('does not expose the styleguide outside local and testing', function () {
    $this->app['env'] = 'production';

    $this->get('/styleguide')->assertNotFound();
});
