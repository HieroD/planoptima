@php
    $facilityName = config('planoptima.facility_name');
    $weekdayLabels = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];
    $errors = session('errors')?->getBag('default');
    $fileErrors = $errors?->get('file', []);
@endphp

<x-layouts.app title="Data Permintaan">
    <div class="mx-auto max-w-[1600px] px-4 pb-28 pt-6 sm:px-6 lg:px-8">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h1 class="font-display text-[28px] leading-[33.6px] tracking-[-0.7px] text-ink">Data Permintaan</h1>
                <p class="pt-1 text-sm leading-[20.3px] text-muted">Unggah dan validasi data permintaan historis {{ $facilityName }}.</p>
            </div>
        </div>

        <div class="pt-6">
            @if ($errors?->any())
                <div class="mb-6 rounded-card border-[0.667px] border-danger/30 bg-danger-soft p-4 text-sm text-danger" role="alert">
                    <ul class="list-disc ps-5">
                        @foreach ($errors->all() as $message)
                            <li>{{ $message }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if (! empty($warnings) && $state !== 'unavailable')
                <section class="mb-6 rounded-card border-[0.667px] border-warning/30 bg-warning-soft p-4" role="alert" aria-label="Peringatan data bermasalah">
                    <h2 class="text-sm font-bold text-warning">Peringatan data bermasalah</h2>
                    <ul class="flex flex-wrap gap-2 pt-3">
                        @foreach ($warnings as $warning)
                            <li><x-badge tone="warning">{{ $warning['text'] ?? $warning }}</x-badge></li>
                        @endforeach
                    </ul>
                </section>
            @endif

            @if ($report)
                <section class="mb-6 rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card" aria-label="Laporan preprocessing">
                    <h2 class="font-display text-lg font-bold text-ink">Laporan preprocessing</h2>
                    <dl class="grid gap-3 pt-4 text-sm sm:grid-cols-2 lg:grid-cols-4">
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-wide text-muted">Baris asli</dt>
                            <dd class="pt-1 font-semibold text-ink">{{ $report['n_original'] ?? '-' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-wide text-muted">Setelah kalender</dt>
                            <dd class="pt-1 font-semibold text-ink">{{ $report['n_after_calendar'] ?? '-' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-wide text-muted">Hilang / nol</dt>
                            <dd class="pt-1 font-semibold text-ink">{{ $report['n_missing'] ?? '-' }} / {{ $report['n_zero'] ?? '-' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-wide text-muted">Diimputasi</dt>
                            <dd class="pt-1 font-semibold text-ink">{{ $report['n_imputed'] ?? '-' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-wide text-muted">Rentang tanggal</dt>
                            <dd class="pt-1 font-semibold text-ink">{{ $report['date_range_start'] ?? '-' }} s.d. {{ $report['date_range_end'] ?? '-' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-wide text-muted">Train / Val / Test</dt>
                            <dd class="pt-1 font-semibold text-ink">
                                {{ $report['train_split']['train'] ?? '-' }} / {{ $report['train_split']['val'] ?? '-' }} / {{ $report['train_split']['test'] ?? '-' }}
                            </dd>
                        </div>
                    </dl>

                    @if (isset($report['pi_day']) && is_array($report['pi_day']) && $report['pi_day'] !== [])
                        <h3 class="pt-6 text-sm font-bold text-ink">Proporsi per hari (pi_day)</h3>
                        <div class="overflow-x-auto pt-2">
                            <table class="w-full text-left text-sm">
                                <caption class="sr-only">Proporsi permintaan per hari dalam seminggu</caption>
                                <thead>
                                    <tr class="border-b-[0.667px] border-line text-muted">
                                        <th scope="col" class="py-2 pe-4 font-semibold">Hari</th>
                                        <th scope="col" class="py-2 font-semibold">Proporsi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($weekdayLabels as $index => $label)
                                        <tr class="border-b-[0.667px] border-line/60">
                                            <th scope="row" class="py-2 pe-4 font-medium text-ink">{{ $label }}</th>
                                            <td class="py-2 text-muted">{{ number_format((float) ($report['pi_day'][(string) $index] ?? $report['pi_day'][$index] ?? 0), 4) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif

                    @if (! empty($report['warnings']))
                        <h3 class="pt-6 text-sm font-bold text-ink">Peringatan</h3>
                        <ul class="list-disc pt-2 ps-5 text-sm text-muted">
                            @foreach ((array) $report['warnings'] as $warning)
                                <li>{{ $warning }}</li>
                            @endforeach
                        </ul>
                    @endif
                </section>
            @endif

            @if ($state === 'unavailable')
                <x-empty-state
                    icon="fas-triangle-exclamation"
                    tone="danger"
                    title="Layanan simulasi tidak tersedia"
                    description="Data permintaan membutuhkan layanan FastAPI di port 8010. Pastikan layanan berjalan, lalu coba lagi."
                >
                    <x-slot:actions>
                        <a href="{{ route('data-permintaan.index') }}" class="inline-flex h-11 items-center justify-center gap-2 rounded-control bg-brand-strong px-4 text-xs font-semibold text-white transition-colors hover:bg-ink">
                            <x-fas-rotate-right class="size-[17px]" />
                            Coba lagi
                        </a>
                    </x-slot:actions>
                </x-empty-state>
            @elseif ($state === 'empty')
                <x-empty-state
                    icon="fas-file-circle-plus"
                    title="Belum ada data permintaan"
                    description="Unggah data permintaan historis untuk mulai menghitung prediksi, target produksi, dan rekomendasi."
                >
                    <x-slot:steps>
                        <ol class="grid gap-3 sm:grid-cols-3">
                            @foreach ([
                                ['Unggah data permintaan', 'CSV berisi kolom date dan demand.'],
                                ['Latih forecasting', 'Model ARIMA-LSTM menghitung perkiraan permintaan.'],
                                ['Buat rencana produksi', 'Optimasi ANN-GA menyusun pekerja, mesin, biaya, dan waktu.'],
                            ] as $index => [$stepTitle, $stepDescription])
                                <li class="rounded-control border-[0.667px] border-line bg-canvas/60 p-4">
                                    <span class="grid size-7 place-items-center rounded-full bg-brand-strong font-display text-xs font-bold text-white">{{ $index + 1 }}</span>
                                    <p class="pt-3 text-xs font-bold leading-[17.4px] text-ink">{{ $stepTitle }}</p>
                                    <p class="pt-1 text-[11px] leading-[16px] text-muted">{{ $stepDescription }}</p>
                                </li>
                            @endforeach
                        </ol>
                    </x-slot:steps>
                </x-empty-state>
            @endif

            <section class="mt-6 rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card" aria-label="Unggah data permintaan">
                <h2 class="font-display text-lg font-bold text-ink">Unggah data permintaan</h2>
                <p class="pt-1 text-sm text-muted">Berkas CSV dengan kolom <code>date</code> dan <code>demand</code>.</p>

                <form method="POST" action="{{ route('data-permintaan.store') }}" enctype="multipart/form-data" class="pt-4">
                    @csrf
                    <label for="demand-file" class="text-xs font-semibold uppercase tracking-wide text-muted">Berkas CSV</label>
                    <input
                        id="demand-file"
                        type="file"
                        name="file"
                        accept=".csv"
                        class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink"
                    >
                    @if (! empty($fileErrors))
                        <p class="pt-2 text-sm text-danger">{{ $fileErrors[0] }}</p>
                    @endif
                    <button type="submit" class="mt-4 inline-flex h-11 items-center justify-center gap-2 rounded-control bg-brand-strong px-4 text-xs font-semibold text-white transition-colors hover:bg-ink">
                        <x-fas-arrow-up-from-bracket class="size-[17px]" />
                        Unggah
                    </button>
                </form>
            </section>

            @if ($state === 'ready')
                <section class="mt-6 rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card" aria-label="Dataset yang telah dibersihkan">
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <h2 class="font-display text-lg font-bold text-ink">Dataset yang telah dibersihkan</h2>
                            <p class="pt-1 text-sm text-muted">Menampilkan 12 minggu terakhir (84 hari) dari layanan simulasi.</p>
                            <p class="pt-1 text-xs text-muted">0 = permintaan valid nol; tanggal yang hilang direkonstruksi kalender dan diimputasi (#7), bukan dihapus.</p>
                            @if ($zeroCount > 0)
                                <p class="pt-1 text-xs text-muted">Hari dengan demand valid 0 (bukan data hilang): {{ $zeroCount }}</p>
                            @endif
                        </div>

                        <form method="GET" action="{{ route('data-permintaan.index') }}" class="flex items-center gap-2">
                            <label for="demand-search" class="sr-only">Cari tanggal</label>
                            <input
                                id="demand-search"
                                type="search"
                                name="q"
                                value="{{ $query }}"
                                placeholder="Cari tanggal, mis. 2025-01-05"
                                class="h-11 rounded-control border-[0.667px] border-line bg-canvas px-3 text-sm text-ink"
                            >
                            <button type="submit" class="inline-flex h-11 items-center justify-center rounded-control bg-brand-strong px-4 text-xs font-semibold text-white transition-colors hover:bg-ink">Cari</button>
                        </form>
                    </div>

                    <div class="overflow-x-auto pt-4">
                        <table class="w-full text-left text-sm">
                            <caption class="sr-only">Baris permintaan yang telah dibersihkan, 12 minggu terakhir</caption>
                            <thead>
                                <tr class="border-b-[0.667px] border-line text-muted">
                                    <th scope="col" class="py-2 pe-4 font-semibold">Tanggal</th>
                                    <th scope="col" class="py-2 font-semibold">Permintaan</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($rows as $row)
                                    <tr class="border-b-[0.667px] border-line/60">
                                        <td class="py-2 pe-4 font-medium text-ink">{{ $row['date'] }}</td>
                                        <td class="py-2 text-muted">
                                            {{ is_numeric($row['demand']) ? rtrim(rtrim(number_format((float) $row['demand'], 2, '.', ''), '0'), '.') : $row['demand'] }}
                                            @if (is_numeric($row['demand']) && (float) $row['demand'] === 0.0)
                                                <x-badge tone="neutral">0 valid</x-badge>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="2" class="py-4 text-muted">Tidak ada baris yang cocok.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    <div class="pt-4">
                        {{ $rows->links() }}
                    </div>
                </section>
            @endif
        </div>
    </div>
</x-layouts.app>
