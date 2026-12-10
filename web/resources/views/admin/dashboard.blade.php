<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>Dashboard Admin — {{ config('app.name', 'PlanOptima') }}</title>

        @fonts

        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="min-h-dvh bg-canvas font-sans text-ink">
        <main class="mx-auto max-w-[1600px] px-4 pb-28 pt-6 sm:px-6 lg:px-8">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h1 class="font-display text-[28px] leading-[33.6px] tracking-[-0.7px] text-ink">Dashboard Admin</h1>
                    <p class="pt-1 text-sm leading-[20.3px] text-muted">Ringkasan pengguna, proses, dan aktivitas sistem PlanOptima.</p>
                </div>

                <div class="flex flex-wrap items-center gap-3">
                    @if ($serviceConnected)
                        <x-badge tone="success" icon="fas-circle-check">FastAPI terhubung</x-badge>
                    @else
                        <x-badge tone="danger" icon="fas-triangle-exclamation">FastAPI tidak terhubung</x-badge>
                    @endif

                    <form method="POST" action="{{ route('auth.logout') }}">
                        @csrf
                        <button
                            type="submit"
                            class="inline-flex h-11 items-center justify-center gap-2 rounded-control border-[0.667px] border-line bg-surface px-4 text-xs font-semibold text-ink transition-colors hover:bg-canvas"
                        >
                            <x-fas-arrow-right-from-bracket class="size-[17px]" />
                            Keluar
                        </button>
                    </form>
                </div>
            </div>

            <div class="space-y-6 pt-6">
                <div class="grid grid-cols-1 gap-6 sm:grid-cols-2 xl:grid-cols-4">
                    <x-kpi-card title="Total Pengguna" icon="fas-users" :value="$totalUsers" hint="Semua akun terdaftar" />
                    <x-kpi-card title="Pengguna Aktif" icon="fas-user-check" :value="$activeUsers" hint="Akun yang dapat masuk" />
                    <x-kpi-card title="Menunggu Persetujuan" icon="fas-user-clock" :value="$waitingUsers" hint="Manajer Produksi menunggu persetujuan admin" />
                    <x-kpi-card title="Admin Aktif" icon="fas-user-shield" :value="$adminUsers" hint="Administrator aktif" />
                    <x-kpi-card title="Total Pelatihan Forecasting" icon="fas-chart-line" :value="$totalForecastRuns" hint="Semua pelatihan forecasting" />
                    <x-kpi-card title="Forecasting Selesai" icon="fas-circle-check" :value="$completedForecastRuns" hint="Pelatihan selesai tanpa error" />
                    <x-kpi-card title="Total Rencana Produksi" icon="fas-clipboard-check" :value="$totalPlans" hint="Semua rencana produksi" />
                    <x-kpi-card title="Rencana Layak" icon="fas-industry" :value="$layakPlans" hint="Rencana yang layak" />
                </div>

                <section
                    class="rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card"
                    x-data='activityTrend({ payload: @json($trend) })'
                >
                    <div>
                        <h2 class="font-display text-lg leading-[23.4px] tracking-[-0.25px] text-ink">Aktivitas 14 Hari Terakhir</h2>
                        <p class="pt-1 text-xs leading-[17.4px] text-muted">Jumlah aktivitas pengguna per hari.</p>
                    </div>

                    <div class="relative mt-2 h-[240px] w-full sm:h-[260px]">
                        <canvas x-ref="canvas" aria-label="Grafik aktivitas pengguna 14 hari terakhir" role="img"></canvas>
                    </div>
                </section>

                <section class="rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card" aria-label="Aktivitas terbaru">
                    <h2 class="font-display text-lg leading-[23.4px] tracking-[-0.25px] text-ink">Aktivitas Terbaru</h2>

                    <div class="mt-4 overflow-x-auto">
                        <table class="w-full min-w-[640px] text-left text-sm">
                            <thead>
                                <tr class="border-b-[0.667px] border-line text-xs font-semibold uppercase tracking-wide text-muted">
                                    <th scope="col" class="pb-3 pr-4">Pengguna</th>
                                    <th scope="col" class="pb-3 pr-4">Aksi</th>
                                    <th scope="col" class="pb-3">Waktu</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($recentActivity as $log)
                                    <tr class="border-b-[0.667px] border-line/60 last:border-0">
                                        <td class="py-3 pr-4">
                                            <span class="block font-semibold text-ink">{{ $log->user?->name ?? 'Sistem' }}</span>
                                            @if ($log->user)
                                                <span class="block pt-0.5 text-xs text-muted">{{ $log->user->email }}</span>
                                            @endif
                                        </td>
                                        <td class="py-3 pr-4 text-muted">{{ $log->action?->value ?? '—' }}</td>
                                        <td class="py-3 text-muted">{{ $log->created_at?->locale('id')->translatedFormat('d M Y H:i') ?? '—' }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="3" class="py-6 text-center text-muted">Belum ada aktivitas tercatat.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>
        </main>
    </body>
</html>
