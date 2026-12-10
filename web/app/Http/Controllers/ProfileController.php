<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

class ProfileController extends Controller
{
    public function index(): View
    {
        $baseUrl = (string) config('services.sim.base_url', '');
        $host = parse_url($baseUrl, PHP_URL_HOST);
        $port = parse_url($baseUrl, PHP_URL_PORT);
        $hostLabel = is_string($host) && $host !== ''
            ? $host.($port !== null ? ":{$port}" : '')
            : ($baseUrl !== '' ? $baseUrl : '—');

        return view('profil', [
            'managerName' => (string) config('planoptima.manager_fallback', '—'),
            'roleLabel' => 'Manajer Produksi',
            'facilityName' => (string) config('planoptima.facility_name', '—'),
            'lineId' => (string) config('services.sim.line_id', '—'),
            'simHost' => $hostLabel,
            'timeout' => (int) config('services.sim.timeout', 0),
        ]);
    }
}
