@props([
    'stations' => [],
    'totalWorkers' => null,
    'totalMachines' => null,
])

@php
    $fmtCount = fn ($value, string $unit) => is_numeric($value) ? number_format((float) $value, 0, ',', '.').' '.$unit : '—';
    $fmtRange = function ($min, $max): ?string {
        if ($min === null || $max === null) {
            return null;
        }

        return 'batas '.number_format((float) $min, 0, ',', '.').'–'.number_format((float) $max, 0, ',', '.');
    };

    $sumWorkers = collect($stations)->sum(fn ($station) => is_numeric($station['xl'] ?? null) ? (int) $station['xl'] : 0);
    $sumMachines = collect($stations)->sum(fn ($station) => is_numeric($station['xm'] ?? null) ? (int) $station['xm'] : 0);
    $displayWorkers = is_numeric($totalWorkers) ? (int) $totalWorkers : (count($stations) > 0 ? $sumWorkers : null);
    $displayMachines = is_numeric($totalMachines) ? (int) $totalMachines : (count($stations) > 0 ? $sumMachines : null);
@endphp

<section class="rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card" aria-label="Konfigurasi sumber daya optimal">
    <div>
        <h2 class="font-display text-lg leading-[23.4px] tracking-[-0.25px] text-ink">Konfigurasi Sumber Daya Optimal</h2>
        <p class="pt-1 text-xs leading-[17.4px] text-muted">Rekomendasi alokasi per stasiun kerja.</p>
    </div>

    @if (! empty($stations))
        <div class="overflow-x-auto pt-5">
            <table class="w-full min-w-[560px] border-collapse text-left">
                <thead>
                    <tr class="bg-canvas">
                        <th scope="col" class="px-[18px] py-[11px] text-[9px] font-bold uppercase leading-[13.05px] tracking-[0.4px] text-muted">Stasiun Kerja</th>
                        <th scope="col" class="px-[18px] py-[11px] text-[9px] font-bold uppercase leading-[13.05px] tracking-[0.4px] text-muted">Pekerja</th>
                        <th scope="col" class="px-[18px] py-[11px] text-[9px] font-bold uppercase leading-[13.05px] tracking-[0.4px] text-muted">Mesin</th>
                        <th scope="col" class="px-[18px] py-[11px] text-[9px] font-bold uppercase leading-[13.05px] tracking-[0.4px] text-muted">Status</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($stations as $station)
                        @php
                            $boundsAvailable = ($station['boundsAvailable'] ?? false) === true;
                            $xlViolation = $station['xlViolation'] ?? null;
                            $xmViolation = $station['xmViolation'] ?? null;
                            $violated = $boundsAvailable && ($xlViolation !== null || $xmViolation !== null);
                        @endphp
                        <tr class="border-b-[0.667px] border-line {{ $violated ? 'bg-warning-soft/60' : '' }}">
                            <th scope="row" class="px-[18px] py-3 text-[11px] font-bold leading-[15.95px] text-ink">{{ $station['label'] ?? '—' }}</th>
                            <td class="px-[18px] py-3 align-top text-[11px] leading-[15.95px] text-ink">
                                {{ $fmtCount($station['xl'] ?? null, 'orang') }}
                                @if ($boundsAvailable && ($range = $fmtRange($station['Lmin'] ?? null, $station['Lmax'] ?? null)))
                                    <span class="block text-[10px] leading-[14.5px] text-muted">{{ $range }}</span>
                                @endif
                            </td>
                            <td class="px-[18px] py-3 align-top text-[11px] leading-[15.95px] text-ink">
                                {{ $fmtCount($station['xm'] ?? null, 'unit') }}
                                @if ($boundsAvailable && ($range = $fmtRange($station['Mmin'] ?? null, $station['Mmax'] ?? null)))
                                    <span class="block text-[10px] leading-[14.5px] text-muted">{{ $range }}</span>
                                @endif
                            </td>
                            <td class="px-[18px] py-3 align-top">
                                @if (! $boundsAvailable)
                                    <span class="text-[11px] leading-[15.95px] text-muted">Tidak tersedia</span>
                                @elseif ($violated)
                                    <x-badge tone="danger" icon="fas-triangle-exclamation">
                                        @if ($xlViolation)
                                            Pekerja {{ $xlViolation }}
                                        @endif
                                        @if ($xlViolation && $xmViolation)
                                            ·
                                        @endif
                                        @if ($xmViolation)
                                            Mesin {{ $xmViolation }}
                                        @endif
                                    </x-badge>
                                @else
                                    <x-badge tone="success" icon="fas-circle-check">Optimal</x-badge>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr class="bg-canvas">
                        <th scope="row" class="px-[18px] py-3 text-[11px] font-bold uppercase leading-[15.95px] tracking-[0.4px] text-ink">Total</th>
                        <td class="px-[18px] py-3 text-[11px] font-bold leading-[15.95px] text-ink">{{ $fmtCount($displayWorkers, 'pekerja') }}</td>
                        <td class="px-[18px] py-3 text-[11px] font-bold leading-[15.95px] text-ink">{{ $fmtCount($displayMachines, 'mesin') }}</td>
                        <td class="px-[18px] py-3"></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    @else
        <div class="mt-5 grid place-items-center rounded-control bg-canvas px-6 py-10 text-center">
            <p class="text-xs leading-[17.4px] text-muted">Belum ada data staffing untuk ditampilkan.</p>
        </div>
    @endif
</section>
