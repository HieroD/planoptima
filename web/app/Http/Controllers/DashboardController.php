<?php

namespace App\Http\Controllers;

use App\Exceptions\SimulationServiceException;
use App\Services\SimulationServiceClient;
use App\Support\Dashboard\DashboardBuilder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(DashboardBuilder $builder): View
    {
        $lineId = (string) config('services.sim.line_id');
        $latestPlan = session('latest_plan');
        $latestPlan = is_array($latestPlan) ? $latestPlan : null;

        $snapshot = $builder->build($lineId, $latestPlan);

        return view('dashboard', [
            'snapshot' => $snapshot,
            'trendEndpoint' => route('dashboard.trend'),
        ]);
    }

    public function trend(Request $request, SimulationServiceClient $client, DashboardBuilder $builder): JsonResponse
    {
        $validated = $request->validate([
            'weeks' => ['required', 'integer', 'in:12,24'],
        ]);

        $lineId = (string) config('services.sim.line_id');
        $weeks = (int) $validated['weeks'];

        try {
            $series = $client->demandSeries($lineId, $weeks);
        } catch (SimulationServiceException) {
            return response()->json(['message' => 'Layanan simulasi tidak tersedia.'], 503);
        }

        return response()->json($builder->trendPayload($series, $weeks));
    }
}
