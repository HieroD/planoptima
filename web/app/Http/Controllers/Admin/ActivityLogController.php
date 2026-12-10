<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ActivityAction;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ActivityLogController extends Controller
{
    /** Indonesian labels per ActivityAction case; value stays the enum string. */
    public const array ACTION_LABELS = [
        ActivityAction::UploadDataset->value => 'Unggah Dataset',
        ActivityAction::TrainForecast->value => 'Pelatihan Forecasting',
        ActivityAction::CreatePlan->value => 'Buat Rencana Produksi',
        ActivityAction::UpdateConfig->value => 'Perbarui Konfigurasi',
        ActivityAction::ActivateConfig->value => 'Aktifkan Konfigurasi',
        ActivityAction::ManageUser->value => 'Kelola Pengguna',
        ActivityAction::Login->value => 'Masuk',
        ActivityAction::Logout->value => 'Keluar',
    ];

    public const array STATUS_LABELS = [
        'success' => 'Sukses',
        'failed' => 'Gagal',
        'failed_inactive' => 'Gagal (menunggu persetujuan)',
    ];

    public function index(Request $request): View
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:255'],
            'action' => ['nullable', Rule::in(array_column(ActivityAction::cases(), 'value'))],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
        ]);

        $query = ActivityLog::query()
            ->with('user')
            ->leftJoin('users', 'users.id', '=', 'activity_logs.user_id')
            ->select('activity_logs.*');

        $search = trim((string) ($validated['q'] ?? ''));

        if ($search !== '') {
            $query->where(function ($builder) use ($search): void {
                $builder->where('users.name', 'like', "%{$search}%")
                    ->orWhere('users.email', 'like', "%{$search}%");
            });
        }

        if (! empty($validated['action'])) {
            $query->where('activity_logs.action', $validated['action']);
        }

        if (! empty($validated['date_from'])) {
            $query->whereDate('activity_logs.created_at', '>=', $validated['date_from']);
        }

        if (! empty($validated['date_to'])) {
            $query->whereDate('activity_logs.created_at', '<=', $validated['date_to']);
        }

        $logs = $query
            ->orderByDesc('activity_logs.created_at')
            ->orderByDesc('activity_logs.id')
            ->paginate(20)
            ->withQueryString();

        return view('admin.activity-logs', [
            'logs' => $logs,
            'actions' => ActivityAction::cases(),
            'actionLabels' => self::ACTION_LABELS,
            'statusLabels' => self::STATUS_LABELS,
            'filters' => [
                'q' => $search,
                'action' => $validated['action'] ?? null,
                'date_from' => $validated['date_from'] ?? null,
                'date_to' => $validated['date_to'] ?? null,
            ],
        ]);
    }
}
