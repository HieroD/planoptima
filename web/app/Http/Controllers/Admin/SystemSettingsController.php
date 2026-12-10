<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\View\View;

class SystemSettingsController extends Controller
{
    public function index(): View
    {
        $isMaintenance = app()->isDownForMaintenance();

        return view('admin.settings', [
            'appName' => (string) config('app.name'),
            'appEnv' => (string) config('app.env'),
            'facilityName' => (string) config('planoptima.facility_name'),
            'simBaseUrl' => (string) config('services.sim.base_url'),
            'simLineId' => (string) config('services.sim.line_id'),
            'simTimeout' => (int) config('services.sim.timeout'),
            // Verbatim policy: PM signup stays inactive until an admin
            // approves; admin accounts are only created by an admin.
            'registrationPolicy' => 'PM mendaftar -> menunggu persetujuan admin; admin hanya dibuat admin',
            'isMaintenance' => $isMaintenance,
            'maintenanceStatusText' => $isMaintenance
                ? 'Mode perawatan aktif'
                : 'Mode perawatan nonaktif',
        ]);
    }

    public function toggleMaintenance(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'enabled' => ['required', 'boolean'],
        ]);

        if ($validated['enabled']) {
            Artisan::call('down');

            return redirect()->route('admin.settings')
                ->with('success', 'Mode perawatan berhasil diaktifkan.');
        }

        Artisan::call('up');

        return redirect()->route('admin.settings')
            ->with('success', 'Mode perawatan berhasil dinonaktifkan.');
    }
}
