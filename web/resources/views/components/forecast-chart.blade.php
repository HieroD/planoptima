@props([
    'payload' => [],
    'title' => 'Perbandingan Model Forecasting',
    'subtitle' => 'Data aktual dan hasil prediksi ke depan.',
])

@php
    $hasData = ! empty($payload['labels'] ?? []);
@endphp

<section
    class="rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card"
    x-data='forecastChart({ payload: @json($payload) })'
>
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h2 class="font-display text-lg leading-[23.4px] tracking-[-0.25px] text-ink">{{ $title }}</h2>
            <p class="pt-1 text-xs leading-[17.4px] text-muted">{{ $subtitle }}</p>
        </div>

        <button
            type="button"
            @click="exportChart"
            class="inline-flex h-9 items-center justify-center gap-2 rounded-control border-[0.667px] border-line bg-surface px-3 text-xs font-semibold text-ink transition-colors hover:bg-canvas"
        >
            <x-fas-download class="size-[14px]" />
            Ekspor Grafik
        </button>
    </div>

    <div class="flex flex-wrap items-center justify-end gap-x-5 gap-y-2 pt-5 text-[10px] leading-[14.5px] text-muted">
        <span class="flex items-center gap-2"><span class="h-[3px] w-5 rounded-[3px] bg-ink"></span>Aktual</span>
        <span class="flex items-center gap-2"><span class="h-0 w-5 border-t-2 border-dashed" style="border-color: #35779f"></span>ARIMA</span>
        <span class="flex items-center gap-2"><span class="h-0 w-5 border-t-2 border-dashed" style="border-color: #8dbedc"></span>LSTM</span>
        <span class="flex items-center gap-2"><span class="h-[3px] w-5 rounded-[3px] bg-brand"></span>Ensemble</span>
        <span class="flex items-center gap-2"><span class="h-2 w-5 rounded-[3px] bg-line"></span>Rentang perkiraan</span>
    </div>

    <div class="relative mt-2 h-[240px] w-full sm:h-[260px]">
        @if ($hasData)
            <canvas x-ref="canvas" aria-label="Grafik permintaan aktual versus peramalan ARIMA, LSTM, dan ensemble" role="img"></canvas>
        @else
            <div class="grid h-full place-items-center rounded-control bg-canvas px-6 text-center">
                <p class="text-xs leading-[17.4px] text-muted">Belum ada data permintaan untuk ditampilkan.</p>
            </div>
        @endif
    </div>
</section>
