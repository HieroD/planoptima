<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>Manajemen Pengguna — {{ config('app.name', 'PlanOptima') }}</title>

        @fonts

        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="min-h-dvh bg-canvas font-sans text-ink">
        <main class="mx-auto max-w-[1600px] px-4 pb-28 pt-6 sm:px-6 lg:px-8">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h1 class="font-display text-[28px] leading-[33.6px] tracking-[-0.7px] text-ink">Manajemen Pengguna</h1>
                    <p class="pt-1 text-sm leading-[20.3px] text-muted">Kelola akun, persetujuan, dan peran pengguna PlanOptima.</p>
                </div>

                <div class="flex flex-wrap items-center gap-3">
                    <a href="{{ route('admin.dashboard') }}" class="inline-flex h-11 items-center justify-center gap-2 rounded-control border-[0.667px] border-line bg-surface px-4 text-xs font-semibold text-ink transition-colors hover:bg-canvas">
                        Dashboard Admin
                    </a>
                    <form method="POST" action="{{ route('auth.logout') }}">
                        @csrf
                        <button type="submit" class="inline-flex h-11 items-center justify-center gap-2 rounded-control border-[0.667px] border-line bg-surface px-4 text-xs font-semibold text-ink transition-colors hover:bg-canvas">
                            <x-fas-arrow-right-from-bracket class="size-[17px]" />
                            Keluar
                        </button>
                    </form>
                </div>
            </div>

            <div class="space-y-6 pt-6">
                @if (session('success'))
                    <div class="rounded-control border-[0.667px] border-success/30 bg-success-soft p-4 text-sm text-success" role="status">
                        {{ session('success') }}
                    </div>
                @endif

                @if (session('error'))
                    <div class="rounded-control border-[0.667px] border-danger/30 bg-danger-soft p-4 text-sm text-danger" role="alert">
                        {{ session('error') }}
                    </div>
                @endif

                @if ($errors->any())
                    <div class="rounded-card border-[0.667px] border-danger/30 bg-danger-soft p-4 text-sm text-danger" role="alert">
                        <ul class="list-disc ps-5">
                            @foreach ($errors->all() as $message)
                                <li>{{ $message }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <section class="rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card" aria-label="Tambah pengguna baru">
                    <h2 class="font-display text-lg font-bold text-ink">Tambah Pengguna Baru</h2>
                    <p class="pt-1 text-sm text-muted">Pengguna yang dibuat oleh admin langsung aktif dengan peran yang dipilih dan kata sandi sementara.</p>

                    <form method="POST" action="{{ route('admin.users.store') }}" class="grid gap-4 pt-4 sm:grid-cols-2">
                        @csrf

                        <div>
                            <label for="new-name" class="text-sm font-semibold text-ink">Nama</label>
                            <input id="new-name" type="text" name="name" required autocomplete="name" value="{{ old('name') }}" class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink">
                            @error('name')<p class="pt-1 text-xs text-danger">{{ $message }}</p>@enderror
                        </div>

                        <div>
                            <label for="new-email" class="text-sm font-semibold text-ink">Email</label>
                            <input id="new-email" type="email" name="email" required autocomplete="email" value="{{ old('email') }}" class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink">
                            @error('email')<p class="pt-1 text-xs text-danger">{{ $message }}</p>@enderror
                        </div>

                        <div>
                            <label for="new-role" class="text-sm font-semibold text-ink">Peran</label>
                            <select id="new-role" name="role" required class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink">
                                <option value="production_manager" @selected(old('role', 'production_manager') === 'production_manager')>Manajer Produksi</option>
                                <option value="admin" @selected(old('role') === 'admin')>Admin</option>
                            </select>
                            @error('role')<p class="pt-1 text-xs text-danger">{{ $message }}</p>@enderror
                        </div>

                        <div>
                            <label for="new-facility" class="text-sm font-semibold text-ink">Nama fasilitas</label>
                            <input id="new-facility" type="text" name="facility_name" value="{{ old('facility_name') }}" class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink">
                            @error('facility_name')<p class="pt-1 text-xs text-danger">{{ $message }}</p>@enderror
                        </div>

                        <div>
                            <label for="new-industry" class="text-sm font-semibold text-ink">Jenis industri</label>
                            <input id="new-industry" type="text" name="industry_type" value="{{ old('industry_type') }}" class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink">
                            @error('industry_type')<p class="pt-1 text-xs text-danger">{{ $message }}</p>@enderror
                        </div>

                        <div>
                            <label for="new-password" class="text-sm font-semibold text-ink">Kata Sandi Sementara</label>
                            <input id="new-password" type="password" name="password" required autocomplete="new-password" class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink">
                            @error('password')<p class="pt-1 text-xs text-danger">{{ $message }}</p>@enderror
                        </div>

                        <div>
                            <label for="new-password-confirmation" class="text-sm font-semibold text-ink">Konfirmasi Kata Sandi</label>
                            <input id="new-password-confirmation" type="password" name="password_confirmation" required autocomplete="new-password" class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink">
                        </div>

                        <div class="sm:col-span-2">
                            <button type="submit" class="inline-flex h-11 items-center justify-center gap-2 rounded-control bg-brand-strong px-4 text-sm font-semibold text-white transition-colors hover:bg-ink">
                                Buat Pengguna
                            </button>
                        </div>
                    </form>
                </section>

                <section class="rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card" aria-label="Daftar pengguna">
                    <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                        <div>
                            <h2 class="font-display text-lg font-bold text-ink">Daftar Pengguna</h2>
                            <p class="pt-1 text-sm text-muted">{{ $users->total() }} pengguna terdaftar.</p>
                        </div>

                        <form method="GET" action="{{ route('admin.users.index') }}" class="flex flex-wrap items-center gap-2">
                            <label for="user-search" class="sr-only">Cari pengguna</label>
                            <input id="user-search" type="search" name="q" value="{{ $filters['q'] }}" placeholder="Cari nama atau email" class="h-11 rounded-control border-[0.667px] border-line bg-canvas px-3 text-sm text-ink">
                            <label for="user-role-filter" class="sr-only">Filter peran</label>
                            <select id="user-role-filter" name="role" class="h-11 rounded-control border-[0.667px] border-line bg-canvas px-3 text-sm text-ink">
                                <option value="">Semua peran</option>
                                <option value="production_manager" @selected($filters['role'] === 'production_manager')>Manajer Produksi</option>
                                <option value="admin" @selected($filters['role'] === 'admin')>Admin</option>
                            </select>
                            <label for="user-status-filter" class="sr-only">Filter status</label>
                            <select id="user-status-filter" name="status" class="h-11 rounded-control border-[0.667px] border-line bg-canvas px-3 text-sm text-ink">
                                <option value="">Semua status</option>
                                <option value="active" @selected($filters['status'] === 'active')>Aktif</option>
                                <option value="inactive" @selected($filters['status'] === 'inactive')>Nonaktif</option>
                                <option value="waiting" @selected($filters['status'] === 'waiting')>Menunggu</option>
                            </select>
                            <button type="submit" class="inline-flex h-11 items-center justify-center rounded-control bg-brand-strong px-4 text-xs font-semibold text-white transition-colors hover:bg-ink">Terapkan</button>
                        </form>
                    </div>

                    <div class="mt-4 overflow-x-auto">
                        <table class="w-full min-w-[900px] text-left text-sm">
                            <thead>
                                <tr class="border-b-[0.667px] border-line text-xs font-semibold uppercase tracking-wide text-muted">
                                    <th scope="col" class="pb-3 pr-4">Nama</th>
                                    <th scope="col" class="pb-3 pr-4">Email</th>
                                    <th scope="col" class="pb-3 pr-4">Peran</th>
                                    <th scope="col" class="pb-3 pr-4">Status</th>
                                    <th scope="col" class="pb-3 pr-4">Fasilitas</th>
                                    <th scope="col" class="pb-3">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($users as $managedUser)
                                    @php
                                        $isWaiting = $managedUser->role === \App\Enums\UserRole::ProductionManager && ! $managedUser->is_active;
                                        $statusLabel = $managedUser->is_active ? 'Aktif' : ($isWaiting ? 'Menunggu' : 'Nonaktif');
                                        $statusTone = $managedUser->is_active ? 'success' : ($isWaiting ? 'warning' : 'danger');
                                        $roleLabel = $managedUser->role === \App\Enums\UserRole::Admin ? 'Admin' : 'Manajer Produksi';
                                    @endphp
                                    <tr class="border-b-[0.667px] border-line/60 last:border-0">
                                        <td class="py-3 pr-4 font-semibold text-ink">{{ $managedUser->name }}</td>
                                        <td class="py-3 pr-4 text-muted">{{ $managedUser->email }}</td>
                                        <td class="py-3 pr-4"><x-badge tone="neutral">{{ $roleLabel }}</x-badge></td>
                                        <td class="py-3 pr-4"><x-badge :tone="$statusTone">{{ $statusLabel }}</x-badge></td>
                                        <td class="py-3 pr-4 text-muted">{{ $managedUser->facility_name ?? '—' }}</td>
                                        <td class="py-3">
                                            <div class="flex flex-wrap items-center gap-2">
                                                @if ($isWaiting)
                                                    <form method="POST" action="{{ route('admin.users.approve', $managedUser) }}">
                                                        @csrf
                                                        <button type="submit" class="inline-flex h-9 items-center justify-center rounded-control bg-brand-strong px-3 text-xs font-semibold text-white transition-colors hover:bg-ink">Setujui</button>
                                                    </form>
                                                    <form method="POST" action="{{ route('admin.users.reject', $managedUser) }}" onsubmit="return confirm('Tolak pengguna ini? Pendaftaran yang menunggu akan dihapus.');">
                                                        @csrf
                                                        <button type="submit" class="inline-flex h-9 items-center justify-center rounded-control border-[0.667px] border-danger/40 bg-surface px-3 text-xs font-semibold text-danger transition-colors hover:bg-danger-soft">Tolak</button>
                                                    </form>
                                                @endif

                                                <form method="POST" action="{{ route('admin.users.toggle-active', $managedUser) }}">
                                                    @csrf
                                                    <button type="submit" class="inline-flex h-9 items-center justify-center rounded-control border-[0.667px] border-line bg-surface px-3 text-xs font-semibold text-ink transition-colors hover:bg-canvas">
                                                        {{ $managedUser->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                                    </button>
                                                </form>

                                                <form method="POST" action="{{ route('admin.users.role', $managedUser) }}" class="flex items-center gap-2">
                                                    @csrf
                                                    @method('PATCH')
                                                    <label for="role-{{ $managedUser->id }}" class="sr-only">Ubah peran {{ $managedUser->name }}</label>
                                                    <select id="role-{{ $managedUser->id }}" name="role" class="h-9 rounded-control border-[0.667px] border-line bg-canvas px-2 text-xs text-ink">
                                                        <option value="production_manager" @selected($managedUser->role === \App\Enums\UserRole::ProductionManager)>Manajer Produksi</option>
                                                        <option value="admin" @selected($managedUser->role === \App\Enums\UserRole::Admin)>Admin</option>
                                                    </select>
                                                    <button type="submit" class="inline-flex h-9 items-center justify-center rounded-control border-[0.667px] border-line bg-surface px-3 text-xs font-semibold text-ink transition-colors hover:bg-canvas">Ubah Peran</button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="6" class="py-6 text-center text-muted">Tidak ada pengguna yang cocok.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    <div class="pt-4">
                        {{ $users->links() }}
                    </div>
                </section>
            </div>
        </main>
    </body>
</html>
