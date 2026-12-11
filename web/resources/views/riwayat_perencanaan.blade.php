@php
    $fmtInt = fn ($value) => is_numeric($value) ? number_format((float) $value, 0, ',', '.') : '—';
    $fmtCost = fn ($value) => is_numeric($value) ? 'Rp'.number_format((float) $value * 1000, 0, ',', '.') : '—';
    $fmtDate = fn ($plan) => $plan->created_at?->locale('id')->translatedFormat('d M Y') ?? '—';
    $scenarioId = fn ($plan) => 'OPT-'.($plan->created_at?->format('ymd') ?? '000000').'-'.str_pad((string) $plan->id, 4, '0', STR_PAD_LEFT);
    $statusTone = fn ($plan) => match ($plan->status->value) {
        'layak' => 'success',
        'tidak_layak' => 'danger',
        default => 'neutral',
    };
    $sourceTone = fn ($plan) => $plan->target_source->value === 'forecast' ? 'info' : 'warning';

    $tabUrl = fn (string $status) => route('riwayat-perencanaan.index', array_filter([
        'q' => $filters['q'] !== '' ? $filters['q'] : null,
        'target_source' => $filters['target_source'] !== '' ? $filters['target_source'] : null,
        'date_from' => $filters['date_from'] !== '' ? $filters['date_from'] : null,
        'date_to' => $filters['date_to'] !== '' ? $filters['date_to'] : null,
        'status' => $status !== '' ? $status : null,
    ]));

    $parsePeriodDate = function (string $value) {
        try {
            $date = \Illuminate\Support\Carbon::createFromFormat('Y-m-d', $value);

            return $date && $date->format('Y-m-d') === $value ? $date : null;
        } catch (\Throwable) {
            return null;
        }
    };

    $periodLabel = 'Semua tanggal';
    if ($filters['date_from'] !== '' && $filters['date_to'] !== '') {
        $from = $parsePeriodDate($filters['date_from']);
        $to = $parsePeriodDate($filters['date_to']);
        $periodLabel = ($from && $to)
            ? $from->locale('id')->translatedFormat('d M').' – '.$to->locale('id')->translatedFormat('d M Y')
            : 'Rentang tanggal tidak valid';
    } elseif ($filters['date_from'] !== '') {
        $from = $parsePeriodDate($filters['date_from']);
        $periodLabel = $from ? '≥ '.$from->locale('id')->translatedFormat('d M Y') : 'Rentang tanggal tidak valid';
    } elseif ($filters['date_to'] !== '') {
        $to = $parsePeriodDate($filters['date_to']);
        $periodLabel = $to ? '≤ '.$to->locale('id')->translatedFormat('d M Y') : 'Rentang tanggal tidak valid';
    }

    $plansJson = $plans->getCollection()->map(fn ($plan) => [
        'id' => $plan->id,
        'name' => $plan->name ?? '—',
        'scenario_id' => $scenarioId($plan),
        'date' => $fmtDate($plan),
        'status_label' => $plan->status->figmaLabel(),
        'status_tone' => $statusTone($plan),
        'source_label' => $plan->target_source->figmaLabel(),
        'target' => $fmtInt($plan->target_yield).' unit',
        'output' => $fmtInt($plan->result_yield).' unit',
        'cost' => $fmtCost($plan->cost),
        'spk_url' => route('hasil-optimasi.spk.show', $plan),
        'result_url' => route('hasil-optimasi.show', $plan),
    ])->values()->all();
@endphp

<x-layouts.app title="Riwayat Perencanaan">
    <div class="mx-auto max-w-[1600px] px-4 pb-28 pt-6 sm:px-6 lg:px-8" x-data="{ selectedId: {{ (int) ($plans->first()?->id ?? 0) }}, plans: @js($plansJson) }">
        <div>
            <h1 class="font-display text-[28px] leading-[33.6px] tracking-[-0.7px] text-ink">Riwayat Perencanaan</h1>
            <p class="pt-1 text-sm leading-[20.3px] text-muted">Telusuri dan bandingkan seluruh skenario produksi.</p>
        </div>

        <div class="grid gap-3 pt-6 sm:grid-cols-2 xl:grid-cols-3">
            <x-kpi-card
                title="Rata-rata Pemenuhan Target"
                icon="fas-bullseye"
                :value="$kpiAvgFulfillment !== null ? number_format($kpiAvgFulfillment, 1, ',', '.').'%' : '—'"
                hint="unit tercapai dari target"
            />
            <x-kpi-card
                title="Efisiensi Biaya per Unit"
                icon="fas-receipt"
                :value="$kpiCostPerUnit !== null ? 'Rp'.number_format($kpiCostPerUnit, 0, ',', '.') : '—'"
                hint="per unit hasil"
            />
            <x-kpi-card
                title="Total Volume Terencana"
                icon="fas-arrow-trend-up"
                :value="$kpiTotalVolume !== null ? number_format($kpiTotalVolume, 0, ',', '.') : '—'"
                :hint="'unit · '.$statusCounts['all'].' skenario'"
            />
        </div>

        <div class="pt-6">
            <section class="rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card" aria-label="Daftar riwayat perencanaan">
                <div class="flex flex-wrap items-center gap-3">
                    <nav class="flex flex-wrap items-center gap-1" aria-label="Filter status">
                        @foreach ([
                            '' => ['Semua', $statusCounts['all']],
                            'layak' => ['Feasible', $statusCounts['layak']],
                            'tidak_layak' => ['Infeasible', $statusCounts['tidak_layak']],
                            'pending' => ['Draft', $statusCounts['pending']],
                        ] as $value => [$label, $count])
                            <a href="{{ $tabUrl($value) }}"
                               @class([
                                   'inline-flex items-center gap-1.5 rounded-control px-3 py-1.5 text-xs font-semibold transition-colors',
                                   'bg-brand-soft text-brand-strong' => $filters['status'] === $value,
                                   'text-muted hover:bg-canvas hover:text-ink' => $filters['status'] !== $value,
                               ])
                               @if ($filters['status'] === $value) aria-current="true" @endif>
                                {{ $label }}
                                <span class="text-[10px] leading-none {{ $filters['status'] === $value ? 'text-brand-strong' : 'text-muted' }}">{{ $count }}</span>
                            </a>
                        @endforeach
                    </nav>

                    <form method="GET" action="{{ route('riwayat-perencanaan.index') }}" class="ms-auto flex flex-wrap items-center gap-2">
                        <input type="hidden" name="status" value="{{ $filters['status'] }}">
                        <input type="hidden" name="target_source" value="{{ $filters['target_source'] }}">
                        <label class="relative block">
                            <span class="sr-only">Cari skenario atau ID</span>
                            <x-fas-magnifying-glass class="pointer-events-none absolute left-3 top-1/2 size-[17px] -translate-y-1/2 text-muted" />
                            <input
                                type="search"
                                name="q"
                                value="{{ $filters['q'] }}"
                                placeholder="Cari skenario atau ID..."
                                class="w-56 rounded-control border-[0.667px] border-line bg-canvas py-2 pe-3 ps-9 text-xs text-ink"
                            >
                        </label>
                        <label class="relative block">
                            <span class="sr-only">Dari tanggal</span>
                            <x-fas-calendar-days class="pointer-events-none absolute left-3 top-1/2 size-[17px] -translate-y-1/2 text-muted" />
                            <input
                                id="history-from"
                                type="date"
                                name="date_from"
                                value="{{ $filters['date_from'] }}"
                                class="w-44 rounded-control border-[0.667px] border-line bg-canvas py-2 pe-3 ps-9 text-xs text-ink"
                            >
                        </label>
                        <label class="relative block">
                            <span class="sr-only">Sampai tanggal</span>
                            <input
                                id="history-to"
                                type="date"
                                name="date_to"
                                value="{{ $filters['date_to'] }}"
                                class="w-44 rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-xs text-ink"
                            >
                        </label>
                        <label class="relative block">
                            <span class="sr-only">Sumber target</span>
                            <x-fas-filter class="pointer-events-none absolute left-3 top-1/2 size-[17px] -translate-y-1/2 text-muted" />
                            <select
                                id="history-source"
                                name="target_source"
                                class="cursor-pointer appearance-none rounded-control border-[0.667px] border-line bg-canvas py-2 pe-8 ps-9 text-xs font-semibold text-ink"
                            >
                                <option value="">Semua sumber</option>
                                @foreach ($sourceOptions as $option)
                                    <option value="{{ $option->value }}" @selected($filters['target_source'] === $option->value)>{{ $option->figmaLabel() }}</option>
                                @endforeach
                            </select>
                        </label>
                        <button type="submit" class="inline-flex h-9 items-center justify-center rounded-control bg-brand-strong px-4 text-xs font-semibold text-white transition-colors hover:bg-ink">Terapkan</button>
                        @if ($hasFilters)
                            <a href="{{ route('riwayat-perencanaan.index') }}" class="inline-flex h-9 items-center justify-center rounded-control border-[0.667px] border-line bg-canvas px-4 text-xs font-semibold text-ink transition-colors hover:bg-surface">Reset filter</a>
                        @endif
                    </form>
                </div>
                <p class="pt-2 text-[11px] leading-[15.95px] text-muted">Periode: {{ $periodLabel }}</p>

                @if ($plans->isEmpty())
                    <div class="pt-6">
                        @if ($isEmptyDb)
                            <x-empty-state
                                icon="fas-clock-rotate-left"
                                title="Belum ada riwayat"
                                description="Belum ada rencana produksi yang tersimpan. Buat rencana pertama agar muncul di sini."
                            >
                                <x-slot:actions>
                                    <a href="{{ route('rencana-produksi.index') }}" class="inline-flex h-11 items-center justify-center gap-2 rounded-control bg-brand-strong px-4 text-xs font-semibold text-white transition-colors hover:bg-ink">
                                        <x-fas-clipboard-list class="size-[17px]" />
                                        Buat rencana pertama
                                    </a>
                                </x-slot:actions>
                            </x-empty-state>
                        @else
                            <x-empty-state
                                icon="fas-magnifying-glass"
                                title="Tidak ada riwayat yang cocok dengan filter"
                                description="Coba ubah kata kunci atau rentang tanggal, atau reset filter untuk melihat semua riwayat."
                            >
                                <x-slot:actions>
                                    <a href="{{ route('riwayat-perencanaan.index') }}" class="inline-flex h-11 items-center justify-center gap-2 rounded-control bg-brand-strong px-4 text-xs font-semibold text-white transition-colors hover:bg-ink">
                                        <x-fas-rotate-right class="size-[17px]" />
                                        Reset filter
                                    </a>
                                </x-slot:actions>
                            </x-empty-state>
                        @endif
                    </div>
                @else
                    <div class="overflow-x-auto pt-4">
                        <table class="w-full text-left text-sm">
                            <caption class="sr-only">Riwayat perencanaan produksi</caption>
                            <thead>
                                <tr class="bg-canvas text-muted">
                                    <th scope="col" class="px-3 py-2.5 text-[11px] font-semibold uppercase tracking-wide">Tanggal</th>
                                    <th scope="col" class="px-3 py-2.5 text-[11px] font-semibold uppercase tracking-wide">Nama Skenario &amp; ID</th>
                                    <th scope="col" class="px-3 py-2.5 text-[11px] font-semibold uppercase tracking-wide">Sumber Target</th>
                                    <th scope="col" class="px-3 py-2.5 text-[11px] font-semibold uppercase tracking-wide">Target</th>
                                    <th scope="col" class="px-3 py-2.5 text-[11px] font-semibold uppercase tracking-wide">Estimasi Output</th>
                                    <th scope="col" class="px-3 py-2.5 text-[11px] font-semibold uppercase tracking-wide">Total Biaya</th>
                                    <th scope="col" class="px-3 py-2.5 text-[11px] font-semibold uppercase tracking-wide">Status</th>
                                    <th scope="col" class="px-3 py-2.5 text-[11px] font-semibold uppercase tracking-wide">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($plans as $plan)
                                    <tr
                                        class="cursor-pointer border-b-[0.667px] border-line/60 transition-colors hover:bg-canvas"
                                        :class="selectedId === {{ $plan->id }} ? 'bg-brand-soft/60' : ''"
                                        @click.prevent="selectedId = {{ $plan->id }}"
                                    >
                                        <td class="px-3 py-3 text-muted">{{ $fmtDate($plan) }}</td>
                                        <td class="px-3 py-3">
                                            <span class="block font-semibold text-ink">{{ $plan->name ?? '—' }}</span>
                                            <span class="block pt-0.5 text-[10px] leading-[14.5px] text-muted">{{ $scenarioId($plan) }}</span>
                                        </td>
                                        <td class="px-3 py-3">
                                            <x-badge :tone="$sourceTone($plan)">{{ $plan->target_source->figmaLabel() }}</x-badge>
                                        </td>
                                        <td class="px-3 py-3 text-muted">{{ $fmtInt($plan->target_yield) }}</td>
                                        <td class="px-3 py-3 text-muted">{{ $fmtInt($plan->result_yield) }}</td>
                                        <td class="px-3 py-3 text-muted">{{ $fmtCost($plan->cost) }}</td>
                                        <td class="px-3 py-3">
                                            <x-badge :tone="$statusTone($plan)" :icon="$plan->status->value === 'layak' ? 'fas-check' : null">{{ $plan->status->figmaLabel() }}</x-badge>
                                        </td>
                                        <td class="px-3 py-3">
                                            <span class="relative inline-block" x-data="{ open: false }">
                                                <button
                                                    type="button"
                                                    class="grid size-8 place-items-center rounded-control text-muted transition-colors hover:bg-canvas hover:text-ink"
                                                    aria-label="Aksi untuk {{ $plan->name ?? 'skenario' }}"
                                                    :aria-expanded="open"
                                                    @click.stop="open = !open"
                                                    @click.outside="open = false"
                                                >
                                                    <x-fas-ellipsis class="size-[17px]" />
                                                </button>
                                                <span
                                                    x-show="open"
                                                    x-cloak
                                                    class="absolute end-0 top-9 z-20 w-52 rounded-control border-[0.667px] border-line bg-surface p-1.5 shadow-card"
                                                    role="menu"
                                                >
                                                    <a href="{{ route('riwayat-perencanaan.show', $plan) }}" class="block rounded-control px-3 py-2 text-xs font-semibold text-ink hover:bg-canvas" role="menuitem">Lihat detail</a>
                                                    <a href="{{ route('hasil-optimasi.show', $plan) }}" class="block rounded-control px-3 py-2 text-xs font-semibold text-ink hover:bg-canvas" role="menuitem">Buka optimasi lengkap</a>
                                                    <a href="{{ route('hasil-optimasi.spk.show', $plan) }}" class="block rounded-control px-3 py-2 text-xs font-semibold text-ink hover:bg-canvas" role="menuitem">Cetak SPK</a>
                                                </span>
                                            </span>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-3 pt-4">
                        <p class="text-[11px] leading-[15.95px] text-muted">Baris per halaman: {{ $plans->perPage() }}</p>
                        <div>{{ $plans->links() }}</div>
                    </div>
                @endif
            </section>

            @if ($plans->isNotEmpty())
                <section class="mt-6 rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card" aria-label="Skenario terpilih">
                    <template x-for="plan in plans.filter(p => p.id === selectedId)" :key="plan.id">
                        <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                            <div class="min-w-0">
                                <p class="text-[11px] font-semibold uppercase tracking-wide text-muted">Skenario Terpilih</p>
                                <h2 class="pt-1 font-display text-lg font-bold text-ink" x-text="plan.name"></h2>
                                <p class="pt-0.5 text-[11px] leading-[15.95px] text-muted" x-text="plan.scenario_id + ' · ' + plan.date"></p>
                                <span class="pt-2">
                                    <span x-show="plan.status_tone === 'success'" class="inline-flex items-center gap-[3px] rounded-pill bg-success-soft px-[9px] py-1 text-[10px] font-bold leading-[14.5px] text-success"><x-fas-check class="size-[13px]" /><span x-text="plan.status_label"></span></span>
                                    <span x-show="plan.status_tone === 'danger'" class="inline-flex items-center gap-[3px] rounded-pill bg-danger-soft px-[9px] py-1 text-[10px] font-bold leading-[14.5px] text-danger"><span x-text="plan.status_label"></span></span>
                                    <span x-show="plan.status_tone === 'neutral'" class="inline-flex items-center gap-[3px] rounded-pill bg-canvas px-[9px] py-1 text-[10px] font-bold leading-[14.5px] text-muted"><span x-text="plan.status_label"></span></span>
                                </span>
                            </div>

                            <div class="grid flex-1 grid-cols-2 gap-3 xl:grid-cols-4">
                                <div class="rounded-control bg-canvas p-3">
                                    <p class="text-[11px] leading-[15.95px] text-muted">Target</p>
                                    <p class="pt-1 text-sm font-semibold text-ink" x-text="plan.target"></p>
                                </div>
                                <div class="rounded-control bg-canvas p-3">
                                    <p class="text-[11px] leading-[15.95px] text-muted">Estimasi output</p>
                                    <p class="pt-1 text-sm font-semibold text-ink" x-text="plan.output"></p>
                                </div>
                                <div class="rounded-control bg-canvas p-3">
                                    <p class="text-[11px] leading-[15.95px] text-muted">Total biaya</p>
                                    <p class="pt-1 text-sm font-semibold text-ink" x-text="plan.cost"></p>
                                </div>
                                <div class="rounded-control bg-canvas p-3">
                                    <p class="text-[11px] leading-[15.95px] text-muted">Sumber target</p>
                                    <p class="pt-1 text-sm font-semibold text-ink" x-text="plan.source_label"></p>
                                </div>
                            </div>

                            <div class="flex w-full flex-col gap-2 lg:w-52">
                                <a :href="plan.spk_url" class="inline-flex h-10 items-center justify-center gap-2 rounded-control border-[0.667px] border-line bg-surface px-4 text-xs font-semibold text-ink transition-colors hover:bg-canvas">
                                    <x-fas-print class="size-[17px]" />
                                    Cetak SPK
                                </a>
                                <a :href="'{{ route('rencana-produksi.index') }}'" class="inline-flex h-10 items-center justify-center gap-2 rounded-control border-[0.667px] border-line bg-surface px-4 text-xs font-semibold text-ink transition-colors hover:bg-canvas">
                                    <x-fas-shuffle class="size-[17px]" />
                                    Simulasi Ulang
                                </a>
                                <a :href="plan.result_url" class="inline-flex h-10 items-center justify-center rounded-control bg-brand-strong px-4 text-xs font-semibold text-white transition-colors hover:bg-ink">
                                    Buka Optimasi Lengkap
                                </a>
                            </div>
                        </div>
                    </template>
                </section>
            @endif
        </div>
    </div>
</x-layouts.app>
