@props(['snapshot'])

@php
    $plan = $snapshot->plan;
    $badge = $snapshot->planBadge();
    $badgeIcon = match ($badge['tone']) {
        'success' => 'fas-circle-check',
        'danger' => 'fas-triangle-exclamation',
        default => 'fas-circle-info',
    };
@endphp

<section class="rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card print-card">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div>
            <h2 class="font-display text-lg leading-[23.4px] tracking-[-0.25px] text-ink">Rekomendasi Produksi Terakhir</h2>
            <p class="pt-1 text-xs leading-[17.4px] text-muted">
                @if ($plan)
                    Dibuat {{ $snapshot->planDate() }}
                @else
                    Belum ada rekomendasi produksi
                @endif
            </p>
        </div>

        <x-badge :tone="$badge['tone']" :icon="$badgeIcon">{{ $badge['label'] }}</x-badge>
    </div>

    <div class="mt-6 grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
        @foreach ([
            'Target order' => $plan ? $snapshot->planTargetValue().' unit' : '—',
            'Estimasi output' => $plan ? $snapshot->planOutputValue().' unit' : '—',
            'Durasi shift' => $plan && isset($plan['toper']) ? $snapshot->toperValue() : '—',
            'Total biaya' => $plan ? $snapshot->costValue() : '—',
        ] as $label => $value)
            <div class="rounded-control bg-canvas p-3">
                <p class="text-[10px] leading-[14.5px] text-muted">{{ $label }}</p>
                <p class="pt-1 font-display text-[13px] font-semibold leading-5 {{ $value === '—' ? 'text-muted' : 'text-ink' }}">{{ $value }}</p>
            </div>
        @endforeach
    </div>

    @if (! $plan)
        <p class="mt-4 rounded-control border border-dashed border-line px-4 py-3 text-xs leading-[17.4px] text-muted">
            Buat rencana produksi setelah data permintaan dan forecasting siap. Rekomendasi akan muncul di sini.
        </p>
    @endif

    <div class="mt-4 flex flex-col gap-3 border-t-[0.667px] border-line pt-4 sm:flex-row sm:items-center sm:justify-between">
        <div class="flex items-center gap-6 text-[11px] leading-[15.95px] text-muted">
            <span class="flex items-center gap-1.5">
                <x-fas-users class="size-[19px]" />
                <strong class="font-bold">{{ $plan ? $snapshot->workersCount() : '—' }}</strong>
                <span>pekerja</span>
            </span>
            <span class="flex items-center gap-1.5">
                <x-fas-gears class="size-[19px]" />
                <strong class="font-bold">{{ $plan ? $snapshot->machinesCount() : '—' }}</strong>
                <span>mesin</span>
            </span>
        </div>

        <div class="flex flex-col gap-2 sm:flex-row">
            @if ($plan)
                <button
                    type="button"
                    onclick="window.print()"
                    class="inline-flex h-11 items-center justify-center gap-2 rounded-control border-[0.667px] border-line bg-surface px-4 text-xs font-semibold text-ink transition-colors hover:bg-canvas print-hide"
                >
                    <x-fas-print class="size-[17px]" />
                    Cetak SPK
                </button>
            @else
                <button
                    type="button"
                    disabled
                    title="Cetak SPK tersedia setelah rencana dibuat"
                    class="inline-flex h-11 cursor-not-allowed items-center justify-center gap-2 rounded-control border-[0.667px] border-line bg-surface px-4 text-xs font-semibold text-muted opacity-70"
                >
                    <x-fas-print class="size-[17px]" />
                    Cetak SPK
                </button>
            @endif

            <a
                href="{{ route('features.show', 'hasil-optimasi') }}"
                class="inline-flex h-11 items-center justify-center rounded-control border-[0.667px] border-transparent bg-brand-strong px-4 text-xs font-semibold text-white transition-colors hover:bg-ink"
            >
                {{ $plan ? 'Lihat Detail Optimasi' : 'Buat Rencana Produksi' }}
            </a>
        </div>
    </div>
</section>
