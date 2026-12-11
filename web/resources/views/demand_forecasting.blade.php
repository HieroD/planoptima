@php
    $facilityName = config('planoptima.facility_name');
    $errorBag = session('errors')?->getBag('default');

    $defaults = [
        'horizon' => 7,
        'pmax' => 3,
        'qmax' => 3,
        'lstm_window' => 14,
        'n_layers' => 2,
        'train_split' => 0.6,
        'seed' => 0,
    ];

    $fieldValue = fn (string $field) => old($field, $defaults[$field]);

    $trainErrors = $errorBag?->get('train', []) ?? [];

    $metricsByModel = [];

    if (is_array($forecastMetrics ?? null)) {
        foreach (['arima', 'lstm', 'ensemble'] as $modelKey) {
            if (is_array($forecastMetrics[$modelKey] ?? null)) {
                $metricsByModel[$modelKey] = $forecastMetrics[$modelKey];
            }
        }
    }

    $fmtMape = fn ($value) => is_numeric($value) ? number_format((float) $value, 2, ',', '.').'%' : '—';
    $fmtRmse = fn ($value) => is_numeric($value) ? number_format((float) $value, 1, ',', '.') : '—';

    $mapeValues = [];
    foreach ($metricsByModel as $modelKey => $modelMetrics) {
        if (is_numeric($modelMetrics['mape_conditional'] ?? null)) {
            $mapeValues[$modelKey] = (float) $modelMetrics['mape_conditional'];
        }
    }
    $bestModel = $mapeValues === [] ? null : array_search(min($mapeValues), $mapeValues, true);

    $modelStatus = function (?string $modelKey) use ($metricsByModel, $bestModel): ?array {
        if ($modelKey === null || ! isset($metricsByModel[$modelKey])) {
            return null;
        }

        $mape = $metricsByModel[$modelKey]['mape_conditional'] ?? null;

        if (! is_numeric($mape)) {
            return null;
        }

        if ($modelKey === $bestModel) {
            return ['label' => 'Rekomendasi Terbaik', 'tone' => 'success', 'icon' => 'fas-check'];
        }

        $mape = (float) $mape;

        return match (true) {
            $mape <= 5 => ['label' => 'Sangat Baik', 'tone' => 'neutral', 'icon' => null],
            $mape <= 10 => ['label' => 'Baik', 'tone' => 'neutral', 'icon' => null],
            $mape <= 20 => ['label' => 'Cukup', 'tone' => 'warning', 'icon' => null],
            default => ['label' => 'Kurang Baik', 'tone' => 'danger', 'icon' => null],
        };
    };

    $chartTitle = 'Perbandingan Model Forecasting';
    $horizonDays = isset($nextPrediction['horizon']) ? (int) $nextPrediction['horizon'] : null;
    $chartSubtitle = $horizonDays !== null
        ? "Data aktual dan hasil prediksi {$horizonDays} hari ke depan."
        : 'Data aktual dan hasil prediksi ke depan.';
@endphp

<x-layouts.app title="Demand Forecasting">
    <div class="mx-auto max-w-[1600px] px-4 pb-28 pt-6 sm:px-6 lg:px-8">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
            <div>
                <h1 class="font-display text-[28px] leading-[33.6px] tracking-[-0.7px] text-ink">Demand Forecasting</h1>
                <p class="pt-1 text-sm leading-[20.3px] text-muted">Prediksi permintaan dengan ensemble ARIMA-LSTM.</p>
            </div>

            @if ($state === 'ready')
                <button
                    type="submit"
                    form="forecast-train-form"
                    formaction="{{ route('demand-forecasting.train') }}"
                    class="inline-flex h-11 shrink-0 items-center justify-center gap-2 self-start rounded-control bg-brand-strong px-4 text-xs font-semibold text-white transition-colors hover:bg-ink disabled:cursor-not-allowed disabled:opacity-60"
                    x-data="{ submitting: false }"
                    x-on:click="if (! $el.form.checkValidity()) return; submitting = true; $el.form.requestSubmit()"
                    :disabled="submitting"
                >
                    <span x-show="!submitting" class="inline-flex items-center gap-2">
                        <x-fas-chart-line class="size-[17px]" />
                        Jalankan Forecasting
                    </span>
                    <span x-show="submitting" x-cloak class="inline-flex items-center gap-2">
                        <x-fas-circle-notch class="size-[17px] animate-spin" />
                        Melatih... 30–60 detik
                    </span>
                </button>
            @endif
        </div>

        <div class="pt-6">
            @if (! empty($trainErrors))
                <div class="mb-6 rounded-card border-[0.667px] border-danger/30 bg-danger-soft p-4 text-sm text-danger" role="alert">
                    <ul class="list-disc ps-5">
                        @foreach ($trainErrors as $message)
                            <li>{{ $message }}</li>
                        @endforeach
                    </ul>
                    <p class="pt-2">
                        <a href="{{ route('data-permintaan.index') }}" class="font-semibold underline">Ke Data Permintaan</a>
                    </p>
                </div>
            @endif

            @if ($state === 'unavailable')
                <x-empty-state
                    icon="fas-triangle-exclamation"
                    tone="danger"
                    title="Layanan simulasi tidak tersedia"
                    description="Demand Forecasting membutuhkan layanan FastAPI di port 8010. Pastikan layanan berjalan, lalu coba lagi."
                >
                    <x-slot:actions>
                        <a href="{{ route('demand-forecasting.index') }}" class="inline-flex h-11 items-center justify-center gap-2 rounded-control bg-brand-strong px-4 text-xs font-semibold text-white transition-colors hover:bg-ink">
                            <x-fas-rotate-right class="size-[17px]" />
                            Coba lagi
                        </a>
                    </x-slot:actions>
                </x-empty-state>
            @elseif ($state === 'empty')
                <x-empty-state
                    icon="fas-file-circle-plus"
                    title="Belum ada dataset untuk dilatih"
                    description="Unggah dan bersihkan data permintaan terlebih dahulu, lalu kembali ke halaman ini untuk melatih model."
                >
                    <x-slot:actions>
                        <a href="{{ route('data-permintaan.index') }}" class="inline-flex h-11 items-center justify-center gap-2 rounded-control bg-brand-strong px-4 text-xs font-semibold text-white transition-colors hover:bg-ink">
                            <x-fas-arrow-up-from-bracket class="size-[17px]" />
                            Ke Data Permintaan
                        </a>
                    </x-slot:actions>
                </x-empty-state>
            @else
                <section class="rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card" aria-label="Parameter pelatihan">
                    <form
                        method="POST"
                        action="{{ route('demand-forecasting.train') }}"
                        id="forecast-train-form"
                        x-data="{ submitting: false }"
                        @submit.prevent="submitting = true; $el.submit()"
                    >
                        @csrf

                        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                            <div>
                                <label for="dataset-label" class="text-xs font-semibold uppercase tracking-wide text-muted">Dataset</label>
                                <select id="dataset-label" disabled class="mt-2 block w-full cursor-not-allowed rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-muted">
                                    <option>{{ $datasetLabel ?? '—' }}</option>
                                </select>
                            </div>

                            <div>
                                <label for="product-label" class="text-xs font-semibold uppercase tracking-wide text-muted">Produk</label>
                                <select id="product-label" disabled class="mt-2 block w-full cursor-not-allowed rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-muted">
                                    <option>{{ $productLabel }}</option>
                                </select>
                            </div>

                            <div>
                                <label for="period-label" class="text-xs font-semibold uppercase tracking-wide text-muted">Periode Analisis</label>
                                <select id="period-label" disabled class="mt-2 block w-full cursor-not-allowed rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-muted">
                                    <option>{{ $periodWeeks !== null ? $periodWeeks.' Minggu' : '—' }}</option>
                                </select>
                            </div>

                            <div>
                                <label for="horizon" class="text-xs font-semibold uppercase tracking-wide text-muted">Horizon Prediksi</label>
                                <select id="horizon" name="horizon" class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink">
                                    @foreach ([7 => '1 Minggu', 14 => '2 Minggu', 28 => '4 Minggu', 84 => '12 Minggu'] as $option => $label)
                                        <option value="{{ $option }}" @selected((int) $fieldValue('horizon') === $option)>{{ $label }}</option>
                                    @endforeach
                                </select>
                                @error('horizon')
                                    <p class="pt-2 text-sm text-danger">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>

                        <details class="pt-4">
                            <summary class="cursor-pointer text-xs font-semibold uppercase tracking-wide text-muted">Parameter lanjutan</summary>

                            <div class="grid gap-4 pt-4 sm:grid-cols-2 lg:grid-cols-3">
                                <div>
                                    <label for="pmax" class="text-xs font-semibold uppercase tracking-wide text-muted">Pmax (ARIMA)</label>
                                    <input id="pmax" type="number" name="pmax" min="0" max="6" value="{{ $fieldValue('pmax') }}" class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink">
                                    @error('pmax')
                                        <p class="pt-2 text-sm text-danger">{{ $message }}</p>
                                    @enderror
                                </div>

                                <div>
                                    <label for="qmax" class="text-xs font-semibold uppercase tracking-wide text-muted">Qmax (ARIMA)</label>
                                    <input id="qmax" type="number" name="qmax" min="0" max="6" value="{{ $fieldValue('qmax') }}" class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink">
                                    @error('qmax')
                                        <p class="pt-2 text-sm text-danger">{{ $message }}</p>
                                    @enderror
                                </div>

                                <div>
                                    <label for="lstm_window" class="text-xs font-semibold uppercase tracking-wide text-muted">LSTM window</label>
                                    <input id="lstm_window" type="number" name="lstm_window" min="2" max="365" value="{{ $fieldValue('lstm_window') }}" class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink">
                                    @error('lstm_window')
                                        <p class="pt-2 text-sm text-danger">{{ $message }}</p>
                                    @enderror
                                </div>

                                <div>
                                    <label for="n_layers" class="text-xs font-semibold uppercase tracking-wide text-muted">Jumlah layer LSTM</label>
                                    <input id="n_layers" type="number" name="n_layers" min="1" max="4" value="{{ $fieldValue('n_layers') }}" class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink">
                                    @error('n_layers')
                                        <p class="pt-2 text-sm text-danger">{{ $message }}</p>
                                    @enderror
                                </div>

                                <div>
                                    <label for="train_split" class="text-xs font-semibold uppercase tracking-wide text-muted">Train split (0–1)</label>
                                    <input id="train_split" type="text" inputmode="decimal" name="train_split" value="{{ $fieldValue('train_split') }}" class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink">
                                    @error('train_split')
                                        <p class="pt-2 text-sm text-danger">{{ $message }}</p>
                                    @enderror
                                </div>

                                <div>
                                    <label for="seed" class="text-xs font-semibold uppercase tracking-wide text-muted">Seed</label>
                                    <input id="seed" type="number" name="seed" value="{{ $fieldValue('seed') }}" class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink">
                                    @error('seed')
                                        <p class="pt-2 text-sm text-danger">{{ $message }}</p>
                                    @enderror
                                </div>
                            </div>

                            <p class="pt-3 text-xs text-muted">Pelatihan berjalan langsung dan memakan waktu 30–60 detik. Jangan tutup halaman saat melatih.</p>
                        </details>
                    </form>
                </section>

                @if ($nextPrediction !== null)
                    <section class="mt-6 rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card" aria-label="Prediksi periode berikutnya">
                        <div class="flex flex-wrap items-center justify-between gap-4">
                            <div>
                                <p class="text-xs font-semibold uppercase tracking-wide text-muted">Prediksi Permintaan Periode Berikutnya</p>
                                <p class="pt-1 font-display text-[28px] font-bold leading-[33.6px] text-ink">
                                    {{ number_format((float) $nextPrediction['value'], 0, ',', '.') }} <span class="text-sm font-semibold text-muted">unit</span>
                                </p>
                                <p class="pt-1 text-xs text-muted">Total {{ (int) $nextPrediction['horizon'] }} hari prediksi ensemble.</p>
                            </div>

                            <div class="flex flex-wrap items-center gap-4">
                                @if ($nextPrediction['delta'] !== null)
                                    <p class="text-sm font-semibold {{ $nextPrediction['delta'] >= 0 ? 'text-success' : 'text-danger' }}">
                                        {{ $nextPrediction['delta'] >= 0 ? '+' : '-' }}{{ number_format(abs((float) $nextPrediction['delta']), 1, ',', '.') }}%
                                        <span class="block pt-0.5 text-[11px] font-normal text-muted">dibanding periode sebelumnya</span>
                                    </p>
                                @endif

                                <a href="{{ route('rencana-produksi.index') }}" class="inline-flex h-11 items-center justify-center gap-2 rounded-control bg-brand-strong px-4 text-xs font-semibold text-white transition-colors hover:bg-ink">
                                    Gunakan sebagai Target Produksi
                                </a>
                            </div>
                        </div>
                    </section>
                @endif

                @if (! empty($metricsByModel))
                    <div class="mt-6 grid items-start gap-6 lg:grid-cols-3">
                        <div class="space-y-6 lg:col-span-2">
                            <x-forecast-chart
                                :payload="$forecastChartPayload"
                                :title="$chartTitle"
                                :subtitle="$chartSubtitle"
                            />

                            <section class="rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card" aria-label="Evaluasi Performa Model">
                                <h2 class="font-display text-lg font-bold text-ink">Evaluasi Performa Model</h2>

                                <div class="overflow-x-auto pt-4">
                                    <table class="w-full text-left text-sm">
                                        <caption class="sr-only">Evaluasi performa model peramalan</caption>
                                        <thead>
                                            <tr class="border-b-[0.667px] border-line text-muted">
                                                <th scope="col" class="py-2 pe-4 font-semibold">Model</th>
                                                <th scope="col" class="py-2 pe-4 font-semibold">MAPE</th>
                                                <th scope="col" class="py-2 pe-4 font-semibold">RMSE</th>
                                                <th scope="col" class="py-2 font-semibold">Status</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach (['arima' => $arimaLabel ?? 'ARIMA', 'lstm' => 'LSTM', 'ensemble' => 'Ensemble'] as $modelKey => $modelLabel)
                                                @if (isset($metricsByModel[$modelKey]))
                                                    @php $status = $modelStatus($modelKey); @endphp
                                                    <tr class="border-b-[0.667px] border-line/60">
                                                        <th scope="row" class="py-3 pe-4 font-medium text-ink">{{ $modelLabel }}</th>
                                                        <td class="py-3 pe-4 text-muted">{{ $fmtMape($metricsByModel[$modelKey]['mape_conditional'] ?? null) }}</td>
                                                        <td class="py-3 pe-4 text-muted">{{ $fmtRmse($metricsByModel[$modelKey]['rmse'] ?? null) }}</td>
                                                        <td class="py-3">
                                                            @if ($status !== null)
                                                                <x-badge :tone="$status['tone']" :icon="$status['icon']">{{ $status['label'] }}</x-badge>
                                                            @else
                                                                <span class="text-muted">—</span>
                                                            @endif
                                                        </td>
                                                    </tr>
                                                @endif
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </section>
                        </div>

                        <section class="rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card" aria-label="Riwayat Model Terakhir">
                            <h2 class="font-display text-lg font-bold text-ink">Riwayat Model Terakhir</h2>
                            <p class="pt-1 text-sm text-muted">3 eksekusi terkini.</p>

                            @if ($recentRuns->isNotEmpty())
                                <ul class="divide-y-[0.667px] divide-line/60 pt-4">
                                    @foreach ($recentRuns as $run)
                                        <li class="flex items-center justify-between gap-3 py-3 text-sm">
                                            <span class="font-medium text-ink">{{ $run->created_at?->locale('id')->translatedFormat('d M Y, H:i') }}</span>
                                            <span class="text-muted">Horizon {{ $run->horizon }} hari</span>
                                        </li>
                                    @endforeach
                                </ul>
                            @else
                                <p class="pt-4 text-sm text-muted">Belum ada riwayat model.</p>
                            @endif
                        </section>
                    </div>
                @else
                    <div class="mt-6 rounded-card border-[0.667px] border-line bg-surface p-6 text-sm text-muted shadow-card">
                        Belum ada hasil latih - jalankan pelatihan di atas terlebih dahulu.
                    </div>
                @endif
            @endif
        </div>
    </div>
</x-layouts.app>
