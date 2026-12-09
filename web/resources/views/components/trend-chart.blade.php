@props([
    'endpoint',
    'initial' => [],
    'hasForecast' => false,
])

@php
    $hasData = ! empty($initial['dates'] ?? []);
@endphp

<section
    class="rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card"
    x-data='trendChart({ endpoint: @json($endpoint), initial: @json($initial) })'
>
    <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
        <div>
            <h2 class="font-display text-lg leading-[23.4px] tracking-[-0.25px] text-ink">Tren Permintaan &amp; Prediksi</h2>
            <p class="pt-1 text-xs leading-[17.4px] text-muted">Permintaan aktual dan perkiraan mingguan.</p>
        </div>

        <div class="flex items-center rounded-[8px] bg-canvas p-[3px]" role="group" aria-label="Rentang waktu tren">
            <button
                type="button"
                class="h-[24.5px] rounded-[6px] px-3 text-[10px] leading-[14.5px] transition-colors"
                :class="weeks === 12 ? 'bg-surface text-brand-strong shadow-toggle' : 'text-muted hover:text-ink'"
                :aria-pressed="weeks === 12"
                @click="setWeeks(12)"
            >
                12 Minggu
            </button>
            <button
                type="button"
                class="h-[24.5px] rounded-[6px] px-3 text-[10px] leading-[14.5px] transition-colors"
                :class="weeks === 24 ? 'bg-surface text-brand-strong shadow-toggle' : 'text-muted hover:text-ink'"
                :aria-pressed="weeks === 24"
                @click="setWeeks(24)"
            >
                24 Minggu
            </button>
        </div>
    </div>

    <div class="flex flex-wrap items-center justify-end gap-x-5 gap-y-2 pt-5 text-[10px] leading-[14.5px] text-muted">
        <span class="flex items-center gap-2"><span class="h-[3px] w-5 rounded-[3px] bg-ink"></span>Aktual</span>
        <span class="flex items-center gap-2"><span class="h-[3px] w-5 rounded-[3px] bg-brand"></span>Perkiraan</span>
        <span class="flex items-center gap-2"><span class="h-2 w-5 rounded-[3px] bg-line"></span>Rentang perkiraan</span>
    </div>

    @if (! $hasForecast)
        <div class="mt-4 flex flex-col gap-2 rounded-control bg-canvas px-4 py-3 text-xs leading-[17.4px] text-muted sm:flex-row sm:items-center sm:justify-between">
            <span>Forecast belum dilatih. Grafik menampilkan permintaan aktual saja.</span>
            <a href="{{ route('features.show', 'demand-forecasting') }}" class="font-semibold text-brand-strong underline-offset-2 hover:underline">
                Latih forecasting
            </a>
        </div>
    @endif

    <div class="relative mt-2 h-[240px] w-full sm:h-[260px]">
        <div x-show="loading" x-cloak class="absolute inset-0 z-10 grid place-items-center rounded-control bg-surface/70 backdrop-blur-[1px]">
            <span class="flex items-center gap-2 text-xs font-medium text-muted">
                <span class="size-4 animate-spin rounded-full border-2 border-line border-t-brand-strong"></span>
                Memuat tren…
            </span>
        </div>

        <div x-show="error" x-cloak class="absolute inset-0 z-10 grid place-items-center rounded-control bg-surface/90 px-6 text-center">
            <p class="text-xs leading-[17.4px] text-danger" x-text="error"></p>
        </div>

        @if ($hasData)
            <canvas x-ref="canvas" aria-label="Grafik tren permintaan aktual dan perkiraan" role="img"></canvas>
        @else
            <div class="grid h-full place-items-center rounded-control bg-canvas px-6 text-center">
                <p class="text-xs leading-[17.4px] text-muted">Belum ada data permintaan untuk ditampilkan.</p>
            </div>
        @endif
    </div>
</section>
