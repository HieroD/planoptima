<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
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
            'user' => Auth::user(),
            'roleLabel' => 'Manajer Produksi',
            'lineId' => (string) config('services.sim.line_id', '—'),
            'simHost' => $hostLabel,
            'timeout' => (int) config('services.sim.timeout', 0),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'facility_name' => ['required', 'string', 'max:255'],
            'industry_type' => ['required', 'string', 'max:255'],
        ]);

        Auth::user()->update($validated);

        return redirect()->route('profil.index')
            ->with('success', 'Profil berhasil diperbarui.');
    }

    public function password(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);

        // Must run before the hash update: it validates the current password and keeps this device's session valid.
        Auth::logoutOtherDevices($validated['current_password']);

        Auth::user()->update(['password' => Hash::make($validated['password'])]);

        return redirect()->route('profil.index')
            ->with('success', 'Kata sandi berhasil diubah.');
    }
}
