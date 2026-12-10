@php
    use Illuminate\Support\Carbon;

    $facilityName = config('planoptima.facility_name');
    $errorBag = session('errors')?->getBag('default');
    $spkErrors = $errorBag?->get('spk', []) ?? [];

    $fmtInt = fn ($value) => is_numeric($value) ? number_format((float) $value, 0, ',', '.') : '—';
    $fmtSignedInt = fn ($value) => is_numeric($value)
        ? ((float) $value >= 0 ? number_format((float) $value, 0, ',', '.') : '-'.number_format(abs((float) $value), 0, ',', '.'))
        : '—';
    $fmtDecimal = fn ($value) => is_numeric($value) ? number_format((float) $value, 1, ',', '.') : '—';
    $fmtCost = fn ($value) => is_numeric($value) ? 'Rp'.number_format((float) $value * 1000, 0, ',', '.') : '—';

    $badge = match ($feasible ?? null) {
        true => ['label' => 'LAYAK', 'tone' => 'success', 'icon' => 'fas-circle-check'],
        false => ['label' => 'TIDAK LAYAK', 'tone' => 'danger', 'icon' => 'fas-triangle-exclamation'],
        default => ['label' => 'MENUNGGU', 'tone' => 'neutral', 'icon' => 'fas-circle-info'],
    };

    $planLabel = $plan['name'] ?? null;
    $planDate = null;

    if (! empty($plan['created_at'] ?? null)) {
        try {
            $planDate = Carbon::parse($plan['created_at'])->locale('id')->translatedFormat('d M Y, H:i');
        } catch (\Throwable) {
            $planDate = null;
        }
    }

    $showAnnSmallPrint = is_numeric($plan['ann_predicted_yield'] ?? null)
        || is_numeric($plan['ann_predicted_toper'] ?? null)
        || ! empty($plan['fitness_history'] ?? []);
@endphp

<x-layouts.app title="Hasil Optimasi">
    <div class="mx-auto max-w-[1600px] px-4 pb-28 pt-6 sm:px-6 lg:px-8">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
            <div>
                <h1 class="font-display text-[28px] leading-[33.6px] tracking-[-0.7px] text-ink">Hasil Optimasi</h1>
                <p class="pt-1 text-sm leading-[20.3px] text-muted">
                    Komposisi pekerja, mesin, biaya, dan waktu untuk {{ $facilityName }}
                    @if ($planLabel)
                        — {{ $planLabel }}
                    @endif
                </p>
                @if ($planDate)
                    <p class="pt-1 text-xs leading-[17.4px] text-muted">Dibuat {{ $planDate }}</p>
                @endif
            </div>

            @if ($state === 'ready')
                <div class="flex flex-wrap items-center gap-3 print-hide">
                    <x-badge :tone="$badge['tone']" :icon="$badge['icon']">{{ $badge['label'] }}</x-badge>
                    <a
                        href="{{ route('hasil-optimasi.spk') }}"
                        class="inline-flex h-11 items-center justify-center gap-2 rounded-control border-[0.667px] border-transparent bg-brand-strong px-4 text-xs font-semibold text-white transition-colors hover:bg-ink"
                    >
                        <x-fas-print class="size-[17px]" />
                        Cetak SPK
                    </a>
                </div>
            @endif
        </div>

        <div class="pt-6">
            @if (! empty($spkErrors))
                <div class="mb-6 rounded-card border-[0.667px] border-danger/30 bg-danger-soft p-4 text-sm text-danger" role="alert">
                    <ul class="list-disc ps-5">
                        @foreach ($spkErrors as $message)
                            <li>{{ $message }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if ($state === 'unavailable')
                <x-empty-state
                    icon="fas-triangle-exclamation"
                    tone="danger"
                    title="Layanan simulasi tidak tersedia"
                    description="Hasil Optimasi membutuhkan layanan FastAPI di port 8010. Pastikan layanan berjalan, lalu coba lagi."
                >
                    <x-slot:actions>
                        <a href="{{ route('hasil-optimasi.index') }}" class="inline-flex h-11 items-center justify-center gap-2 rounded-control bg-brand-strong px-4 text-xs font-semibold text-white transition-colors hover:bg-ink">
                            <x-fas-rotate-right class="size-[17px]" />
                            Coba lagi
                        </a>
                    </x-slot:actions>
                </x-empty-state>
            @elseif ($state === 'empty')
                <x-empty-state
                    icon="fas-file-circle-plus"
                    title="Belum ada rencana optimasi"
                    description="Buat rencana produksi terlebih dahulu agar hasil optimasi dapat ditampilkan di sini."
                >
                    <x-slot:actions>
                        <a href="{{ route('rencana-produksi.index') }}" class="inline-flex h-11 items-center justify-center gap-2 rounded-control bg-brand-strong px-4 text-xs font-semibold text-white transition-colors hover:bg-ink">
                            <x-fas-clipboard-list class="size-[17px]" />
                            Buat Rencana Produksi
                        </a>
                    </x-slot:actions>
                </x-empty-state>
            @else
                <div class="space-y-6">
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-5">
                        @foreach ([
                            'Target order' => $fmtInt($plan['target_yield'] ?? null).' unit',
                            'Estimasi output' => $fmtInt($plan['result_yield'] ?? null).' unit',
                            'Selisih (gap)' => $fmtSignedInt($plan['gap'] ?? null).' unit',
                            'Durasi shift' => is_numeric($plan['toper'] ?? null) ? $fmtDecimal($plan['toper']).' jam' : '—',
                            'Total biaya' => $fmtCost($plan['cost'] ?? null),
                        ] as $label => $value)
                            <div class="rounded-control bg-surface p-4 shadow-card">
                                <p class="text-[11px] leading-[15.95px] text-muted">{{ $label }}</p>
                                <p class="pt-1 font-display text-[15px] font-semibold leading-5 {{ $value === '—' ? 'text-muted' : 'text-ink' }}">{{ $value }}</p>
                            </div>
                        @endforeach
                    </div>

                    <p class="text-sm text-muted">
                        <strong class="font-bold text-ink">{{ $fmtInt($plan['Lact'] ?? null) }} pekerja · {{ $fmtInt($plan['Mact'] ?? null) }} mesin</strong>
                    </p>

                    <x-staffing-chart :payload="$staffingChartPayload" />

                    <section class="rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card" aria-label="Evaluasi batasan">
                        <h2 class="font-display text-lg font-bold text-ink">Evaluasi batasan</h2>
                        <p class="pt-1 text-sm text-muted">Pemeriksaan yang dapat dihitung dari rencana dan konfigurasi lini.</p>

                        @if (! empty($checks))
                            <ul class="grid gap-2 pt-4 text-sm sm:grid-cols-2">
                                @foreach ($checks as $check)
                                    <li class="flex items-start gap-2 rounded-control bg-canvas/60 p-3">
                                        @if (($check['available'] ?? false) === false)
                                            <span class="pt-0.5 text-muted"><x-fas-circle-info class="size-[15px]" /></span>
                                        @elseif ($check['passed'])
                                            <span class="pt-0.5 text-success"><x-fas-circle-check class="size-[15px]" /></span>
                                        @else
                                            <span class="pt-0.5 text-danger"><x-fas-triangle-exclamation class="size-[15px]" /></span>
                                        @endif
                                        <span>
                                            <span class="block font-semibold text-ink">{{ $check['label'] }}</span>
                                            <span class="block pt-0.5 text-muted">{{ $check['detail'] }}</span>
                                        </span>
                                    </li>
                                @endforeach
                            </ul>
                        @else
                            <p class="pt-4 text-sm text-muted">Tidak tersedia — pemeriksaan batasan belum dapat dihitung.</p>
                        @endif

                        @if (collect($stations)->contains(fn ($station) => ($station['boundsAvailable'] ?? false) === false))
                            <p class="pt-3 text-xs leading-[17.4px] text-muted">Batas stasiun: Tidak tersedia untuk sebagian stasiun.</p>
                        @endif
                    </section>

                    @if ($showAnnSmallPrint)
                        <p class="text-xs leading-[17.4px] text-muted">
                            Prediksi ANN:
                            {{ is_numeric($plan['ann_predicted_yield'] ?? null) ? $fmtDecimal($plan['ann_predicted_yield']).' unit' : '—' }}
                            ·
                            {{ is_numeric($plan['ann_predicted_toper'] ?? null) ? $fmtDecimal($plan['ann_predicted_toper']).' jam' : '—' }}
                            @if (! empty($plan['fitness_history'] ?? []))
                                · {{ count($plan['fitness_history']) }} iterasi fitness
                            @endif
                        </p>
                    @endif
                </div>
            @endif
        </div>
    </div>
</x-layouts.app>
