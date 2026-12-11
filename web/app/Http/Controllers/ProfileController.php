<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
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
        $user = Auth::user();
        $nameParts = collect(explode(' ', (string) $user->name))->filter()->take(2);

        return view('profil', [
            'user' => $user,
            'roleLabel' => $user->role === UserRole::Admin ? 'Administrator' : 'Manajer Produksi',
            'initials' => $nameParts->map(fn (string $part): string => mb_substr($part, 0, 1))->implode(''),
            'memberSince' => $user->created_at?->locale('id')->translatedFormat('d F Y') ?? '—',
            'activeTab' => 'profil',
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
            ->with('success', 'Profil berhasil diperbarui.')
            ->with('active_tab', 'profil');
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
            ->with('success', 'Kata sandi berhasil diubah.')
            ->with('active_tab', 'keamanan');
    }
}
