@props([
    'payload' => [],
])

@php
    $hasData = ! empty($payload['labels'] ?? []);
@endphp

<section
    class="rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card"
    x-data='forecastChart({ payload: @json($payload) })'
>
    <div>
        <h2 class="font-display text-lg leading-[23.4px] tracking-[-0.25px] text-ink">Aktual vs Peramalan</h2>
        <p class="pt-1 text-xs leading-[17.4px] text-muted">Permintaan aktual dibandingkan peramalan ARIMA, LSTM, dan ensemble.</p>
    </div>

    <div class="flex flex-wrap items-center justify-end gap-x-5 gap-y-2 pt-5 text-[10px] leading-[14.5px] text-muted">
        <span class="flex items-center gap-2"><span class="h-[3px] w-5 rounded-[3px] bg-ink"></span>Aktual</span>
        <span class="flex items-center gap-2"><span class="h-[3px] w-5 rounded-[3px]" style="background-color: #35779f"></span>ARIMA</span>
        <span class="flex items-center gap-2"><span class="h-[3px] w-5 rounded-[3px]" style="background-color: #8dbedc"></span>LSTM</span>
        <span class="flex items-center gap-2"><span class="h-[3px] w-5 rounded-[3px] bg-brand"></span>Ensemble</span>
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
