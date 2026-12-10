@php
    $facilityName = config('planoptima.facility_name');

    $fmtCost = fn ($value) => is_numeric($value) ? 'Rp'.number_format((float) $value * 1000, 0, ',', '.') : '—';
    $fmtDate = fn ($plan) => $plan->created_at?->locale('id')->translatedFormat('d M Y H:i') ?? '—';
@endphp

<x-layouts.app title="Riwayat Perencanaan">
    <div class="mx-auto max-w-[1600px] px-4 pb-28 pt-6 sm:px-6 lg:px-8">
        <div>
            <h1 class="font-display text-[28px] leading-[33.6px] tracking-[-0.7px] text-ink">Riwayat Perencanaan</h1>
            <p class="pt-1 text-sm leading-[20.3px] text-muted">Rencana produksi yang pernah dibuat untuk {{ $facilityName }}.</p>
        </div>

        <div class="pt-6">
            <section class="rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card" aria-label="Filter riwayat">
                <form method="GET" action="{{ route('riwayat-perencanaan.index') }}" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                    <div>
                        <label for="history-search" class="text-xs font-semibold uppercase tracking-wide text-muted">Cari nama / alasan</label>
                        <input
                            id="history-search"
                            type="search"
                            name="q"
                            value="{{ $filters['q'] }}"
                            placeholder="Cari nama skenario atau alasan…"
                            class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink"
                        >
                    </div>

                    <div>
                        <label for="history-status" class="text-xs font-semibold uppercase tracking-wide text-muted">Status</label>
                        <select
                            id="history-status"
                            name="status"
                            class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink"
                        >
                            <option value="">Semua status</option>
                            @foreach ($statusOptions as $option)
                                <option value="{{ $option->value }}" @selected($filters['status'] === $option->value)>{{ $option->label() }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="history-source" class="text-xs font-semibold uppercase tracking-wide text-muted">Sumber target</label>
                        <select
                            id="history-source"
                            name="target_source"
                            class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink"
                        >
                            <option value="">Semua sumber</option>
                            @foreach ($sourceOptions as $option)
                                <option value="{{ $option->value }}" @selected($filters['target_source'] === $option->value)>{{ $option->label() }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="history-from" class="text-xs font-semibold uppercase tracking-wide text-muted">Dari tanggal</label>
                        <input
                            id="history-from"
                            type="date"
                            name="date_from"
                            value="{{ $filters['date_from'] }}"
                            class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink"
                        >
                    </div>

                    <div>
                        <label for="history-to" class="text-xs font-semibold uppercase tracking-wide text-muted">Sampai tanggal</label>
                        <input
                            id="history-to"
                            type="date"
                            name="date_to"
                            value="{{ $filters['date_to'] }}"
                            class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink"
                        >
                    </div>

                    <div class="flex items-end gap-2 sm:col-span-2 lg:col-span-5">
                        <button type="submit" class="inline-flex h-11 items-center justify-center gap-2 rounded-control bg-brand-strong px-4 text-xs font-semibold text-white transition-colors hover:bg-ink">Terapkan filter</button>
                        @if ($hasFilters)
                            <a href="{{ route('riwayat-perencanaan.index') }}" class="inline-flex h-11 items-center justify-center gap-2 rounded-control border-[0.667px] border-line bg-canvas px-4 text-xs font-semibold text-ink transition-colors hover:bg-surface">Reset filter</a>
                        @endif
                    </div>
                </form>
            </section>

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
                <section class="mt-6 rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card" aria-label="Daftar riwayat perencanaan">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <caption class="sr-only">Riwayat perencanaan produksi</caption>
                            <thead>
                                <tr class="border-b-[0.667px] border-line text-muted">
                                    <th scope="col" class="py-2 pe-4 font-semibold">Nama skenario</th>
                                    <th scope="col" class="py-2 pe-4 font-semibold">Tanggal</th>
                                    <th scope="col" class="py-2 pe-4 font-semibold">Sumber</th>
                                    <th scope="col" class="py-2 pe-4 font-semibold">Status</th>
                                    <th scope="col" class="py-2 pe-4 font-semibold">Biaya</th>
                                    <th scope="col" class="py-2 font-semibold">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($plans as $plan)
                                    <tr class="border-b-[0.667px] border-line/60">
                                        <td class="py-2 pe-4 font-medium text-ink">{{ $plan->name ?? '—' }}</td>
                                        <td class="py-2 pe-4 text-muted">{{ $fmtDate($plan) }}</td>
                                        <td class="py-2 pe-4">
                                            <x-badge :tone="$plan->target_source->tone()">{{ $plan->target_source->label() }}</x-badge>
                                        </td>
                                        <td class="py-2 pe-4">
                                            <x-badge :tone="$plan->status->tone()">{{ $plan->status->label() }}</x-badge>
                                        </td>
                                        <td class="py-2 pe-4 text-muted">{{ $fmtCost($plan->cost) }}</td>
                                        <td class="py-2">
                                            <a href="{{ route('riwayat-perencanaan.show', $plan) }}" class="font-semibold text-brand-strong underline-offset-2 hover:underline">Detail</a>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <div class="pt-4">
                        {{ $plans->links() }}
                    </div>
                </section>
            @endif
        </div>
    </div>
</x-layouts.app>
