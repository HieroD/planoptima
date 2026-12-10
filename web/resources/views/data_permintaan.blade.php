@php
    $weekdayLabels = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];
    $errors = session('errors')?->getBag('default');
    $fileErrors = $errors?->get('file', []);

    $stats = $datasetStats ?? ['name' => null, 'total' => null, 'invalid' => null, 'missing' => null, 'start' => null, 'end' => null];
    $fmtCount = fn ($value) => $value === null ? '—' : number_format((int) $value, 0, ',', '.');
    $monthLabels = [1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des'];
    $fmtDate = function (?string $date) use ($monthLabels) {
        if (! $date) {
            return '—';
        }

        $parsed = \Illuminate\Support\Carbon::parse($date);

        return $parsed->format('d').' '.$monthLabels[(int) $parsed->format('n')].' '.$parsed->format('Y');
    };
    $fmtRange = fn (?string $start, ?string $end) => $start && $end ? $fmtDate($start).' - '.$fmtDate($end) : '—';
    $fmtDemand = function ($demand) {
        if (! is_numeric($demand)) {
            return '- unit';
        }

        return number_format((int) round((float) $demand), 0, ',', '.').' unit';
    };
    $validCount = $stats['total'] !== null && $stats['invalid'] !== null ? $stats['total'] - $stats['invalid'] : null;

    $kpis = [
        ['label' => 'Total Data', 'value' => $fmtCount($stats['total']), 'dot' => 'bg-brand'],
        ['label' => 'Data Valid', 'value' => $fmtCount($validCount), 'dot' => 'bg-success'],
        ['label' => 'Tidak Valid', 'value' => $fmtCount($stats['invalid']), 'dot' => 'bg-danger'],
        ['label' => 'Nilai Hilang', 'value' => $fmtCount($stats['missing']), 'dot' => 'bg-[#b46a11]'],
        ['label' => 'Duplikasi', 'value' => '—', 'dot' => 'bg-[#b46a11]'],
    ];

    $showingFrom = $rows->total() === 0 ? 0 : ($rows->currentPage() - 1) * $rows->perPage() + 1;
    $showingTo = min($rows->currentPage() * $rows->perPage(), $rows->total());
@endphp

<x-layouts.app title="Data Permintaan">
    <div class="mx-auto max-w-[1600px] px-4 pb-28 pt-6 sm:px-6 lg:px-8">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
            <div>
                <h1 class="font-display text-[28px] leading-[33.6px] tracking-[-0.7px] text-ink">Data Permintaan</h1>
                <p class="pt-1 text-sm leading-[20.3px] text-muted">Kelola, validasi, dan siapkan data historis untuk forecasting.</p>
            </div>

            <a href="{{ route('demand-forecasting.index') }}" class="inline-flex h-11 shrink-0 items-center justify-center gap-2 self-start rounded-control bg-brand px-4 text-xs font-semibold text-white transition-colors hover:bg-brand-strong">
                <x-fas-arrow-right class="size-[17px]" />
                Gunakan untuk Forecasting
            </a>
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

            <div class="mt-6 grid items-stretch gap-6 lg:grid-cols-[1.4fr_1fr]">
                <section class="flex flex-col rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card" aria-label="Dataset Aktif">
                    <div>
                        <h2 class="font-display text-lg leading-[23.4px] tracking-[-0.25px] text-ink">Dataset Aktif</h2>
                        <p class="pt-1 text-xs leading-[17.4px] text-muted">Informasi data permintaan yang digunakan.</p>
                    </div>

                    <dl class="grid gap-4 pt-4 sm:grid-cols-2">
                        <div class="rounded-control bg-canvas p-4">
                            <dt class="text-[10px] leading-[14.5px] text-muted">Nama Dataset</dt>
                            <dd class="pt-1 font-display text-[13px] font-semibold text-ink">{{ $stats['name'] ?? '—' }}</dd>
                        </div>
                        <div class="rounded-control bg-canvas p-4">
                            <dt class="text-[10px] leading-[14.5px] text-muted">Produk Target</dt>
                            <dd class="pt-1 font-display text-[13px] font-semibold text-ink">{{ $productLabel ?? '—' }}</dd>
                        </div>
                        <div class="rounded-control bg-canvas p-4">
                            <dt class="text-[10px] leading-[14.5px] text-muted">Jumlah Data</dt>
                            <dd class="pt-1 font-display text-[13px] font-semibold text-ink">{{ $stats['total'] !== null ? $fmtCount($stats['total']).' record' : '—' }}</dd>
                        </div>
                        <div class="rounded-control bg-canvas p-4">
                            <dt class="text-[10px] leading-[14.5px] text-muted">Rentang tanggal</dt>
                            <dd class="pt-1 font-display text-[13px] font-semibold text-ink">{{ $fmtRange($stats['start'], $stats['end']) }}</dd>
                        </div>
                    </dl>

                    <div class="flex flex-wrap gap-3 pt-6 mt-auto">
                        <button type="button" disabled title="Belum tersedia" class="inline-flex h-11 cursor-not-allowed items-center justify-center gap-2 rounded-control border-[0.667px] border-danger bg-surface px-4 text-xs font-semibold text-danger opacity-60">
                            <x-fas-trash class="size-[17px]" />
                            Hapus Dataset
                        </button>
                        <button type="button" disabled title="Belum tersedia" class="inline-flex h-11 cursor-not-allowed items-center justify-center gap-2 rounded-control border-[0.667px] border-line bg-surface px-4 text-xs font-semibold text-ink opacity-60">
                            <x-fas-check class="size-[17px]" />
                            Validasi Data Ulang
                        </button>
                    </div>
                </section>

                <section class="rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card" aria-label="Unggah data permintaan">
                    <form method="POST" action="{{ route('data-permintaan.store') }}" enctype="multipart/form-data" x-data="{ fileName: '' }">
                        @csrf
                        <input
                            id="demand-file"
                            type="file"
                            name="file"
                            accept=".csv"
                            class="sr-only"
                            x-ref="fileInput"
                            x-on:change="fileName = $event.target.files[0]?.name ?? ''; if (fileName) $el.form.requestSubmit()"
                        >

                        <label
                            for="demand-file"
                            class="flex min-h-[200px] cursor-pointer flex-col items-center justify-center gap-3 rounded-card border-[1.333px] border-dashed border-[#64a4ce] bg-canvas/35 p-6 text-center transition-colors hover:bg-canvas/60"
                        >
                            <span class="grid size-[42px] place-items-center rounded-[11px] bg-canvas text-brand-strong">
                                <x-fas-arrow-up-from-bracket class="size-[25px]" />
                            </span>
                            <span class="font-display text-[13px] leading-[18.85px] text-ink">Tarik file CSV ke sini atau klik untuk memilih</span>
                            <span class="text-[10px] leading-[14.5px] text-muted">Format CSV • Maksimal 5 MB</span>
                            <span class="inline-flex h-11 items-center justify-center rounded-control border-[0.667px] border-line bg-surface px-4 text-xs font-semibold text-ink">Pilih File CSV</span>
                        </label>

                        <p x-show="fileName" x-cloak class="pt-3 text-center text-xs text-muted" x-text="'Berkas dipilih: ' + fileName"></p>

                        @if (! empty($fileErrors))
                            <p class="pt-3 text-center text-sm text-danger">{{ $fileErrors[0] }}</p>
                        @endif
                    </form>
                </section>
            </div>

            <div class="mt-6 grid grid-cols-2 gap-6 md:grid-cols-3 xl:grid-cols-5">
                @foreach ($kpis as $kpi)
                    <article class="rounded-card border-[0.667px] border-line bg-surface px-6 py-5 shadow-card">
                        <p class="flex items-center gap-2 text-xs leading-[17.4px] text-muted">
                            <span class="size-[10px] rounded-[5px] {{ $kpi['dot'] }}" aria-hidden="true"></span>
                            {{ $kpi['label'] }}
                        </p>
                        <p class="pt-2 font-display text-[28px] font-bold leading-[33.6px] text-ink">{{ $kpi['value'] }}</p>
                    </article>
                @endforeach
            </div>

            @if ($state === 'ready')
                <section class="mt-6 rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card" aria-label="Pratinjau Data Permintaan">
                    <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                        <div>
                            <h2 class="font-display text-lg leading-[23.4px] tracking-[-0.25px] text-ink">Pratinjau Data Permintaan</h2>
                            <p class="pt-1 text-xs leading-[17.4px] text-muted">
                                Menampilkan {{ $showingFrom }}-{{ $showingTo }} dari {{ number_format($rows->total(), 0, ',', '.') }} catatan.
                                @if ($zeroCount > 0)
                                    <span class="block pt-0.5">0 = permintaan valid nol; tanggal yang hilang direkonstruksi kalender dan diimputasi (#7), bukan dihapus. Hari dengan demand valid 0 (bukan data hilang): {{ $zeroCount }}</span>
                                @else
                                    <span class="block pt-0.5">0 = permintaan valid nol; tanggal yang hilang direkonstruksi kalender dan diimputasi (#7), bukan dihapus.</span>
                                @endif
                            </p>
                        </div>

                        <form method="GET" action="{{ route('data-permintaan.index') }}" class="flex items-center gap-3">
                            <div class="relative">
                                <x-fas-magnifying-glass class="pointer-events-none absolute left-3 top-1/2 size-[17px] -translate-y-1/2 text-muted" />
                                <label for="demand-search" class="sr-only">Cari data</label>
                                <input
                                    id="demand-search"
                                    type="search"
                                    name="q"
                                    value="{{ $query }}"
                                    placeholder="Cari data..."
                                    class="h-11 w-[210px] rounded-control border-[0.667px] border-line bg-surface py-2 pl-10 pr-3 text-[11px] text-ink"
                                >
                            </div>
                            <button type="submit" class="inline-flex h-11 items-center justify-center rounded-control bg-brand-strong px-4 text-xs font-semibold text-white transition-colors hover:bg-ink">Cari</button>
                        </form>
                    </div>

                    <div class="overflow-x-auto pt-6">
                        <table class="w-full text-left text-[11px]">
                            <caption class="sr-only">Baris permintaan yang telah dibersihkan, 12 minggu terakhir</caption>
                            <thead>
                                <tr class="bg-canvas text-muted">
                                    <th scope="col" class="px-[18px] py-3 text-[9px] font-bold uppercase tracking-[0.4px]">Tanggal</th>
                                    <th scope="col" class="px-[18px] py-3 text-[9px] font-bold uppercase tracking-[0.4px]">Jumlah Permintaan</th>
                                    <th scope="col" class="px-[18px] py-3 text-[9px] font-bold uppercase tracking-[0.4px]">Status Validasi</th>
                                    <th scope="col" class="px-[18px] py-3 text-[9px] font-bold uppercase tracking-[0.4px]">Keterangan</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($rows as $row)
                                    @php $isValid = is_numeric($row['demand'] ?? null); @endphp
                                    <tr class="border-b-[0.667px] border-line">
                                        <td class="px-[18px] py-3 font-bold leading-[15.95px] text-ink">{{ $fmtDate($row['date'] ?? null) }}</td>
                                        <td class="px-[18px] py-3 leading-[15.95px] text-muted">
                                            {{ $fmtDemand($row['demand'] ?? null) }}
                                            @if (is_numeric($row['demand'] ?? null) && (float) $row['demand'] === 0.0)
                                                <x-badge tone="neutral">0 valid</x-badge>
                                            @endif
                                        </td>
                                        <td class="px-[18px] py-3">
                                            @if ($isValid)
                                                <x-badge tone="success" icon="fas-check">Valid</x-badge>
                                            @else
                                                <x-badge tone="danger">Tidak Valid</x-badge>
                                            @endif
                                        </td>
                                        <td class="px-[18px] py-3 leading-[15.95px] text-muted">{{ $isValid ? 'Data lengkap' : 'Nilai permintaan kosong' }}</td>
                                    </tr>
                                @empty
                                    <tr class="border-b-[0.667px] border-line">
                                        <td colspan="4" class="px-[18px] py-4 text-muted">Tidak ada baris yang cocok.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-3 pt-6">
                        <p class="text-[10px] leading-[14.5px] text-muted">Baris per halaman: <span class="font-bold">6</span></p>
                        {{ $rows->links('pagination::tailwind') }}
                    </div>
                </section>
            @endif

            @if (! empty($warnings) && $state !== 'unavailable')
                <section class="mt-6 rounded-card border-[0.667px] border-warning/30 bg-warning-soft p-4" role="alert" aria-label="Peringatan data bermasalah">
                    <h2 class="text-sm font-bold text-warning">Peringatan data bermasalah</h2>
                    <ul class="flex flex-wrap gap-2 pt-3">
                        @foreach ($warnings as $warning)
                            <li><x-badge tone="warning">{{ $warning['text'] ?? $warning }}</x-badge></li>
                        @endforeach
                    </ul>
                </section>
            @endif

            @if ($report)
                <section class="mt-6 rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card" aria-label="Laporan preprocessing">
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
        </div>
    </div>
</x-layouts.app>
