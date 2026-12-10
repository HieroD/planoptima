@props([
    'payload' => [],
])

@php
    $hasData = ! empty($payload['labels'] ?? []);
@endphp

<section
    class="rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card"
    x-data='staffingChart({ payload: @json($payload) })'
>
    <div>
        <h2 class="font-display text-lg leading-[23.4px] tracking-[-0.25px] text-ink">Distribusi Pekerja dan Mesin</h2>
        <p class="pt-1 text-xs leading-[17.4px] text-muted">Jumlah pekerja dan mesin per stasiun produksi.</p>
    </div>

    <div class="flex flex-wrap items-center justify-end gap-x-5 gap-y-2 pt-5 text-[10px] leading-[14.5px] text-muted">
        <span class="flex items-center gap-2"><span class="h-[3px] w-5 rounded-[3px] bg-brand"></span>Pekerja</span>
        <span class="flex items-center gap-2"><span class="h-[3px] w-5 rounded-[3px]" style="background-color: #35779f"></span>Mesin</span>
    </div>

    <div class="relative mt-2 h-[240px] w-full sm:h-[260px]">
        @if ($hasData)
            <canvas x-ref="canvas" aria-label="Grafik distribusi pekerja dan mesin per stasiun" role="img"></canvas>
        @else
            <div class="grid h-full place-items-center rounded-control bg-canvas px-6 text-center">
                <p class="text-xs leading-[17.4px] text-muted">Belum ada data staffing untuk ditampilkan.</p>
            </div>
        @endif
    </div>
</section>
