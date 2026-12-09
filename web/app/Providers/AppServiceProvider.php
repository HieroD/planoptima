<?php

namespace App\Providers;

use App\Services\SimulationServiceClient;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(SimulationServiceClient::class, function (): SimulationServiceClient {
            return new SimulationServiceClient(
                (string) config('services.sim.base_url'),
                (int) config('services.sim.timeout'),
            );
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
