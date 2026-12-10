<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ForecastStatus;
use App\Enums\PlanStatus;
use App\Enums\UserRole;
use App\Exceptions\SimulationServiceException;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\ForecastRun;
use App\Models\ProductionPlan;
use App\Models\User;
use App\Services\SimulationServiceClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(SimulationServiceClient $client): View
    {
        $lineId = (string) config('services.sim.line_id');

        try {
            $line = $client->line($lineId);
        } catch (SimulationServiceException|ConnectionException|RequestException) {
            $line = null;
        }

        return view('admin.dashboard', [
            'totalUsers' => User::count(),
            'activeUsers' => User::where('is_active', true)->count(),
            'waitingUsers' => User::where('role', UserRole::ProductionManager->value)
                ->where('is_active', false)
                ->count(),
            'adminUsers' => User::where('role', UserRole::Admin->value)
                ->where('is_active', true)
                ->count(),
            'totalForecastRuns' => ForecastRun::count(),
            'completedForecastRuns' => ForecastRun::where('status', ForecastStatus::Completed->value)->count(),
            'totalPlans' => ProductionPlan::count(),
            'layakPlans' => ProductionPlan::where('status', PlanStatus::Layak->value)->count(),
            'serviceConnected' => $line !== null,
            'trend' => $this->activityTrend(),
            'recentActivity' => ActivityLog::with('user')->latest('created_at')->take(10)->get(),
        ]);
    }

    /**
     * @return array{labels: list<string>, counts: list<int>}
     */
    private function activityTrend(): array
    {
        $today = Carbon::today();
        $start = $today->copy()->subDays(13);

        $counts = ActivityLog::query()
            ->selectRaw('DATE(created_at) AS activity_date, COUNT(*) AS total')
            ->whereDate('created_at', '>=', $start)
            ->groupBy('activity_date')
            ->pluck('total', 'activity_date');

        $byDate = [];

        foreach ($counts as $date => $total) {
            $byDate[Carbon::parse((string) $date)->format('Y-m-d')] = (int) $total;
        }

        $labels = [];
        $series = [];

        for ($offset = 13; $offset >= 0; $offset--) {
            $date = $today->copy()->subDays($offset)->format('Y-m-d');
            $labels[] = $date;
            $series[] = $byDate[$date] ?? 0;
        }

        return ['labels' => $labels, 'counts' => $series];
    }
}
