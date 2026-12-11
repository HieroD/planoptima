<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>Monitoring Proses Sistem - {{ config('app.name', 'PlanOptima') }}</title>

        @fonts

        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="min-h-dvh bg-canvas font-sans text-ink">
        <main class="mx-auto max-w-[1600px] px-4 pb-28 pt-6 sm:px-6 lg:px-8">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h1 class="font-display text-[28px] leading-[33.6px] tracking-[-0.7px] text-ink">Monitoring Proses Sistem</h1>
                    <p class="pt-1 text-sm leading-[20.3px] text-muted">Status pelatihan forecasting dan rencana produksi dari riwayat sistem.</p>
                </div>

                <div class="flex flex-wrap items-center gap-3">
                    @if ($serviceConnected)
                        <x-badge tone="success" icon="fas-circle-check">FastAPI terhubung</x-badge>
                    @else
                        <x-badge tone="danger" icon="fas-triangle-exclamation">FastAPI tidak terhubung</x-badge>
                    @endif

                    <form method="GET" action="{{ route('admin.monitoring') }}">
                        <button type="submit" class="inline-flex h-11 items-center justify-center gap-2 rounded-control border-[0.667px] border-line bg-surface px-4 text-xs font-semibold text-ink transition-colors hover:bg-canvas">
                            <x-fas-rotate-right class="size-[17px]" />
                            Muat Ulang
                        </button>
                    </form>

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

            <div class="space-y-6 pt-6" x-data="{ refreshTimer: null, init() { this.refreshTimer = setInterval(() => location.reload(), 15000); }, destroy() { clearInterval(this.refreshTimer); } }">
                <section class="rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card" aria-label="Informasi proses">
                    <h2 class="font-display text-lg leading-[23.4px] tracking-[-0.25px] text-ink">Mode Eksekusi</h2>
                    <p class="pt-1 text-sm text-muted">Proses berjalan sinkron (blocking, ADR-003) - tidak ada antrean worker; durasi eksekusi tidak tercatat, ditampilkan dengan tanda kosong.</p>
                    <p class="pt-1 text-xs text-muted">Halaman ini memuat ulang otomatis setiap 15 detik.</p>
                </section>

                <div class="grid grid-cols-1 gap-6 sm:grid-cols-2 xl:grid-cols-4">
                    <x-kpi-card title="Total Pelatihan Forecasting" icon="fas-chart-line" :value="$forecastCounts['total']" hint="Semua pelatihan forecasting tercatat" />
                    <x-kpi-card title="Forecasting Berhasil" icon="fas-circle-check" :value="$forecastCounts['completed']" hint="Pelatihan selesai tanpa error" />
                    <x-kpi-card title="Forecasting Gagal" icon="fas-triangle-exclamation" :value="$forecastCounts['failed']" hint="Pelatihan berakhir dengan error" />
                    <x-kpi-card title="Forecasting Berjalan" icon="fas-clock" :value="$forecastCounts['training']" hint="Pelatihan masih berjalan atau tertahan" />
                    <x-kpi-card title="Total Rencana Produksi" icon="fas-clipboard-check" :value="$planCounts['total']" hint="Semua rencana produksi" />
                    <x-kpi-card title="Rencana Layak" icon="fas-industry" :value="$planCounts['layak']" hint="Rencana dinyatakan layak" />
                    <x-kpi-card title="Rencana Tidak Layak" icon="fas-triangle-exclamation" :value="$planCounts['tidak_layak']" hint="Rencana dinyatakan tidak layak" />
                    <x-kpi-card title="Rencana Menunggu" icon="fas-clock" :value="$planCounts['pending']" hint="Status kelayakan belum ditentukan" />
                </div>

                <section class="rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card" aria-label="Pelatihan Forecasting Terakhir">
                    <h2 class="font-display text-lg leading-[23.4px] tracking-[-0.25px] text-ink">Pelatihan Forecasting Terakhir</h2>
                    <p class="pt-1 text-xs leading-[17.4px] text-muted">20 pelatihan terbaru dari riwayat sistem.</p>

                    <div class="mt-4 overflow-x-auto">
                        <table class="w-full min-w-[720px] text-left text-sm">
                            <thead>
                                <tr class="border-b-[0.667px] border-line text-xs font-semibold uppercase tracking-wide text-muted">
                                    <th scope="col" class="pb-3 pr-4">ID</th>
                                    <th scope="col" class="pb-3 pr-4">Waktu Mulai</th>
                                    <th scope="col" class="pb-3 pr-4">Status</th>
                                    <th scope="col" class="pb-3 pr-4">Horizon</th>
                                    <th scope="col">Durasi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($latestForecastRuns as $run)
                                    @php
                                        $statusValue = $run->status instanceof \App\Enums\ForecastStatus ? $run->status->value : (string) ($run->status ?? '');
                                        $statusLabel = match ($statusValue) {
                                            'completed' => 'Selesai',
                                            'failed' => 'Gagal',
                                            'training' => 'Pelatihan',
                                            default => $statusValue !== '' ? $statusValue : '—',
                                        };
                                        $statusTone = match ($statusValue) {
                                            'completed' => 'success',
                                            'failed' => 'danger',
                                            'training' => 'warning',
                                            default => 'neutral',
                                        };
                                    @endphp
                                    <tr class="border-b-[0.667px] border-line/60 last:border-0">
                                        <td class="py-3 pr-4 font-semibold text-ink">#{{ $run->id }}</td>
                                        <td class="py-3 pr-4 text-muted">{{ $run->created_at?->locale('id')->translatedFormat('d M Y H:i') ?? '—' }}</td>
                                        <td class="py-3 pr-4"><x-badge :tone="$statusTone">{{ $statusLabel }}</x-badge></td>
                                        <td class="py-3 pr-4 text-muted">{{ $run->horizon ?? '—' }}</td>
                                        <td class="py-3 text-muted">—</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="5" class="py-6 text-center text-muted">Belum ada pelatihan forecasting.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </section>

                <section class="rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card" aria-label="Rencana Produksi Terakhir">
                    <h2 class="font-display text-lg leading-[23.4px] tracking-[-0.25px] text-ink">Rencana Produksi Terakhir</h2>
                    <p class="pt-1 text-xs leading-[17.4px] text-muted">20 rencana produksi terbaru dari riwayat sistem.</p>

                    <div class="mt-4 overflow-x-auto">
                        <table class="w-full min-w-[720px] text-left text-sm">
                            <thead>
                                <tr class="border-b-[0.667px] border-line text-xs font-semibold uppercase tracking-wide text-muted">
                                    <th scope="col" class="pb-3 pr-4">ID</th>
                                    <th scope="col" class="pb-3 pr-4">Nama</th>
                                    <th scope="col" class="pb-3 pr-4">Waktu</th>
                                    <th scope="col" class="pb-3 pr-4">Status</th>
                                    <th scope="col">Target Hasil</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($latestPlans as $plan)
                                    @php
                                        $planStatus = $plan->status instanceof \App\Enums\PlanStatus ? $plan->status : null;
                                        $planLabel = $planStatus?->label() ?? (
                                            $plan->status instanceof \BackedEnum
                                            ? $plan->status->value
                                            : (string) ($plan->status ?? '')
                                        );
                                        $planLabel = $planLabel !== '' ? $planLabel : '—';
                                        $planTone = $planStatus?->tone() ?? 'neutral';
                                    @endphp
                                    <tr class="border-b-[0.667px] border-line/60 last:border-0">
                                        <td class="py-3 pr-4 font-semibold text-ink">#{{ $plan->id }}</td>
                                        <td class="py-3 pr-4 font-semibold text-ink">{{ $plan->name ?? '—' }}</td>
                                        <td class="py-3 pr-4 text-muted">{{ $plan->created_at?->locale('id')->translatedFormat('d M Y H:i') ?? '—' }}</td>
                                        <td class="py-3 pr-4"><x-badge :tone="$planTone">{{ $planLabel }}</x-badge></td>
                                        <td class="py-3 text-muted">{{ $plan->target_yield ?? '—' }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="5" class="py-6 text-center text-muted">Belum ada rencana produksi.</td>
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
