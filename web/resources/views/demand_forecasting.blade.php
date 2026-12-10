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
    $ensembleWeights = [];

    if (is_array($forecastMetrics ?? null)) {
        foreach (['arima', 'lstm', 'ensemble'] as $modelKey) {
            if (is_array($forecastMetrics[$modelKey] ?? null)) {
                $metricsByModel[$modelKey] = $forecastMetrics[$modelKey];
            }
        }

        $ensembleWeights = is_array($forecastMetrics['ensemble_weights'] ?? null) ? $forecastMetrics['ensemble_weights'] : [];
    }

    $arimaOrder = $trainResult['arima_order'] ?? [];
    $weights = $trainResult['ensemble_weights'] ?? [];
    $resultMetrics = $trainResult['metrics'] ?? [];
    $sampleDates = $trainResult['forecasts']['dates'] ?? [];
    $sampleValues = $trainResult['forecasts']['y_ensemble'] ?? [];

    $fmt = fn ($value) => is_numeric($value) ? number_format((float) $value, 2, ',', '.') : '—';
@endphp

<x-layouts.app title="Demand Forecasting">
    <div class="mx-auto max-w-[1600px] px-4 pb-28 pt-6 sm:px-6 lg:px-8">
        <div>
            <h1 class="font-display text-[28px] leading-[33.6px] tracking-[-0.7px] text-ink">Demand Forecasting</h1>
            <p class="pt-1 text-sm leading-[20.3px] text-muted">Latih model ARIMA-LSTM untuk {{ $facilityName }} dengan data permintaan yang telah dibersihkan.</p>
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
                    <h2 class="font-display text-lg font-bold text-ink">Parameter pelatihan</h2>
                    <p class="pt-1 text-sm text-muted">Pelatihan berjalan langsung dan memakan waktu 30–60 detik. Jangan tutup halaman saat melatih.</p>

                    <form method="POST" action="{{ route('demand-forecasting.train') }}" class="grid gap-4 pt-4 sm:grid-cols-2 lg:grid-cols-4" x-data="{ submitting: false }" @submit.prevent="submitting = true; $el.submit()">
                        @csrf

                        <div>
                            <label for="horizon" class="text-xs font-semibold uppercase tracking-wide text-muted">Horizon</label>
                            <select id="horizon" name="horizon" class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink">
                                @foreach ([7, 14, 28] as $option)
                                    <option value="{{ $option }}" @selected((int) $fieldValue('horizon') === $option)>{{ $option }} hari</option>
                                @endforeach
                            </select>
                            @error('horizon')
                                <p class="pt-2 text-sm text-danger">{{ $message }}</p>
                            @enderror
                        </div>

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

                        <div class="flex items-end">
                            <button type="submit" :disabled="submitting" class="inline-flex h-11 items-center justify-center gap-2 rounded-control bg-brand-strong px-4 text-xs font-semibold text-white transition-colors hover:bg-ink disabled:cursor-not-allowed disabled:opacity-60">
                                <span x-show="!submitting" class="inline-flex items-center gap-2">
                                    <x-fas-chart-line class="size-[17px]" />
                                    Latih model
                                </span>
                                <span x-show="submitting" x-cloak class="inline-flex items-center gap-2">
                                    <x-fas-circle-notch class="size-[17px] animate-spin" />
                                    Melatih… 30–60 detik, jangan tutup halaman
                                </span>
                            </button>
                        </div>
                    </form>
                </section>

                @if ($trainResult)
                    <section class="mt-6 rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card" aria-label="Hasil pelatihan terakhir">
                        <h2 class="font-display text-lg font-bold text-ink">Hasil pelatihan</h2>

                        <dl class="grid gap-3 pt-4 text-sm sm:grid-cols-2 lg:grid-cols-4">
                            <div>
                                <dt class="text-xs font-semibold uppercase tracking-wide text-muted">Order ARIMA</dt>
                                <dd class="pt-1 font-semibold text-ink">
                                    p={{ $arimaOrder['p'] ?? '-' }}, d={{ $arimaOrder['d'] ?? '-' }}, q={{ $arimaOrder['q'] ?? '-' }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-xs font-semibold uppercase tracking-wide text-muted">AIC / BIC</dt>
                                <dd class="pt-1 font-semibold text-ink">{{ $fmt($arimaOrder['AIC'] ?? null) }} / {{ $fmt($arimaOrder['BIC'] ?? null) }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs font-semibold uppercase tracking-wide text-muted">Bobot ensemble</dt>
                                <dd class="pt-1 font-semibold text-ink">wA {{ $fmt($weights['wA'] ?? null) }} / wL {{ $fmt($weights['wL'] ?? null) }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs font-semibold uppercase tracking-wide text-muted">Metode</dt>
                                <dd class="pt-1 font-semibold text-ink">{{ $weights['method'] ?? '-' }}</dd>
                            </div>
                        </dl>

                        @if (! empty($resultMetrics))
                            <h3 class="pt-6 text-sm font-bold text-ink">Metrik</h3>
                            <div class="overflow-x-auto pt-2">
                                <table class="w-full text-left text-sm">
                                    <caption class="sr-only">Metrik per model hasil pelatihan</caption>
                                    <thead>
                                        <tr class="border-b-[0.667px] border-line text-muted">
                                            <th scope="col" class="py-2 pe-4 font-semibold">Model</th>
                                            <th scope="col" class="py-2 pe-4 font-semibold">MAE</th>
                                            <th scope="col" class="py-2 pe-4 font-semibold">RMSE</th>
                                            <th scope="col" class="py-2 pe-4 font-semibold">MAPE kondisional</th>
                                            <th scope="col" class="py-2 pe-4 font-semibold">WAPE</th>
                                            <th scope="col" class="py-2 pe-4 font-semibold">Coverage</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach (['arima' => 'ARIMA', 'lstm' => 'LSTM', 'ensemble' => 'Ensemble'] as $key => $label)
                                            @if (! empty($resultMetrics[$key]))
                                                <tr class="border-b-[0.667px] border-line/60">
                                                    <th scope="row" class="py-2 pe-4 font-medium text-ink">{{ $label }}</th>
                                                    <td class="py-2 pe-4 text-muted">{{ $fmt($resultMetrics[$key]['mae'] ?? null) }}</td>
                                                    <td class="py-2 pe-4 text-muted">{{ $fmt($resultMetrics[$key]['rmse'] ?? null) }}</td>
                                                    <td class="py-2 pe-4 text-muted">{{ $fmt($resultMetrics[$key]['mape_conditional'] ?? null) }}</td>
                                                    <td class="py-2 pe-4 text-muted">{{ $fmt($resultMetrics[$key]['wape'] ?? null) }}</td>
                                                    <td class="py-2 text-muted">{{ $fmt($resultMetrics[$key]['mape_coverage'] ?? null) }}%</td>
                                                </tr>
                                            @endif
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif

                        @if (! empty($sampleDates) && ! empty($sampleValues))
                            <h3 class="pt-6 text-sm font-bold text-ink">Contoh peramalan (ensemble)</h3>
                            <ul class="grid gap-2 pt-2 text-sm sm:grid-cols-3">
                                @foreach (array_slice($sampleDates, 0, 3) as $index => $date)
                                    <li class="rounded-control border-[0.667px] border-line bg-canvas/60 p-3">
                                        <span class="font-semibold text-ink">{{ $date }}</span>
                                        <span class="text-muted">— {{ $fmt($sampleValues[$index] ?? null) }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </section>
                @endif

                <section class="mt-6" aria-label="Hasil evaluasi peramalan">
                    <h2 class="font-display text-lg font-bold text-ink">Evaluasi peramalan</h2>

                    @if (! empty($metricsByModel))
                        <div class="grid gap-4 pt-4 sm:grid-cols-2 lg:grid-cols-3">
                            @foreach (['arima' => 'ARIMA', 'lstm' => 'LSTM', 'ensemble' => 'Ensemble'] as $modelKey => $modelLabel)
                                @if (isset($metricsByModel[$modelKey]))
                                    <article class="rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card">
                                        <h3 class="font-display text-base font-bold text-ink">{{ $modelLabel }}</h3>
                                        <dl class="grid grid-cols-2 gap-x-4 gap-y-3 pt-4 text-sm">
                                            <div>
                                                <dt class="text-xs font-semibold uppercase tracking-wide text-muted">MAE</dt>
                                                <dd class="pt-1 font-semibold text-ink">{{ $fmt($metricsByModel[$modelKey]['mae'] ?? null) }}</dd>
                                            </div>
                                            <div>
                                                <dt class="text-xs font-semibold uppercase tracking-wide text-muted">RMSE</dt>
                                                <dd class="pt-1 font-semibold text-ink">{{ $fmt($metricsByModel[$modelKey]['rmse'] ?? null) }}</dd>
                                            </div>
                                            <div>
                                                <dt class="text-xs font-semibold uppercase tracking-wide text-muted">MAPE kondisional</dt>
                                                <dd class="pt-1 font-semibold text-ink">{{ $fmt($metricsByModel[$modelKey]['mape_conditional'] ?? null) }}</dd>
                                            </div>
                                            <div>
                                                <dt class="text-xs font-semibold uppercase tracking-wide text-muted">Cakupan</dt>
                                                <dd class="pt-1 font-semibold text-ink">{{ $fmt($metricsByModel[$modelKey]['mape_coverage'] ?? null) }}%</dd>
                                            </div>
                                            <div>
                                                <dt class="text-xs font-semibold uppercase tracking-wide text-muted">WAPE</dt>
                                                <dd class="pt-1 font-semibold text-ink">{{ $fmt($metricsByModel[$modelKey]['wape'] ?? null) }}</dd>
                                            </div>
                                            <div>
                                                <dt class="text-xs font-semibold uppercase tracking-wide text-muted">MASE</dt>
                                                <dd class="pt-1 font-semibold text-ink">{{ $fmt($metricsByModel[$modelKey]['mase'] ?? null) }}</dd>
                                            </div>
                                        </dl>
                                    </article>
                                @endif
                            @endforeach
                        </div>

                        @if (! empty($ensembleWeights))
                            <p class="pt-4 text-sm text-muted">
                                Bobot ensemble: wA {{ $fmt($ensembleWeights['wA'] ?? null) }} / wL {{ $fmt($ensembleWeights['wL'] ?? null) }} ({{ $ensembleWeights['method'] ?? '-' }})
                            </p>
                        @endif

                        <div class="pt-6">
                            <x-forecast-chart :payload="$forecastChartPayload" />
                        </div>
                    @else
                        <div class="mt-4 rounded-card border-[0.667px] border-line bg-surface p-6 text-sm text-muted shadow-card">
                            Belum ada hasil latih — jalankan pelatihan di atas terlebih dahulu.
                        </div>
                    @endif
                </section>
            @endif
        </div>
    </div>
</x-layouts.app>
