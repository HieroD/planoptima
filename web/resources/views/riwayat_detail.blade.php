@php
    $facilityName = config('planoptima.facility_name');

    $fmtInt = fn ($value) => is_numeric($value) ? number_format((float) $value, 0, ',', '.') : '—';
    $fmtSignedInt = fn ($value) => is_numeric($value)
        ? ((float) $value >= 0 ? number_format((float) $value, 0, ',', '.') : '-'.number_format(abs((float) $value), 0, ',', '.'))
        : '—';
    $fmtDecimal = fn ($value) => is_numeric($value) ? number_format((float) $value, 1, ',', '.') : '—';
    $fmtCost = fn ($value) => is_numeric($value) ? 'Rp'.number_format((float) $value * 1000, 0, ',', '.') : '—';

    $xl = is_array($plan->xl) ? array_values($plan->xl) : [];
    $xm = is_array($plan->xm) ? array_values($plan->xm) : [];
    $stationCount = max(count($xl), count($xm));
@endphp

<x-layouts.app title="Detail Riwayat">
    <div class="mx-auto max-w-[1600px] px-4 pb-28 pt-6 sm:px-6 lg:px-8">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
            <div>
                <h1 class="font-display text-[28px] leading-[33.6px] tracking-[-0.7px] text-ink">{{ $plan->name ?? '—' }}</h1>
                <p class="pt-1 text-sm leading-[20.3px] text-muted">
                    Detail rencana produksi {{ $facilityName }}
                    @if ($plan->created_at)
                        {{ $plan->created_at->locale('id')->translatedFormat('d M Y H:i') }}
                    @endif
                </p>
                <p class="pt-1 text-sm leading-[20.3px] text-muted">Dibuat oleh {{ $plan->creator?->name ?? '—' }}</p>
            </div>

            <div class="flex flex-wrap items-center gap-3">
                <x-badge :tone="$plan->target_source->value === 'forecast' ? 'info' : 'warning'">{{ $plan->target_source->figmaLabel() }}</x-badge>
                <x-badge :tone="$plan->status->tone()">{{ $plan->status->figmaLabel() }}</x-badge>
                <a href="{{ route('riwayat-perencanaan.index') }}" class="inline-flex h-11 items-center justify-center gap-2 rounded-control border-[0.667px] border-line bg-canvas px-4 text-xs font-semibold text-ink transition-colors hover:bg-surface">
                    <x-fas-arrow-left class="size-[17px]" />
                    Kembali ke Riwayat
                </a>
            </div>
        </div>

        <div class="space-y-6 pt-6">
            @if ($plan->target_source->value === 'manual' && filled($plan->manual_reason))
                <section class="rounded-card border-[0.667px] border-warning/30 bg-warning-soft p-6 shadow-card" aria-label="Alasan manual">
                    <h2 class="font-display text-lg font-bold text-ink">Alasan manual</h2>
                    <p class="pt-2 text-sm leading-6 text-muted">{{ $plan->manual_reason }}</p>
                </section>
            @endif

            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-5">
                @foreach ([
                    'Target order' => $fmtInt($plan->target_yield).' unit',
                    'Estimasi output' => $fmtInt($plan->result_yield).' unit',
                    'Selisih (gap)' => $fmtSignedInt($plan->gap).' unit',
                    'Durasi shift' => is_numeric($plan->toper) ? $fmtDecimal($plan->toper).' jam' : '—',
                    'Total biaya' => $fmtCost($plan->cost),
                ] as $label => $value)
                    <div class="rounded-control bg-surface p-4 shadow-card">
                        <p class="text-[11px] leading-[15.95px] text-muted">{{ $label }}</p>
                        <p class="pt-1 font-display text-[15px] font-semibold leading-5 {{ $value === '—' ? 'text-muted' : 'text-ink' }}">{{ $value }}</p>
                    </div>
                @endforeach
            </div>

            <section class="rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card" aria-label="Input optimasi">
                <h2 class="font-display text-lg font-bold text-ink">Input optimasi</h2>
                <dl class="grid gap-3 pt-4 text-sm sm:grid-cols-2 lg:grid-cols-4">
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-muted">Buffer stock (S)</dt>
                        <dd class="pt-1 font-semibold text-ink">{{ $fmtInt($plan->S) }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-muted">Inventori (I)</dt>
                        <dd class="pt-1 font-semibold text-ink">{{ $fmtInt($plan->I) }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-muted">Ukuran batch</dt>
                        <dd class="pt-1 font-semibold text-ink">{{ $fmtInt($plan->batch) }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-muted">Alpha</dt>
                        <dd class="pt-1 font-semibold text-ink">{{ is_numeric($plan->alpha) ? number_format((float) $plan->alpha, 2, ',', '.') : '—' }}</dd>
                    </div>
                </dl>
            </section>

            <section class="rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card" aria-label="Komposisi stasiun">
                <h2 class="font-display text-lg font-bold text-ink">Komposisi stasiun</h2>
                <p class="pt-1 text-sm text-muted"><strong class="font-bold text-ink">{{ $fmtInt($plan->Lact) }} pekerja · {{ $fmtInt($plan->Mact) }} mesin</strong></p>

                @if ($stationCount > 0)
                    <div class="overflow-x-auto pt-4">
                        <table class="w-full text-left text-sm">
                            <caption class="sr-only">Pekerja dan mesin per stasiun</caption>
                            <thead>
                                <tr class="border-b-[0.667px] border-line text-muted">
                                    <th scope="col" class="py-2 pe-4 font-semibold">Stasiun</th>
                                    <th scope="col" class="py-2 pe-4 font-semibold">Pekerja (xl)</th>
                                    <th scope="col" class="py-2 font-semibold">Mesin (xm)</th>
                                </tr>
                            </thead>
                            <tbody>
                                @for ($index = 0; $index < $stationCount; $index++)
                                    <tr class="border-b-[0.667px] border-line/60">
                                        <th scope="row" class="py-2 pe-4 font-medium text-ink">P{{ $index + 1 }}</th>
                                        <td class="py-2 pe-4 text-muted">{{ isset($xl[$index]) ? $xl[$index] : '—' }}</td>
                                        <td class="py-2 text-muted">{{ isset($xm[$index]) ? $xm[$index] : '—' }}</td>
                                    </tr>
                                @endfor
                            </tbody>
                        </table>
                    </div>
                @else
                    <p class="pt-4 text-sm text-muted">Tidak tersedia - komposisi stasiun belum tersimpan untuk rencana ini.</p>
                @endif
            </section>
        </div>
    </div>
</x-layouts.app>
