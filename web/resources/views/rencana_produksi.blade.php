@php
    use Illuminate\Support\Carbon;

    $errorBag = session('errors')?->getBag('default');

    // $defaults comes from ProductionPlanController (config-driven).
    $fieldValue = fn (string $field, mixed $default = '') => old($field, $default);

    $fmtValue = fn ($value) => is_numeric($value) ? number_format((float) $value, 0, ',', '.') : '—';
    $fmtDecimal = fn ($value) => is_numeric($value) ? number_format((float) $value, 2, ',', '.') : '—';

    $todayLabel = Carbon::now()->locale('id')->translatedFormat('d M Y');
    $planErrors = $errorBag?->get('plan', []) ?? [];
    $initialSource = (string) old('target_source', 'forecast');
    $noForecast = $initialSource === 'forecast' && ($initialPreview ?? null) === null;
@endphp

<x-layouts.app title="Rencana Produksi">
    <div class="mx-auto max-w-[1600px] px-4 pb-28 pt-6 sm:px-6 lg:px-8">
        <div>
            <h1 class="font-display text-[28px] leading-[33.6px] tracking-[-0.7px] text-ink">Rencana Produksi</h1>
            <p class="pt-1 text-sm leading-[20.3px] text-muted">Tentukan parameter dan batasan sebelum menjalankan optimasi.</p>
        </div>

        <div class="pt-6">
            @if (! empty($planErrors))
                <div class="mb-6 rounded-card border-[0.667px] border-danger/30 bg-danger-soft p-4 text-sm text-danger" role="alert">
                    <ul class="list-disc ps-5">
                        @foreach ($planErrors as $message)
                            <li>{{ $message }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form method="POST" action="{{ route('rencana-produksi.store') }}" x-data="{
                source: @js($initialSource),
                submitting: false,
                previewLoading: false,
                previewResult: @js($initialPreview ?? null),
                previewError: @js($noForecast ? 'Latih forecast dulu di Demand Forecasting.' : ''),
                previewTimer: null,
                manualTarget: @js((string) old('target_yield', '')),
                formatNumber(value) {
                    if (value === null || value === '' || value === undefined) return '—';
                    const parsed = Number(value);
                    return Number.isNaN(parsed) ? '—' : new Intl.NumberFormat('id-ID').format(parsed);
                },
                async preview() {
                    this.previewLoading = true;
                    this.previewError = '';
                    this.previewResult = null;
                    const numberOrNull = (value) => {
                        const trimmed = String(value ?? '').trim();
                        if (trimmed === '') return null;
                        const parsed = Number(trimmed.replace(',', '.'));
                        return Number.isNaN(parsed) ? null : parsed;
                    };
                    const form = this.$el;
                    const payload = {
                        S: numberOrNull(form.elements.S.value),
                        I: numberOrNull(form.elements.I.value),
                        batch: numberOrNull(form.elements.batch.value),
                        alpha: numberOrNull(form.elements.alpha.value),
                        forecast_horizon: numberOrNull(form.elements.forecast_horizon.value),
                    };
                    try {
                        const response = await fetch(@js(route('rencana-produksi.preview')), {
                            method: 'POST',
                            headers: {
                                'Accept': 'application/json',
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name=&quot;csrf-token&quot;]').content,
                            },
                            body: JSON.stringify(payload),
                        });
                        const data = await response.json();
                        if (! response.ok) {
                            this.previewError = data.message || 'Latih forecast dulu di Demand Forecasting.';
                            return;
                        }
                        this.previewResult = data;
                    } catch (error) {
                        this.previewError = 'Latih forecast dulu di Demand Forecasting.';
                    } finally {
                        this.previewLoading = false;
                    }
                },
                queuePreview() {
                    if (this.source !== 'forecast') return;
                    clearTimeout(this.previewTimer);
                    this.previewTimer = setTimeout(() => this.preview(), 400);
                },
            }" @submit.prevent="submitting = true; $el.submit()">

                @csrf

                <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_340px]">
                    <div class="grid min-w-0 gap-6">
                        <section class="flex gap-[15px] rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card" aria-label="Identitas skenario">
                            <span class="grid size-[34px] shrink-0 place-items-center rounded-[9px] bg-brand font-display text-sm font-bold text-white" aria-hidden="true">1</span>

                            <div class="min-w-0 flex-1">
                                <h2 class="font-display text-lg leading-[23.4px] tracking-[-0.25px] text-ink">Identitas Skenario</h2>
                                <p class="pt-1 text-xs leading-[17.4px] text-muted">Informasi dasar rencana produksi.</p>

                                <div class="grid gap-x-5 gap-y-4 pt-6 sm:grid-cols-2">
                                    <div>
                                        <label for="name" class="text-sm font-semibold text-ink">Nama Skenario <span class="text-danger" aria-hidden="true">*</span></label>
                                        <input id="name" type="text" name="name" required value="{{ $fieldValue('name') }}" class="mt-2 block h-11 w-full rounded-[12px] border-[0.667px] border-line bg-surface px-3 text-sm text-ink">
                                        @error('name')
                                            <p class="pt-2 text-sm text-danger">{{ $message }}</p>
                                        @enderror
                                    </div>

                                    <div>
                                        <span class="text-sm font-semibold text-ink">Tanggal Mulai</span>
                                        <div class="relative mt-2">
                                            <x-fas-calendar-days class="pointer-events-none absolute left-3 top-1/2 size-[17px] -translate-y-1/2 text-muted" />
                                            <input type="text" readonly value="{{ $todayLabel }}" class="block h-11 w-full rounded-[12px] border-[0.667px] border-line bg-surface ps-9 pe-3 text-sm text-ink" aria-label="Tanggal mulai (hari ini)">
                                        </div>
                                    </div>

                                    <div>
                                        <span class="text-sm font-semibold text-ink">Lini Produk</span>
                                        <div class="mt-2 flex h-11 items-center justify-between gap-2 rounded-[12px] border-[0.667px] border-line bg-surface px-3" aria-label="Lini produk aktif: {{ $lineName }}">
                                            <span class="truncate text-sm text-ink">{{ $lineName }}</span>
                                            <x-fas-chevron-down class="size-4 shrink-0 text-muted" />
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </section>

                        <section class="flex gap-[15px] rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card" aria-label="Mode target produksi">
                            <span class="grid size-[34px] shrink-0 place-items-center rounded-[9px] bg-brand font-display text-sm font-bold text-white" aria-hidden="true">2</span>

                            <div class="min-w-0 flex-1">
                                <h2 class="font-display text-lg leading-[23.4px] tracking-[-0.25px] text-ink">Mode Target Produksi</h2>
                                <p class="pt-1 text-xs leading-[17.4px] text-muted">Pilih sumber target yang ingin dioptimalkan.</p>

                                <div class="grid gap-3 pt-6" role="radiogroup" aria-label="Sumber target">
                                    <label class="flex cursor-pointer items-start gap-3 rounded-[12px] border-2 border-solid p-[15px] transition-colors focus-within:ring-2 focus-within:ring-brand/60"
                                        :class="source === 'forecast' ? 'border-brand bg-canvas/30' : 'border-line bg-surface'">
                                        <input type="radio" name="target_source" value="forecast" class="peer sr-only" :checked="source === 'forecast'" @change="source = 'forecast'; previewResult = null; previewError = ''">
                                        <span class="relative mt-0.5 grid size-[18px] shrink-0 place-items-center rounded-[9px] border-[0.667px] border-brand bg-surface" aria-hidden="true">
                                            <span x-show="source === 'forecast'" class="size-[10px] rounded-[5px] bg-brand"></span>
                                        </span>
                                        <span class="min-w-0 flex-1">
                                            <span class="block font-display text-xs font-semibold text-ink">Gunakan Hasil Forecasting (Otomatis)</span>
                                            <span class="block pt-[3px] text-[10px] leading-[14.5px] text-muted">Rekomendasi ensemble dari forecast terakhir di Demand Forecasting.</span>
                                            <span class="block pt-[3px] font-display font-bold text-brand">
                                                <span class="text-[22px] leading-[normal]" x-text="formatNumber(previewResult?.Q_star_batch)"></span>
                                                <span class="text-[10px]">unit</span>
                                            </span>
                                        </span>
                                        <span x-show="source === 'forecast'" class="shrink-0 rounded-[20px] border-[0.667px] border-line bg-canvas px-[9px] py-1 text-[10px] font-bold text-brand-strong">Direkomendasikan</span>
                                    </label>

                                    <label class="flex cursor-pointer items-start gap-3 rounded-[12px] border-2 border-solid p-[15px] transition-colors focus-within:ring-2 focus-within:ring-brand/60"
                                        :class="source === 'manual' ? 'border-brand bg-canvas/30' : 'border-line bg-surface'">
                                        <input type="radio" name="target_source" value="manual" class="peer sr-only" :checked="source === 'manual'" @change="source = 'manual'; previewResult = null; previewError = ''">
                                        <span class="relative mt-0.5 grid size-[18px] shrink-0 place-items-center rounded-[9px] border-[0.667px] border-line bg-surface" aria-hidden="true">
                                            <span x-show="source === 'manual'" class="size-[10px] rounded-[5px] bg-brand"></span>
                                        </span>
                                        <span class="min-w-0 flex-1">
                                            <span class="block font-display text-xs font-semibold text-ink">Tentukan Target Manual (Override)</span>
                                            <span class="block pt-[3px] text-[10px] leading-[14.5px] text-muted">Masukkan target sesuai kebutuhan operasional. Alasan wajib diisi untuk audit.</span>
                                        </span>
                                    </label>
                                </div>

                                @error('target_source')
                                    <p class="pt-2 text-sm text-danger">{{ $message }}</p>
                                @enderror

                                <div x-show="source === 'forecast'" class="pt-6">
                                    <p class="text-sm font-semibold text-ink">Parameter konversi Q*</p>

                                    <div class="grid gap-x-5 gap-y-4 pt-4 sm:grid-cols-2 lg:grid-cols-5">
                                        <div>
                                            <label for="S" class="text-sm font-semibold text-ink">Buffer stock (S)</label>
                                            <input id="S" type="text" inputmode="decimal" name="S" @input="queuePreview()" value="{{ $fieldValue('S', $defaults['S']) }}" class="mt-2 block h-11 w-full rounded-[12px] border-[0.667px] border-line bg-surface px-3 text-sm text-ink">
                                            @error('S')
                                                <p class="pt-2 text-sm text-danger">{{ $message }}</p>
                                            @enderror
                                        </div>

                                        <div>
                                            <label for="I" class="text-sm font-semibold text-ink">Inventori (I)</label>
                                            <input id="I" type="text" inputmode="decimal" name="I" @input="queuePreview()" value="{{ $fieldValue('I', $defaults['I']) }}" class="mt-2 block h-11 w-full rounded-[12px] border-[0.667px] border-line bg-surface px-3 text-sm text-ink">
                                            @error('I')
                                                <p class="pt-2 text-sm text-danger">{{ $message }}</p>
                                            @enderror
                                        </div>

                                        <div>
                                            <label for="batch" class="text-sm font-semibold text-ink">Ukuran batch</label>
                                            <input id="batch" type="text" inputmode="numeric" name="batch" @input="queuePreview()" placeholder="Kosongkan untuk deterministik" value="{{ $fieldValue('batch', $defaults['batch']) }}" class="mt-2 block h-11 w-full rounded-[12px] border-[0.667px] border-line bg-surface px-3 text-sm text-ink">
                                            @error('batch')
                                                <p class="pt-2 text-sm text-danger">{{ $message }}</p>
                                            @enderror
                                        </div>

                                        <div>
                                            <label for="alpha" class="text-sm font-semibold text-ink">Alpha (0–1)</label>
                                            <input id="alpha" type="text" inputmode="decimal" name="alpha" @input="queuePreview()" value="{{ str_replace('.', ',', (string) $fieldValue('alpha', $defaults['alpha'])) }}" class="mt-2 block h-11 w-full rounded-[12px] border-[0.667px] border-line bg-surface px-3 text-sm text-ink">
                                            @error('alpha')
                                                <p class="pt-2 text-sm text-danger">{{ $message }}</p>
                                            @enderror
                                        </div>

                                        <div>
                                            <label for="forecast_horizon" class="text-sm font-semibold text-ink">Horizon (hari)</label>
                                            <input id="forecast_horizon" type="text" inputmode="numeric" name="forecast_horizon" @input="queuePreview()" value="{{ $fieldValue('forecast_horizon', $defaults['forecast_horizon']) }}" class="mt-2 block h-11 w-full rounded-[12px] border-[0.667px] border-line bg-surface px-3 text-sm text-ink">
                                            @error('forecast_horizon')
                                                <p class="pt-2 text-sm text-danger">{{ $message }}</p>
                                            @enderror
                                        </div>
                                    </div>

                                    <div class="flex flex-wrap items-center gap-3 pt-4">
                                        <button type="button" @click="preview()" :disabled="previewLoading" class="inline-flex h-11 items-center justify-center gap-2 rounded-[12px] border-[0.667px] border-line bg-canvas px-4 text-xs font-semibold text-ink transition-colors hover:bg-surface disabled:cursor-not-allowed disabled:opacity-60">
                                            <span x-show="!previewLoading" class="inline-flex items-center gap-2">Pratinjau target</span>
                                            <span x-show="previewLoading" x-cloak class="inline-flex items-center gap-2">
                                                <x-fas-circle-notch class="size-[17px] animate-spin" />
                                                Menghitung...
                                            </span>
                                        </button>
                                        <p class="text-sm text-muted">Diperbarui otomatis saat parameter berubah. Pratinjau hanya perkiraan - nilai formulir yang dikirim saat membuat rencana.</p>
                                    </div>

                                    <div x-show="previewError" x-cloak class="mt-4 rounded-[12px] border-[0.667px] border-danger/30 bg-danger-soft p-4 text-sm text-danger" role="alert">
                                        <span x-text="previewError"></span>
                                        <a href="{{ route('demand-forecasting.index') }}" class="font-semibold underline">Ke Demand Forecasting</a>
                                    </div>

                                    <dl x-show="previewResult" x-cloak class="grid gap-3 pt-4 text-sm sm:grid-cols-2 lg:grid-cols-4">
                                        <div class="rounded-[12px] border-[0.667px] border-line bg-canvas/60 p-3">
                                            <dt class="text-xs font-semibold text-muted">Permintaan (Dhat)</dt>
                                            <dd class="pt-1 font-semibold text-ink" x-text="formatNumber(previewResult?.Dhat)"></dd>
                                        </div>
                                        <div class="rounded-[12px] border-[0.667px] border-line bg-canvas/60 p-3">
                                            <dt class="text-xs font-semibold text-muted">e_alpha</dt>
                                            <dd class="pt-1 font-semibold text-ink" x-text="formatNumber(previewResult?.e_alpha)"></dd>
                                        </div>
                                        <div class="rounded-[12px] border-[0.667px] border-line bg-canvas/60 p-3">
                                            <dt class="text-xs font-semibold text-muted">Q* deterministik</dt>
                                            <dd class="pt-1 font-semibold text-ink" x-text="formatNumber(previewResult?.Q_star_deterministic)"></dd>
                                        </div>
                                        <div class="rounded-[12px] border-[0.667px] border-line bg-canvas/60 p-3">
                                            <dt class="text-xs font-semibold text-muted">Q* batch</dt>
                                            <dd class="pt-1 font-semibold text-ink" x-text="formatNumber(previewResult?.Q_star_batch)"></dd>
                                        </div>
                                    </dl>
                                </div>

                                <div x-show="source === 'manual'" class="grid gap-x-5 gap-y-4 pt-6 sm:grid-cols-2">
                                    <div>
                                        <label for="target_yield" class="text-sm font-semibold text-ink">Target hasil (unit) <span class="text-danger" aria-hidden="true">*</span></label>
                                        <input id="target_yield" type="text" inputmode="numeric" name="target_yield" x-model="manualTarget" value="{{ $fieldValue('target_yield') }}" class="mt-2 block h-11 w-full rounded-[12px] border-[0.667px] border-line bg-surface px-3 text-sm text-ink">
                                        @error('target_yield')
                                            <p class="pt-2 text-sm text-danger">{{ $message }}</p>
                                        @enderror
                                    </div>

                                    <div>
                                        <label for="manual_reason" class="text-sm font-semibold text-ink">Alasan <span class="text-danger" aria-hidden="true">*</span></label>
                                        <textarea id="manual_reason" name="manual_reason" rows="3" class="mt-2 block w-full rounded-[12px] border-[0.667px] border-line bg-surface px-3 py-2 text-sm text-ink">{{ $fieldValue('manual_reason') }}</textarea>
                                        @error('manual_reason')
                                            <p class="pt-2 text-sm text-danger">{{ $message }}</p>
                                        @enderror
                                    </div>
                                </div>
                            </div>
                        </section>

                        <section class="flex gap-[15px] rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card" aria-label="Batasan operasional">
                            <span class="grid size-[34px] shrink-0 place-items-center rounded-[9px] bg-brand font-display text-sm font-bold text-white" aria-hidden="true">3</span>

                            <div class="min-w-0 flex-1">
                                <h2 class="font-display text-lg leading-[23.4px] tracking-[-0.25px] text-ink">Batasan Operasional</h2>
                                <p class="pt-1 text-xs leading-[17.4px] text-muted">Atur kapasitas yang tersedia untuk skenario ini. Batasan dibaca dari konfigurasi lini dan diubah di <a href="{{ route('konfigurasi-pabrik.index') }}" class="font-semibold text-brand-strong underline-offset-2 hover:underline">Konfigurasi Pabrik</a>.</p>

                                <div class="grid gap-x-5 gap-y-4 pt-6 sm:grid-cols-3">
                                    <div>
                                        <span class="text-sm font-semibold text-ink">Maks. Jam Operasi</span>
                                        <input type="text" readonly value="{{ $constraints !== null ? $fmtDecimal($constraints['Tmax'] ?? null).' jam' : 'Tidak tersedia' }}" aria-label="Maksimum jam operasi" class="mt-2 block h-11 w-full rounded-[12px] border-[0.667px] border-line bg-surface px-3 text-sm text-ink">
                                    </div>

                                    <div>
                                        <span class="text-sm font-semibold text-ink">Bahan Baku Minimum</span>
                                        <input type="text" readonly value="{{ $constraints !== null ? $fmtValue($constraints['Rmin'] ?? null) : 'Tidak tersedia' }}" aria-label="Bahan baku minimum" class="mt-2 block h-11 w-full rounded-[12px] border-[0.667px] border-line bg-surface px-3 text-sm text-ink">
                                    </div>

                                    <div>
                                        <span class="text-sm font-semibold text-ink">Bahan Baku Maksimum</span>
                                        <input type="text" readonly value="{{ $constraints !== null ? $fmtValue($constraints['Rmax'] ?? null) : 'Tidak tersedia' }}" aria-label="Bahan baku maksimum" class="mt-2 block h-11 w-full rounded-[12px] border-[0.667px] border-line bg-surface px-3 text-sm text-ink">
                                    </div>
                                </div>

                                @if ($constraints === null)
                                    <p class="pt-4 text-sm text-muted">Tidak tersedia - layanan simulasi tidak dapat dijangkau. Formulir tetap dapat dipakai.</p>
                                @endif
                            </div>
                        </section>
                    </div>

                    <aside class="rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card lg:sticky lg:top-24" aria-label="Ringkasan parameter">
                        <h2 class="font-display text-lg leading-[23.4px] tracking-[-0.25px] text-ink">Ringkasan Parameter</h2>
                        <p class="pt-1 text-xs leading-[17.4px] text-muted">Periksa sebelum optimasi.</p>

                        <div class="mt-4 rounded-[12px] border-[0.667px] border-line bg-canvas p-4">
                            <p class="text-[10px] leading-[14.5px] text-muted">Target produksi</p>
                            <p class="pt-1 font-display font-bold text-ink">
                                <span x-show="source === 'forecast'" class="text-[22px] leading-[normal]" x-text="formatNumber(previewResult?.Q_star_batch)"></span>
                                <span x-show="source === 'manual'" x-cloak class="text-[22px] leading-[normal]" x-text="formatNumber(manualTarget)"></span>
                                <span class="text-[10px] font-normal text-muted">unit</span>
                            </p>
                            <p x-show="source === 'forecast'" class="pt-1 text-[10px] font-bold text-brand-strong">ARIMA-LSTM</p>
                            <p x-show="source === 'manual'" x-cloak class="pt-1 text-[10px] font-bold text-brand-strong">Manual</p>
                        </div>

                        <dl class="grid gap-3 pt-4 text-xs">
                            <div class="flex items-center justify-between gap-3">
                                <dt class="inline-flex items-center gap-2 text-muted"><x-fas-calendar-days class="size-[17px]" /> Mulai produksi</dt>
                                <dd class="font-semibold text-ink">{{ $todayLabel }}</dd>
                            </div>
                            <div class="flex items-center justify-between gap-3">
                                <dt class="inline-flex items-center gap-2 text-muted"><x-fas-clock class="size-[17px]" /> Jam operasi maks.</dt>
                                <dd class="font-semibold text-ink">{{ $constraints !== null ? $fmtDecimal($constraints['Tmax'] ?? null).' jam' : '—' }}</dd>
                            </div>
                            <div class="flex items-center justify-between gap-3">
                                <dt class="inline-flex items-center gap-2 text-muted"><x-fas-users class="size-[17px]" /> Pekerja tersedia</dt>
                                <dd class="font-semibold text-ink">{{ $workerCapacity !== null ? number_format($workerCapacity, 0, ',', '.').' orang' : '—' }}</dd>
                            </div>
                            <div class="flex items-center justify-between gap-3">
                                <dt class="inline-flex items-center gap-2 text-muted"><x-fas-gear class="size-[17px]" /> Mesin siap</dt>
                                <dd class="font-semibold text-ink">{{ $machineCapacity !== null ? number_format($machineCapacity, 0, ',', '.').' unit' : '—' }}</dd>
                            </div>
                        </dl>

                        <button type="submit" :disabled="submitting" class="mt-5 inline-flex h-11 w-full items-center justify-center gap-2 rounded-[12px] bg-brand-strong px-4 text-xs font-semibold text-white transition-colors hover:bg-ink disabled:cursor-not-allowed disabled:opacity-60">
                            <span x-show="!submitting" class="inline-flex items-center gap-2">
                                <x-fas-wand-magic-sparkles class="size-[17px]" />
                                Jalankan Optimasi
                            </span>
                            <span x-show="submitting" x-cloak class="inline-flex items-center gap-2">
                                <x-fas-circle-notch class="size-[17px] animate-spin" />
                                Menjalankan optimasi... jangan tutup halaman
                            </span>
                        </button>
                        <p class="pt-3 text-center text-[10px] leading-[14.5px] text-muted">Optimasi berjalan langsung dan bisa memakan waktu beberapa menit.</p>
                    </aside>
                </div>
            </form>
        </div>
    </div>
</x-layouts.app>
