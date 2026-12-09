@php
    use App\Support\Dashboard\DashboardState;

    $facilityName = config('planoptima.facility_name');
    $periodLabel = $snapshot->periodLabel ?? now()->locale('id')->translatedFormat('F Y');

    [$actionLabel, $actionHref, $actionIcon] = match ($snapshot->state) {
        DashboardState::ServiceUnavailable => ['Coba lagi', route('dashboard'), 'fas-rotate-right'],
        DashboardState::LineMissing => ['Konfigurasi Pabrik', route('features.show', 'konfigurasi-pabrik'), 'fas-industry'],
        DashboardState::DatasetMissing => ['Unggah Data Permintaan', route('features.show', 'data-permintaan'), 'fas-plus'],
        DashboardState::Ready => $snapshot->hasForecast()
            ? ['Buat Rencana Produksi', route('features.show', 'rencana-produksi'), 'fas-plus']
            : ['Latih Forecasting', route('features.show', 'demand-forecasting'), 'fas-chart-line'],
    };

    $targetBadgeIcon = match ($snapshot->targetBadge()['tone']) {
        'success' => 'fas-circle-check',
        'danger' => 'fas-triangle-exclamation',
        default => 'fas-circle-info',
    };
@endphp

<x-layouts.app title="Dashboard Produksi">
    <div class="mx-auto max-w-[1600px] px-4 pb-28 pt-6 sm:px-6 lg:px-8">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h1 class="font-display text-[28px] leading-[33.6px] tracking-[-0.7px] text-ink">Dashboard Produksi</h1>
                <p class="pt-1 text-sm leading-[20.3px] text-muted">Ringkasan perencanaan dan kesiapan produksi {{ $facilityName }}.</p>
            </div>

            <div class="flex flex-wrap items-center gap-3 print-hide">
                <span class="inline-flex h-11 items-center justify-center gap-2 rounded-control border-[0.667px] border-line bg-surface px-4 text-xs font-semibold text-ink">
                    <x-fas-calendar-days class="size-[17px]" />
                    {{ $periodLabel }}
                </span>

                <a
                    href="{{ $actionHref }}"
                    class="inline-flex h-11 items-center justify-center gap-2 rounded-control border-[0.667px] border-transparent bg-brand-strong px-4 text-xs font-semibold text-white transition-colors hover:bg-ink"
                >
                    @svg($actionIcon, 'size-[17px]')
                    {{ $actionLabel }}
                </a>
            </div>
        </div>

        <div class="pt-6">
            @if ($snapshot->state === DashboardState::ServiceUnavailable)
                <x-empty-state
                    icon="fas-triangle-exclamation"
                    tone="danger"
                    title="Layanan simulasi tidak tersedia"
                    description="Dashboard membutuhkan layanan FastAPI di port 8010. Pastikan layanan berjalan, lalu coba lagi."
                >
                    <x-slot:actions>
                        <a href="{{ route('dashboard') }}" class="inline-flex h-11 items-center justify-center gap-2 rounded-control bg-brand-strong px-4 text-xs font-semibold text-white transition-colors hover:bg-ink">
                            <x-fas-rotate-right class="size-[17px]" />
                            Coba lagi
                        </a>
                    </x-slot:actions>
                </x-empty-state>
            @elseif ($snapshot->state === DashboardState::LineMissing)
                <x-empty-state
                    icon="fas-industry"
                    title="Line produksi belum dikonfigurasi"
                    description="Konfigurasi pabrik belum tersedia. Siapkan line produksi terlebih dahulu agar dashboard dapat membaca data operasional."
                >
                    <x-slot:actions>
                        <a href="{{ route('features.show', 'konfigurasi-pabrik') }}" class="inline-flex h-11 items-center justify-center gap-2 rounded-control bg-brand-strong px-4 text-xs font-semibold text-white transition-colors hover:bg-ink">
                            <x-fas-industry class="size-[17px]" />
                            Buka Konfigurasi Pabrik
                        </a>
                    </x-slot:actions>
                </x-empty-state>
            @elseif ($snapshot->state === DashboardState::DatasetMissing)
                <x-empty-state
                    icon="fas-file-circle-plus"
                    title="Belum ada data permintaan"
                    description="Unggah data permintaan historis untuk mulai menghitung prediksi, target produksi, dan rekomendasi."
                >
                    <x-slot:steps>
                        <ol class="grid gap-3 sm:grid-cols-3">
                            @foreach ([
                                ['Unggah data permintaan', 'CSV berisi kolom date dan demand.'],
                                ['Latih forecasting', 'Model ARIMA-LSTM menghitung perkiraan permintaan.'],
                                ['Buat rencana produksi', 'Optimasi ANN-GA menyusun pekerja, mesin, biaya, dan waktu.'],
                            ] as $index => [$stepTitle, $stepDescription])
                                <li class="rounded-control border-[0.667px] border-line bg-canvas/60 p-4">
                                    <span class="grid size-7 place-items-center rounded-full bg-brand-strong font-display text-xs font-bold text-white">{{ $index + 1 }}</span>
                                    <p class="pt-3 text-xs font-bold leading-[17.4px] text-ink">{{ $stepTitle }}</p>
                                    <p class="pt-1 text-[11px] leading-[16px] text-muted">{{ $stepDescription }}</p>
                                </li>
                            @endforeach
                        </ol>
                    </x-slot:steps>

                    <x-slot:actions>
                        <a href="{{ route('features.show', 'data-permintaan') }}" class="inline-flex h-11 items-center justify-center gap-2 rounded-control bg-brand-strong px-4 text-xs font-semibold text-white transition-colors hover:bg-ink">
                            <x-fas-arrow-up-from-bracket class="size-[17px]" />
                            Unggah Data Permintaan
                        </a>
                    </x-slot:actions>
                </x-empty-state>
            @else
                <div class="space-y-6">
                    <div class="grid grid-cols-1 gap-6 sm:grid-cols-2 xl:grid-cols-4">
                        <x-kpi-card
                            title="Prediksi Permintaan"
                            icon="fas-chart-line"
                            :value="$snapshot->forecastValue()"
                            :hint="$snapshot->forecastHint()"
                        />

                        <x-kpi-card
                            title="Target Produksi"
                            icon="fas-bullseye"
                            :value="$snapshot->targetValue()"
                            :badge="$snapshot->targetBadge()"
                            :badge-icon="$targetBadgeIcon"
                        />

                        <x-kpi-card
                            title="Estimasi Biaya"
                            icon="fas-wallet"
                            :value="$snapshot->costValue()"
                            :hint="$snapshot->costHint()"
                        />

                        <x-kpi-card
                            title="Waktu Operasi"
                            icon="fas-clock"
                            :value="$snapshot->toperValue()"
                            :hint="$snapshot->toperHint()"
                        />
                    </div>

                    <x-trend-chart
                        :endpoint="$trendEndpoint"
                        :initial="$snapshot->trend ?? []"
                        :has-forecast="$snapshot->hasForecast()"
                    />

                    <x-recommendation-card :snapshot="$snapshot" />
                </div>
            @endif
        </div>
    </div>
</x-layouts.app>
