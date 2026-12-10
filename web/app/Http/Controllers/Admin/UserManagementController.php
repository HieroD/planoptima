<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ActivityAction;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\ActivityLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class UserManagementController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:255'],
            'role' => ['nullable', Rule::in(array_column(UserRole::cases(), 'value'))],
            'status' => ['nullable', Rule::in(['active', 'inactive', 'waiting'])],
        ]);

        $query = User::query()->orderBy('name');

        $search = trim((string) ($validated['q'] ?? ''));

        if ($search !== '') {
            $query->where(function (Builder $builder) use ($search): void {
                $builder->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        if (! empty($validated['role'])) {
            $query->where('role', $validated['role']);
        }

        match ($validated['status'] ?? null) {
            'active' => $query->where('is_active', true),
            'inactive' => $query->where('is_active', false),
            'waiting' => $query->where('role', UserRole::ProductionManager->value)
                ->where('is_active', false),
            default => null,
        };

        $users = $query->paginate(15)->withQueryString();

        return view('admin.users', [
            'users' => $users,
            'filters' => [
                'q' => $search,
                'role' => $validated['role'] ?? null,
                'status' => $validated['status'] ?? null,
            ],
            'roles' => UserRole::cases(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'role' => ['required', Rule::in(array_column(UserRole::cases(), 'value'))],
            'facility_name' => ['nullable', 'string', 'max:255'],
            'industry_type' => ['nullable', 'string', 'max:255'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'role' => UserRole::from($validated['role']),
            'facility_name' => $validated['facility_name'] ?? null,
            'industry_type' => $validated['industry_type'] ?? null,
            'password' => Hash::make($validated['password']),
            'is_active' => true,
        ]);

        $this->logManageUser($user, 'create');

        return redirect()->route('admin.users.index')
            ->with('success', 'Pengguna baru berhasil dibuat.');
    }

    public function approve(Request $request, User $user): RedirectResponse
    {
        if ($user->is_active) {
            return redirect()->route('admin.users.index')
                ->with('success', 'Pengguna sudah aktif.');
        }

        if ($this->isSelf($user)) {
            return $this->backWithError('Anda tidak dapat menyetujui akun Anda sendiri.');
        }

        $user->update(['is_active' => true]);

        $this->logManageUser($user, 'approve');

        return redirect()->route('admin.users.index')
            ->with('success', 'Pengguna berhasil disetujui.');
    }

    public function reject(Request $request, User $user): RedirectResponse
    {
        if ($this->isSelf($user)) {
            return $this->backWithError('Anda tidak dapat menolak akun Anda sendiri.');
        }

        if (! $this->isWaiting($user)) {
            return $this->backWithError('Hanya pengguna yang menunggu persetujuan yang dapat ditolak.');
        }

        $user->delete();

        $this->logManageUser($user, 'reject');

        return redirect()->route('admin.users.index')
            ->with('success', 'Pengguna yang menunggu persetujuan berhasil ditolak.');
    }

    public function toggleActive(Request $request, User $user): RedirectResponse
    {
        if ($this->isSelf($user)) {
            return $this->backWithError('Anda tidak dapat menonaktifkan akun Anda sendiri.');
        }

        $activating = ! $user->is_active;

        if (! $activating && $user->role === UserRole::Admin && $this->activeAdminCount() <= 1) {
            return $this->backWithError('Admin aktif terakhir tidak dapat dinonaktifkan.');
        }

        $user->update(['is_active' => $activating]);

        $this->logManageUser($user, 'toggle_active');

        return redirect()->route('admin.users.index')
            ->with('success', $activating
                ? 'Pengguna berhasil diaktifkan kembali.'
                : 'Pengguna berhasil dinonaktifkan.');
    }

    public function role(Request $request, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'role' => ['required', Rule::in(array_column(UserRole::cases(), 'value'))],
        ]);

        $newRole = UserRole::from($validated['role']);

        if ($this->isSelf($user)) {
            return $this->backWithError('Anda tidak dapat mengubah peran akun Anda sendiri.');
        }

        $demotingAdmin = $user->role === UserRole::Admin
            && $user->is_active
            && $newRole === UserRole::ProductionManager;

        if ($demotingAdmin && $this->activeAdminCount() <= 1) {
            return $this->backWithError('Admin aktif terakhir tidak dapat diubah perannya menjadi Manajer Produksi.');
        }

        $user->update(['role' => $newRole]);

        $this->logManageUser($user, 'role_change');

        return redirect()->route('admin.users.index')
            ->with('success', 'Peran pengguna berhasil diubah.');
    }

    private function isSelf(User $user): bool
    {
        return Auth::id() !== null && (int) Auth::id() === (int) $user->id;
    }

    private function isWaiting(User $user): bool
    {
        return $user->role === UserRole::ProductionManager && ! $user->is_active;
    }

    private function activeAdminCount(): int
    {
        return User::query()
            ->where('role', UserRole::Admin->value)
            ->where('is_active', true)
            ->count();
    }

    private function logManageUser(User $target, string $operation): void
    {
        ActivityLogger::log(ActivityAction::ManageUser, $target, [
            'operation' => $operation,
            'target_user_id' => $target->id,
        ]);
    }

    private function backWithError(string $message): RedirectResponse
    {
        return redirect()->route('admin.users.index')->with('error', $message);
    }
}
