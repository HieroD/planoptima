<?php

namespace App\Http\Controllers;

use App\Enums\ActivityAction;
use App\Enums\UserRole;
use App\Models\User;
use App\Support\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function showLogin(): View
    {
        return view('auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            return redirect()->route('auth.login')
                ->withErrors(['email' => 'Email atau kata sandi salah.'])
                ->onlyInput('email');
        }

        $user = Auth::user();

        if (! $user->is_active) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            // Guest attribution relies on Auth::id() being null — this log
            // MUST run after Auth::logout() above; logging earlier would
            // attribute the row to the attempted (inactive) user.
            ActivityLogger::log(
                ActivityAction::Login,
                metadata: ['status' => 'failed_inactive', 'email' => $credentials['email']],
                userId: null,
            );

            return redirect()->route('auth.login')
                ->withErrors(['email' => 'Akun menunggu persetujuan admin.'])
                ->onlyInput('email');
        }

        $request->session()->regenerate();

        ActivityLogger::log(ActivityAction::Login);

        $landing = $user->role === UserRole::Admin ? route('admin.dashboard') : route('dashboard');

        return redirect()->intended($landing);
    }

    public function logout(Request $request): RedirectResponse
    {
        $userId = Auth::id();

        Auth::logout();

        if ($userId !== null) {
            ActivityLogger::log(ActivityAction::Logout, userId: $userId);
        }

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('auth.login');
    }

    public function showSignup(): View
    {
        return view('auth.signup');
    }

    public function signup(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'facility_name' => ['required', 'string', 'max:255'],
            'industry_type' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(8)],
            'tos' => ['accepted'],
        ]);

        User::create([
            'name' => $validated['name'],
            'facility_name' => $validated['facility_name'],
            'industry_type' => $validated['industry_type'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'role' => UserRole::ProductionManager,
            'is_active' => false,
        ]);

        return redirect()->route('auth.login')
            ->with('success', 'Akun berhasil dibuat dan menunggu persetujuan admin.');
    }
}
