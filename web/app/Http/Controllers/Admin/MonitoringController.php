<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ForecastStatus;
use App\Enums\PlanStatus;
use App\Exceptions\SimulationServiceException;
use App\Http\Controllers\Controller;
use App\Models\ForecastRun;
use App\Models\ProductionPlan;
use App\Services\SimulationServiceClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\View\View;

class MonitoringController extends Controller
{
    public function index(SimulationServiceClient $client): View
    {
        $lineId = (string) config('services.sim.line_id');

        try {
            $line = $client->line($lineId);
        } catch (SimulationServiceException|ConnectionException|RequestException) {
            $line = null;
        }

        return view('admin.monitoring', [
            'forecastCounts' => [
                'total' => ForecastRun::count(),
                'completed' => ForecastRun::where('status', ForecastStatus::Completed->value)->count(),
                'failed' => ForecastRun::where('status', ForecastStatus::Failed->value)->count(),
                'training' => ForecastRun::where('status', ForecastStatus::Training->value)->count(),
            ],
            'planCounts' => [
                'total' => ProductionPlan::count(),
                'layak' => ProductionPlan::where('status', PlanStatus::Layak->value)->count(),
                'tidak_layak' => ProductionPlan::where('status', PlanStatus::TidakLayak->value)->count(),
                'pending' => ProductionPlan::where('status', PlanStatus::Pending->value)->count(),
            ],
            'latestForecastRuns' => ForecastRun::query()->latest('created_at')->latest('id')->take(20)->get(),
            'latestPlans' => ProductionPlan::query()->latest('created_at')->latest('id')->take(20)->get(),
            'serviceConnected' => $line !== null,
        ]);
    }
}
