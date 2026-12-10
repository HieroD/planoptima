@php
    use Illuminate\Support\Carbon;

    $facilityName = config('planoptima.facility_name');
    $errorBag = session('errors')?->getBag('default');

    // $defaults comes from ProductionPlanController (config-driven).
    $fieldValue = fn (string $field, mixed $default = '') => old($field, $default);

    $fmtValue = fn ($value) => is_numeric($value) ? number_format((float) $value, 0, ',', '.') : '—';
    $fmtDecimal = fn ($value) => is_numeric($value) ? number_format((float) $value, 2, ',', '.') : '—';

    $todayLabel = Carbon::now()->locale('id')->translatedFormat('d M Y');
    $planErrors = $errorBag?->get('plan', []) ?? [];
    $initialSource = (string) old('target_source', 'forecast');
@endphp

<x-layouts.app title="Rencana Produksi">
    <div class="mx-auto max-w-[1600px] px-4 pb-28 pt-6 sm:px-6 lg:px-8">
        <div>
            <h1 class="font-display text-[28px] leading-[33.6px] tracking-[-0.7px] text-ink">Rencana Produksi</h1>
            <p class="pt-1 text-sm leading-[20.3px] text-muted">Tentukan target produksi untuk {{ $facilityName }} — dari forecast atau manual.</p>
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

            <form method="POST" action="{{ route('rencana-produksi.store') }}" class="grid gap-6" x-data="{
                source: @js($initialSource),
                submitting: false,
                previewLoading: false,
                previewResult: null,
                previewError: '',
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
                                'X-CSRF-TOKEN': document.querySelector(\'meta[name="csrf-token"]\').content,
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
            }" @submit.prevent="submitting = true; $el.submit()">

                @csrf

                <section class="rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card" aria-label="Identitas skenario">
                    <h2 class="font-display text-lg font-bold text-ink">Identitas skenario</h2>

                    <div class="grid gap-4 pt-4 sm:grid-cols-3">
                        <div>
                            <label for="name" class="text-xs font-semibold uppercase tracking-wide text-muted">Nama skenario <span class="text-danger" aria-hidden="true">*</span></label>
                            <input id="name" type="text" name="name" required value="{{ $fieldValue('name') }}" class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink">
                            @error('name')
                                <p class="pt-2 text-sm text-danger">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <span class="text-xs font-semibold uppercase tracking-wide text-muted">Tanggal</span>
                            <input type="text" readonly value="{{ $todayLabel }}" class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas/60 px-3 py-2 text-sm text-muted" aria-label="Tanggal hari ini">
                        </div>

                        <div>
                            <span class="text-xs font-semibold uppercase tracking-wide text-muted">Fasilitas</span>
                            <input type="text" readonly value="{{ $facilityName }}" class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas/60 px-3 py-2 text-sm text-muted" aria-label="Nama fasilitas">
                        </div>
                    </div>
                </section>

                <section class="rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card" aria-label="Sumber target">
                    <h2 class="font-display text-lg font-bold text-ink">Sumber target</h2>
                    <p class="pt-1 text-sm text-muted">Otomatis memakai konversi forecast mingguan; manual memakai target dan alasan yang Anda masukkan.</p>

                    <div class="grid gap-2 pt-4 sm:grid-cols-2" role="radiogroup" aria-label="Sumber target">
                        <label class="flex cursor-pointer items-start gap-3 rounded-control border-[0.667px] border-line bg-canvas/60 p-4" :class="source === 'forecast' ? 'border-brand-strong' : ''">
                            <input type="radio" name="target_source" value="forecast" class="mt-1 size-4 accent-brand-strong" :checked="source === 'forecast'" @change="source = 'forecast'; previewResult = null; previewError = ''">
                            <span>
                                <span class="block text-sm font-semibold text-ink">Otomatis (forecast)</span>
                                <span class="block pt-1 text-sm text-muted">Target dihitung dari forecast dengan buffer S, inventori I, dan kuantil alpha.</span>
                            </span>
                        </label>

                        <label class="flex cursor-pointer items-start gap-3 rounded-control border-[0.667px] border-line bg-canvas/60 p-4" :class="source === 'manual' ? 'border-brand-strong' : ''">
                            <input type="radio" name="target_source" value="manual" class="mt-1 size-4 accent-brand-strong" :checked="source === 'manual'" @change="source = 'manual'; previewResult = null; previewError = ''">
                            <span>
                                <span class="block text-sm font-semibold text-ink">Manual</span>
                                <span class="block pt-1 text-sm text-muted">Target ditentukan sendiri; alasan wajib diisi untuk audit.</span>
                            </span>
                        </label>
                    </div>

                    @error('target_source')
                        <p class="pt-2 text-sm text-danger">{{ $message }}</p>
                    @enderror

                    <div x-show="source === 'forecast'" class="pt-6">
                        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
                            <div>
                                <label for="S" class="text-xs font-semibold uppercase tracking-wide text-muted">Buffer stock (S)</label>
                                <input id="S" type="text" inputmode="decimal" name="S" value="{{ $fieldValue('S', $defaults['S']) }}" class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink">
                                @error('S')
                                    <p class="pt-2 text-sm text-danger">{{ $message }}</p>
                                @enderror
                            </div>

                            <div>
                                <label for="I" class="text-xs font-semibold uppercase tracking-wide text-muted">Inventori (I)</label>
                                <input id="I" type="text" inputmode="decimal" name="I" value="{{ $fieldValue('I', $defaults['I']) }}" class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink">
                                @error('I')
                                    <p class="pt-2 text-sm text-danger">{{ $message }}</p>
                                @enderror
                            </div>

                            <div>
                                <label for="batch" class="text-xs font-semibold uppercase tracking-wide text-muted">Ukuran batch</label>
                                <input id="batch" type="text" inputmode="numeric" name="batch" placeholder="Kosongkan untuk deterministik" value="{{ $fieldValue('batch', $defaults['batch']) }}" class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink">
                                @error('batch')
                                    <p class="pt-2 text-sm text-danger">{{ $message }}</p>
                                @enderror
                            </div>

                            <div>
                                <label for="alpha" class="text-xs font-semibold uppercase tracking-wide text-muted">Alpha (0–1)</label>
                                <input id="alpha" type="text" inputmode="decimal" name="alpha" value="{{ str_replace('.', ',', (string) $fieldValue('alpha', $defaults['alpha'])) }}" class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink">
                                @error('alpha')
                                    <p class="pt-2 text-sm text-danger">{{ $message }}</p>
                                @enderror
                            </div>

                            <div>
                                <label for="forecast_horizon" class="text-xs font-semibold uppercase tracking-wide text-muted">Horizon (hari)</label>
                                <input id="forecast_horizon" type="text" inputmode="numeric" name="forecast_horizon" value="{{ $fieldValue('forecast_horizon', $defaults['forecast_horizon']) }}" class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink">
                                @error('forecast_horizon')
                                    <p class="pt-2 text-sm text-danger">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center gap-3 pt-4">
                            <button type="button" @click="preview()" :disabled="previewLoading" class="inline-flex h-11 items-center justify-center gap-2 rounded-control border-[0.667px] border-line bg-canvas px-4 text-xs font-semibold text-ink transition-colors hover:bg-surface disabled:cursor-not-allowed disabled:opacity-60">
                                <span x-show="!previewLoading" class="inline-flex items-center gap-2">Pratinjau target</span>
                                <span x-show="previewLoading" x-cloak class="inline-flex items-center gap-2">
                                    <x-fas-circle-notch class="size-[17px] animate-spin" />
                                    Menghitung…
                                </span>
                            </button>
                            <p class="text-sm text-muted">Pratinjau hanya perkiraan — nilai formulir yang dikirim saat membuat rencana.</p>
                        </div>

                        <div x-show="previewError" x-cloak class="mt-4 rounded-control border-[0.667px] border-danger/30 bg-danger-soft p-4 text-sm text-danger" role="alert">
                            <span x-text="previewError"></span>
                            <a href="{{ route('demand-forecasting.index') }}" class="font-semibold underline">Ke Demand Forecasting</a>
                        </div>

                        <dl x-show="previewResult" x-cloak class="grid gap-3 pt-4 text-sm sm:grid-cols-2 lg:grid-cols-4">
                            <div class="rounded-control border-[0.667px] border-line bg-canvas/60 p-3">
                                <dt class="text-xs font-semibold uppercase tracking-wide text-muted">Permintaan (Dhat)</dt>
                                <dd class="pt-1 font-semibold text-ink" x-text="previewResult?.Dhat ?? '—'"></dd>
                            </div>
                            <div class="rounded-control border-[0.667px] border-line bg-canvas/60 p-3">
                                <dt class="text-xs font-semibold uppercase tracking-wide text-muted">e_alpha</dt>
                                <dd class="pt-1 font-semibold text-ink" x-text="previewResult?.e_alpha ?? '—'"></dd>
                            </div>
                            <div class="rounded-control border-[0.667px] border-line bg-canvas/60 p-3">
                                <dt class="text-xs font-semibold uppercase tracking-wide text-muted">Q* deterministik</dt>
                                <dd class="pt-1 font-semibold text-ink" x-text="previewResult?.Q_star_deterministic ?? '—'"></dd>
                            </div>
                            <div class="rounded-control border-[0.667px] border-line bg-canvas/60 p-3">
                                <dt class="text-xs font-semibold uppercase tracking-wide text-muted">Q* batch</dt>
                                <dd class="pt-1 font-semibold text-ink" x-text="previewResult?.Q_star_batch ?? '—'"></dd>
                            </div>
                        </dl>
                    </div>

                    <div x-show="source === 'manual'" class="grid gap-4 pt-6 sm:grid-cols-2">
                        <div>
                            <label for="target_yield" class="text-xs font-semibold uppercase tracking-wide text-muted">Target hasil (unit) <span class="text-danger" aria-hidden="true">*</span></label>
                            <input id="target_yield" type="text" inputmode="numeric" name="target_yield" value="{{ $fieldValue('target_yield') }}" class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink">
                            @error('target_yield')
                                <p class="pt-2 text-sm text-danger">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="manual_reason" class="text-xs font-semibold uppercase tracking-wide text-muted">Alasan <span class="text-danger" aria-hidden="true">*</span></label>
                            <textarea id="manual_reason" name="manual_reason" rows="3" class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink">{{ $fieldValue('manual_reason') }}</textarea>
                            @error('manual_reason')
                                <p class="pt-2 text-sm text-danger">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>
                </section>

                <section class="rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card" aria-label="Batas operasional">
                    <h2 class="font-display text-lg font-bold text-ink">Skor Batas Operasional</h2>
                    <p class="pt-1 text-sm text-muted">Batasan baca-saja dari konfigurasi lini{{ $constraints !== null ? '' : ' — tidak tersedia saat ini.' }}</p>

                    @if ($constraints !== null)
                        <dl class="grid gap-3 pt-4 text-sm sm:grid-cols-3">
                            <div class="rounded-control border-[0.667px] border-line bg-canvas/60 p-3">
                                <dt class="text-xs font-semibold uppercase tracking-wide text-muted">Tmax (jam)</dt>
                                <dd class="pt-1 font-semibold text-ink">{{ $fmtDecimal($constraints['Tmax'] ?? null) }}</dd>
                            </div>
                            <div class="rounded-control border-[0.667px] border-line bg-canvas/60 p-3">
                                <dt class="text-xs font-semibold uppercase tracking-wide text-muted">Rmin</dt>
                                <dd class="pt-1 font-semibold text-ink">{{ $fmtValue($constraints['Rmin'] ?? null) }}</dd>
                            </div>
                            <div class="rounded-control border-[0.667px] border-line bg-canvas/60 p-3">
                                <dt class="text-xs font-semibold uppercase tracking-wide text-muted">Rmax</dt>
                                <dd class="pt-1 font-semibold text-ink">{{ $fmtValue($constraints['Rmax'] ?? null) }}</dd>
                            </div>
                        </dl>
                    @else
                        <p class="pt-4 text-sm text-muted">Tidak tersedia — layanan simulasi tidak dapat dijangkau. Formulir tetap dapat dipakai.</p>
                    @endif
                </section>

                <div class="flex items-center gap-3">
                    <button type="submit" :disabled="submitting" class="inline-flex h-11 items-center justify-center gap-2 rounded-control bg-brand-strong px-4 text-xs font-semibold text-white transition-colors hover:bg-ink disabled:cursor-not-allowed disabled:opacity-60">
                        <span x-show="!submitting" class="inline-flex items-center gap-2">
                            <x-fas-clipboard-list class="size-[17px]" />
                            Buat rencana
                        </span>
                        <span x-show="submitting" x-cloak class="inline-flex items-center gap-2">
                            <x-fas-circle-notch class="size-[17px] animate-spin" />
                            Membuat rencana… jangan tutup halaman
                        </span>
                    </button>
                    <p class="text-sm text-muted">Optimasi berjalan langsung dan bisa memakan waktu beberapa menit.</p>
                </div>
            </form>
        </div>
    </div>
</x-layouts.app>
