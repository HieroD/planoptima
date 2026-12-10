@php
    $errorBag = session('errors')?->getBag('default');
    $initialStep = 1;

    if ($errorBag !== null) {
        foreach ($errorBag->keys() as $key) {
            if (str_starts_with($key, 'processes.')) {
                $segment = explode('.', $key)[2] ?? '';

                $initialStep = match ($segment) {
                    'name', 'operation_type' => 1,
                    'alpha', 'beta' => 2,
                    'rho', 'tau_ut', 'tau_bt', 't_ut', 't_bt', 't_set' => 3,
                    'Mmin', 'Mmax', 'Lmin', 'Lmax', 'Lm', 'Mlabor', 'Rmin', 'Rmax', 'Tmax' => 4,
                    'CMdaily', 'CLdaily', 'train_n_samples', 'train_splits' => 5,
                    default => 1,
                };
                break;
            }

            if (in_array($key, ['Rmin', 'Rmax', 'Tmax'], true)) {
                $initialStep = 4;
                break;
            }

            if (in_array($key, ['CLdaily', 'name', 'train_n_samples', 'train_splits', 'config'], true)) {
                $initialStep = 5;
                break;
            }
        }
    }

    $oldProcesses = old('processes');
    $displayProcesses = [];

    for ($i = 0; $i < $processCount; $i++) {
        $prefill = $processes[$i] ?? [];
        $old = is_array($oldProcesses) && isset($oldProcesses[$i]) && is_array($oldProcesses[$i]) ? $oldProcesses[$i] : [];
        $displayProcesses[$i] = array_merge($prefill, $old);
    }

    $oldGlobals = [
        'name' => old('name', $globals['name'] ?? 'butter-bun-line'),
        'change_reason' => old('change_reason', $globals['change_reason'] ?? ''),
        'CLdaily' => old('CLdaily', $globals['CLdaily'] ?? ''),
        'Tmax' => old('Tmax', $globals['Tmax'] ?? ''),
        'Rmin' => old('Rmin', $globals['Rmin'] ?? ''),
        'Rmax' => old('Rmax', $globals['Rmax'] ?? ''),
        'train_n_samples' => old('train_n_samples', $globals['train_n_samples'] ?? ''),
        'train_splits' => old('train_splits', $globals['train_splits'] ?? ''),
    ];

    $operationTypes = [
        'l' => 'Pekerja saja (l)',
        'lom' => 'Pekerja per mesin (lom)',
        'lmi' => 'Mesin per pekerja (lmi)',
    ];

    $field = function (int $index, string $name) use ($displayProcesses) {
        $value = $displayProcesses[$index][$name] ?? '';
        return is_scalar($value) ? (string) $value : '';
    };
@endphp

<x-layouts.app title="Konfigurasi Pabrik">
    <div class="mx-auto max-w-[1600px] px-4 pb-28 pt-6 sm:px-6 lg:px-8">
        <div>
            <h1 class="font-display text-[28px] leading-[33.6px] tracking-[-0.7px] text-ink">Konfigurasi Pabrik</h1>
            <p class="pt-1 text-sm leading-[20.3px] text-muted">
                Atur proses, kapasitas, batasan sumber daya, dan biaya untuk {{ $facilityName }}.
                @if ($configVersion !== null)
                    Versi aktif saat ini: <span class="font-semibold text-ink">v{{ $configVersion }}</span>.
                @endif
            </p>
        </div>

        <div class="pt-6">
            @if (! empty($configWarning))
                <div class="mb-6 rounded-card border-[0.667px] border-danger/30 bg-danger-soft p-4 text-sm text-danger" role="alert">
                    {{ $configWarning }}
                </div>
            @endif

            @if ($errorBag?->has('config'))
                <div class="mb-6 rounded-card border-[0.667px] border-danger/30 bg-danger-soft p-4 text-sm text-danger" role="alert">
                    <ul class="list-disc ps-5">
                        @foreach ($errorBag->get('config') as $message)
                            <li>{{ $message }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if (session('config_success'))
                <div class="mb-6 rounded-card border-[0.667px] border-line bg-surface p-4 text-sm text-ink" role="status">
                    <p class="font-semibold">{{ session('config_success') }}</p>
                    @if (session('staffings_warning'))
                        <p class="pt-1 text-muted">{{ session('staffings_warning') }}</p>
                    @elseif (session('staffings_count') !== null)
                        <p class="pt-1 text-muted">Kombinasi staffing layak: {{ number_format((int) session('staffings_count'), 0, ',', '.') }}.</p>
                        @php $sample = session('staffings_sample'); @endphp
                        @if (is_array($sample) && isset($sample[0]) && is_array($sample[0]))
                            <p class="pt-1 text-muted">
                                Contoh xl: [{{ implode(', ', array_map(fn ($v) => is_numeric($v) ? (string) (int) $v : '—', is_array($sample[0]['xl'] ?? null) ? $sample[0]['xl'] : [])) }}]
                                · xm: [{{ implode(', ', array_map(fn ($v) => is_numeric($v) ? (string) (int) $v : '—', is_array($sample[0]['xm'] ?? null) ? $sample[0]['xm'] : [])) }}]
                            </p>
                        @endif
                    @endif
                </div>
            @elseif (session('staffings_warning'))
                <div class="mb-6 rounded-card border-[0.667px] border-danger/30 bg-danger-soft p-4 text-sm text-danger" role="alert">
                    {{ session('staffings_warning') }}
                </div>
            @endif

            <form method="POST" action="{{ route('konfigurasi-pabrik.store') }}"
                  x-data="{
                      step: {{ $initialStep }},
                      submitting: false,
                      ratioIndex: 0,
                      ratioFor(index) {
                          const aEl = document.querySelector('input[name=\"processes[' + index + '][alpha]\"]');
                          const bEl = document.querySelector('input[name=\"processes[' + index + '][beta]\"]');
                          const out = document.getElementById('ratio-' + index);
                          if (! out) return;
                          const a = parseFloat(aEl ? aEl.value : '');
                          const b = parseFloat(bEl ? bEl.value : '');
                          if (! isFinite(a) || ! isFinite(b) || a === 0) { out.textContent = '—'; return; }
                          out.textContent = (b / a).toFixed(4).replace(/\.?0+$/, '');
                      },
                  }"
                  @submit.prevent="submitting = true; $el.submit()">

                @csrf

                <div class="mb-6 flex flex-wrap gap-2" role="tablist" aria-label="Langkah konfigurasi">
                    @foreach (['1. Tipe Proses', '2. Konversi Material', '3. Waktu &amp; Kapasitas', '4. Batasan Sumber Daya', '5. Biaya'] as $stepLabel)
                        @php $stepNum = $loop->index + 1; @endphp
                        <button type="button" role="tab"
                                class="inline-flex h-11 items-center justify-center gap-2 rounded-control border-[0.667px] px-4 text-xs font-semibold transition-colors"
                                :class="step === {{ $stepNum }} ? 'border-brand-strong bg-brand-strong text-white' : 'border-line bg-canvas text-ink hover:bg-surface'"
                                @click="step = {{ $stepNum }}"
                                :aria-selected="step === {{ $stepNum }}">
                            {{ $stepLabel }}
                        </button>
                    @endforeach
                </div>

                <section x-show="step === 1" x-cloak class="rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card" aria-label="Langkah 1: Tipe proses">
                    <h2 class="font-display text-lg font-bold text-ink">1. Tipe Proses</h2>
                    <p class="pt-1 text-sm text-muted">Setiap proses memakai satu tipe operasi: pekerja saja (l), pekerja per mesin (lom), atau mesin per pekerja (lmi).</p>

                    <div class="mt-4 space-y-4">
                        @foreach ($displayProcesses as $i => $process)
                            <div class="rounded-control border-[0.667px] border-line bg-canvas/60 p-4">
                                <div class="flex flex-wrap items-center gap-3">
                                    <span class="grid size-7 place-items-center rounded-full bg-brand-strong font-display text-xs font-bold text-white">{{ $i + 1 }}</span>
                                    <label for="proc-{{ $i }}-name" class="text-xs font-semibold uppercase tracking-wide text-muted">Nama proses <span class="text-danger" aria-hidden="true">*</span></label>
                                    <input id="proc-{{ $i }}-name" type="text" name="processes[{{ $i }}][name]" value="{{ $field($i, 'name') }}" class="w-full max-w-sm rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink sm:w-auto">
                                </div>
                                @error("processes.{$i}.name")
                                    <p class="pt-2 text-sm text-danger">{{ $message }}</p>
                                @enderror

                                <div class="grid gap-2 pt-3 sm:grid-cols-3" role="radiogroup" aria-label="Tipe operasi proses {{ $i + 1 }}">
                                    @foreach ($operationTypes as $value => $label)
                                        <label class="flex cursor-pointer items-start gap-3 rounded-control border-[0.667px] border-line bg-canvas p-3">
                                            <input type="radio" name="processes[{{ $i }}][operation_type]" value="{{ $value }}" class="mt-1 size-4 accent-brand-strong" @checked(($displayProcesses[$i]['operation_type'] ?? 'l') === $value)>
                                            <span class="text-sm text-ink">{{ $label }}</span>
                                        </label>
                                    @endforeach
                                </div>
                                @error("processes.{$i}.operation_type")
                                    <p class="pt-2 text-sm text-danger">{{ $message }}</p>
                                @enderror
                            </div>
                        @endforeach
                    </div>
                </section>

                <section x-show="step === 2" x-cloak class="rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card" aria-label="Langkah 2: Konversi material">
                    <h2 class="font-display text-lg font-bold text-ink">2. Konversi Material</h2>
                    <p class="pt-1 text-sm text-muted">Alpha = jumlah input, beta = jumlah output. Rasio konversi = beta / alpha.</p>

                    <div class="mt-4 space-y-4">
                        @foreach ($displayProcesses as $i => $process)
                            <div class="rounded-control border-[0.667px] border-line bg-canvas/60 p-4">
                                <p class="text-sm font-semibold text-ink">P{{ $i + 1 }} — {{ $process['name'] ?? '' }}</p>
                                <div class="grid gap-4 pt-3 sm:grid-cols-3">
                                    <div>
                                        <label for="proc-{{ $i }}-alpha" class="text-xs font-semibold uppercase tracking-wide text-muted">Alpha (input) <span class="text-danger" aria-hidden="true">*</span></label>
                                        <input id="proc-{{ $i }}-alpha" type="text" inputmode="numeric" name="processes[{{ $i }}][alpha]" value="{{ $field($i, 'alpha') }}" @input="ratioFor({{ $i }})" class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink">
                                        @error("processes.{$i}.alpha")
                                            <p class="pt-2 text-sm text-danger">{{ $message }}</p>
                                        @enderror
                                    </div>
                                    <div>
                                        <label for="proc-{{ $i }}-beta" class="text-xs font-semibold uppercase tracking-wide text-muted">Beta (output) <span class="text-danger" aria-hidden="true">*</span></label>
                                        <input id="proc-{{ $i }}-beta" type="text" inputmode="numeric" name="processes[{{ $i }}][beta]" value="{{ $field($i, 'beta') }}" @input="ratioFor({{ $i }})" class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink">
                                        @error("processes.{$i}.beta")
                                            <p class="pt-2 text-sm text-danger">{{ $message }}</p>
                                        @enderror
                                    </div>
                                    <div>
                                        <span class="text-xs font-semibold uppercase tracking-wide text-muted">Rasio beta/alpha</span>
                                        <p id="ratio-{{ $i }}" class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas/60 px-3 py-2 text-sm font-semibold text-ink">{{ $field($i, 'alpha') !== '' && $field($i, 'beta') !== '' && is_numeric($field($i, 'alpha')) && (float) $field($i, 'alpha') != 0 && is_numeric($field($i, 'beta')) ? rtrim(rtrim(number_format((float) $field($i, 'beta') / (float) $field($i, 'alpha'), 4, '.', ''), '0'), '.') : '—' }}</p>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </section>

                <section x-show="step === 3" x-cloak class="rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card" aria-label="Langkah 3: Waktu dan kapasitas">
                    <h2 class="font-display text-lg font-bold text-ink">3. Waktu &amp; Kapasitas</h2>
                    <p class="pt-1 text-sm text-muted">Laju proses (rho), pemilih transfer tau, dan waktu transfer/setup per proses.</p>

                    <div class="mt-4 space-y-4">
                        @foreach ($displayProcesses as $i => $process)
                            <div class="rounded-control border-[0.667px] border-line bg-canvas/60 p-4">
                                <p class="text-sm font-semibold text-ink">P{{ $i + 1 }} — {{ $process['name'] ?? '' }}</p>
                                <div class="grid gap-4 pt-3 sm:grid-cols-3 lg:grid-cols-4">
                                    <div>
                                        <label for="proc-{{ $i }}-rho" class="text-xs font-semibold uppercase tracking-wide text-muted">Rho (laju) <span class="text-danger" aria-hidden="true">*</span></label>
                                        <input id="proc-{{ $i }}-rho" type="text" inputmode="decimal" name="processes[{{ $i }}][rho]" value="{{ $field($i, 'rho') }}" class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink">
                                        @error("processes.{$i}.rho")
                                            <p class="pt-2 text-sm text-danger">{{ $message }}</p>
                                        @enderror
                                    </div>
                                    <div>
                                        <label for="proc-{{ $i }}-tau-ut" class="text-xs font-semibold uppercase tracking-wide text-muted">Tau unit (0/1) <span class="text-danger" aria-hidden="true">*</span></label>
                                        <input id="proc-{{ $i }}-tau-ut" type="text" inputmode="numeric" name="processes[{{ $i }}][tau_ut]" value="{{ $field($i, 'tau_ut') }}" class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink">
                                        @error("processes.{$i}.tau_ut")
                                            <p class="pt-2 text-sm text-danger">{{ $message }}</p>
                                        @enderror
                                    </div>
                                    <div>
                                        <label for="proc-{{ $i }}-tau-bt" class="text-xs font-semibold uppercase tracking-wide text-muted">Tau batch (0/1) <span class="text-danger" aria-hidden="true">*</span></label>
                                        <input id="proc-{{ $i }}-tau-bt" type="text" inputmode="numeric" name="processes[{{ $i }}][tau_bt]" value="{{ $field($i, 'tau_bt') }}" class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink">
                                        @error("processes.{$i}.tau_bt")
                                            <p class="pt-2 text-sm text-danger">{{ $message }}</p>
                                        @enderror
                                    </div>
                                    <div>
                                        <label for="proc-{{ $i }}-t-set" class="text-xs font-semibold uppercase tracking-wide text-muted">Waktu setup (t_set) <span class="text-danger" aria-hidden="true">*</span></label>
                                        <input id="proc-{{ $i }}-t-set" type="text" inputmode="decimal" name="processes[{{ $i }}][t_set]" value="{{ $field($i, 't_set') }}" class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink">
                                        @error("processes.{$i}.t_set")
                                            <p class="pt-2 text-sm text-danger">{{ $message }}</p>
                                        @enderror
                                    </div>
                                    <div>
                                        <label for="proc-{{ $i }}-t-ut" class="text-xs font-semibold uppercase tracking-wide text-muted">Waktu transfer unit <span class="text-danger" aria-hidden="true">*</span></label>
                                        <input id="proc-{{ $i }}-t-ut" type="text" inputmode="decimal" name="processes[{{ $i }}][t_ut]" value="{{ $field($i, 't_ut') }}" class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink">
                                        @error("processes.{$i}.t_ut")
                                            <p class="pt-2 text-sm text-danger">{{ $message }}</p>
                                        @enderror
                                    </div>
                                    <div>
                                        <label for="proc-{{ $i }}-t-bt" class="text-xs font-semibold uppercase tracking-wide text-muted">Waktu transfer batch <span class="text-danger" aria-hidden="true">*</span></label>
                                        <input id="proc-{{ $i }}-t-bt" type="text" inputmode="decimal" name="processes[{{ $i }}][t_bt]" value="{{ $field($i, 't_bt') }}" class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink">
                                        @error("processes.{$i}.t_bt")
                                            <p class="pt-2 text-sm text-danger">{{ $message }}</p>
                                        @enderror
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </section>

                <section x-show="step === 4" x-cloak class="rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card" aria-label="Langkah 4: Batasan sumber daya">
                    <h2 class="font-display text-lg font-bold text-ink">4. Batasan Sumber Daya</h2>
                    <p class="pt-1 text-sm text-muted">Minimum/maksimum mesin dan pekerja per proses, koefisien Lm/Mlabor, serta Rmin/Rmax/Tmax global.</p>

                    <div class="grid gap-4 pt-4 sm:grid-cols-3">
                        <div>
                            <label for="Rmin" class="text-xs font-semibold uppercase tracking-wide text-muted">Rmin <span class="text-danger" aria-hidden="true">*</span></label>
                            <input id="Rmin" type="text" inputmode="numeric" name="Rmin" value="{{ $oldGlobals['Rmin'] }}" class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink">
                            @error('Rmin')
                                <p class="pt-2 text-sm text-danger">{{ $message }}</p>
                            @enderror
                        </div>
                        <div>
                            <label for="Rmax" class="text-xs font-semibold uppercase tracking-wide text-muted">Rmax <span class="text-danger" aria-hidden="true">*</span></label>
                            <input id="Rmax" type="text" inputmode="numeric" name="Rmax" value="{{ $oldGlobals['Rmax'] }}" class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink">
                            @error('Rmax')
                                <p class="pt-2 text-sm text-danger">{{ $message }}</p>
                            @enderror
                        </div>
                        <div>
                            <label for="Tmax" class="text-xs font-semibold uppercase tracking-wide text-muted">Tmax (jam) <span class="text-danger" aria-hidden="true">*</span></label>
                            <input id="Tmax" type="text" inputmode="decimal" name="Tmax" value="{{ $oldGlobals['Tmax'] }}" class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink">
                            @error('Tmax')
                                <p class="pt-2 text-sm text-danger">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    <div class="mt-4 space-y-4">
                        @foreach ($displayProcesses as $i => $process)
                            <div class="rounded-control border-[0.667px] border-line bg-canvas/60 p-4">
                                <p class="text-sm font-semibold text-ink">P{{ $i + 1 }} — {{ $process['name'] ?? '' }}</p>
                                <div class="grid gap-4 pt-3 sm:grid-cols-3 lg:grid-cols-6">
                                    @foreach ([
                                        ['Mmin', 'Mesin min'],
                                        ['Mmax', 'Mesin max'],
                                        ['Lmin', 'Pekerja min'],
                                        ['Lmax', 'Pekerja max'],
                                        ['Lm', 'Lm (pekerja/mesin)'],
                                        ['Mlabor', 'Mlabor (mesin/pekerja)'],
                                    ] as [$fieldName, $fieldLabel])
                                        <div>
                                            <label for="proc-{{ $i }}-{{ $fieldName }}" class="text-xs font-semibold uppercase tracking-wide text-muted">{{ $fieldLabel }} <span class="text-danger" aria-hidden="true">*</span></label>
                                            <input id="proc-{{ $i }}-{{ $fieldName }}" type="text" inputmode="numeric" name="processes[{{ $i }}][{{ $fieldName }}]" value="{{ $field($i, $fieldName) }}" class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink">
                                            @error("processes.{$i}.{$fieldName}")
                                                <p class="pt-2 text-sm text-danger">{{ $message }}</p>
                                            @enderror
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    </div>
                </section>

                <section x-show="step === 5" x-cloak class="rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card" aria-label="Langkah 5: Biaya">
                    <h2 class="font-display text-lg font-bold text-ink">5. Biaya</h2>
                    <p class="pt-1 text-sm text-muted">Biaya per proses dan biaya pekerja global. Menyimpan selalu melatih ulang model — termasuk perubahan biaya saja.</p>

                    <div class="grid gap-4 pt-4 sm:grid-cols-2">
                        <div>
                            <label for="name" class="text-xs font-semibold uppercase tracking-wide text-muted">Nama konfigurasi <span class="text-danger" aria-hidden="true">*</span></label>
                            <input id="name" type="text" name="name" value="{{ $oldGlobals['name'] }}" class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink">
                            @error('name')
                                <p class="pt-2 text-sm text-danger">{{ $message }}</p>
                            @enderror
                        </div>
                        <div>
                            <label for="change_reason" class="text-xs font-semibold uppercase tracking-wide text-muted">Alasan perubahan</label>
                            <input id="change_reason" type="text" name="change_reason" value="{{ $oldGlobals['change_reason'] }}" class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink">
                            @error('change_reason')
                                <p class="pt-2 text-sm text-danger">{{ $message }}</p>
                            @enderror
                        </div>
                        <div>
                            <label for="CLdaily" class="text-xs font-semibold uppercase tracking-wide text-muted">CLdaily (upah/pekerja/hari) <span class="text-danger" aria-hidden="true">*</span></label>
                            <input id="CLdaily" type="text" inputmode="decimal" name="CLdaily" value="{{ $oldGlobals['CLdaily'] }}" class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink">
                            @error('CLdaily')
                                <p class="pt-2 text-sm text-danger">{{ $message }}</p>
                            @enderror
                        </div>
                        <div>
                            <label for="train_n_samples" class="text-xs font-semibold uppercase tracking-wide text-muted">Train samples (100–100000) <span class="text-danger" aria-hidden="true">*</span></label>
                            <input id="train_n_samples" type="text" inputmode="numeric" name="train_n_samples" value="{{ $oldGlobals['train_n_samples'] }}" class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink">
                            @error('train_n_samples')
                                <p class="pt-2 text-sm text-danger">{{ $message }}</p>
                            @enderror
                        </div>
                        <div class="sm:col-span-2">
                            <label for="train_splits" class="text-xs font-semibold uppercase tracking-wide text-muted">Train splits (pisahkan koma, desimal titik) <span class="text-danger" aria-hidden="true">*</span></label>
                            <input id="train_splits" type="text" name="train_splits" value="{{ $oldGlobals['train_splits'] }}" placeholder="0.25, 0.5, 0.75" class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink">
                            <p class="pt-1 text-xs text-muted">Contoh: 0.25, 0.5 — setiap nilai harus di antara 0 dan 1.</p>
                            @error('train_splits')
                                <p class="pt-2 text-sm text-danger">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    <div class="mt-4 space-y-4">
                        @foreach ($displayProcesses as $i => $process)
                            <div class="rounded-control border-[0.667px] border-line bg-canvas/60 p-4">
                                <div class="grid gap-4 sm:grid-cols-3">
                                    <div>
                                        <label for="proc-{{ $i }}-CMdaily" class="text-xs font-semibold uppercase tracking-wide text-muted">P{{ $i + 1 }} CMdaily <span class="text-danger" aria-hidden="true">*</span></label>
                                        <input id="proc-{{ $i }}-CMdaily" type="text" inputmode="decimal" name="processes[{{ $i }}][CMdaily]" value="{{ $field($i, 'CMdaily') }}" class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink">
                                        @error("processes.{$i}.CMdaily")
                                            <p class="pt-2 text-sm text-danger">{{ $message }}</p>
                                        @enderror
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    <div class="mt-6 rounded-control border-[0.667px] border-danger/30 bg-danger-soft p-4 text-sm text-danger" role="alert">
                        <p class="font-semibold">Peringatan: menyimpan melatih ulang model.</p>
                        <p class="pt-1">Setelah disimpan, layanan akan melatih ulang beberapa menit — jangan tutup halaman ini. Perubahan biaya saja pun tetap melatih ulang model secara penuh; tidak ada penyimpanan biaya-tanpa-latihan. Perubahan di langkah ini tetap melatih ulang.</p>
                    </div>
                </section>

                <div class="mt-6 flex flex-wrap items-center gap-3">
                    <button type="button" x-show="step > 1" x-cloak @click="step--" class="inline-flex h-11 items-center justify-center gap-2 rounded-control border-[0.667px] border-line bg-canvas px-4 text-xs font-semibold text-ink transition-colors hover:bg-surface">
                        Sebelumnya
                    </button>
                    <button type="button" x-show="step < 5" x-cloak @click="step++" class="inline-flex h-11 items-center justify-center gap-2 rounded-control border-[0.667px] border-line bg-canvas px-4 text-xs font-semibold text-ink transition-colors hover:bg-surface">
                        Berikutnya
                    </button>
                    <button type="submit" x-show="step === 5" x-cloak :disabled="submitting" class="inline-flex h-11 items-center justify-center gap-2 rounded-control bg-brand-strong px-4 text-xs font-semibold text-white transition-colors hover:bg-ink disabled:cursor-not-allowed disabled:opacity-60">
                        <span x-show="!submitting" class="inline-flex items-center gap-2">
                            <x-fas-industry class="size-[17px]" />
                            Simpan konfigurasi
                        </span>
                        <span x-show="submitting" x-cloak class="inline-flex items-center gap-2">
                            <x-fas-circle-notch class="size-[17px] animate-spin" />
                            Menyimpan + melatih ulang… beberapa menit, jangan tutup halaman
                        </span>
                    </button>
                    <p class="text-sm text-muted">Draf hanya tersimpan sementara di halaman ini (hilang saat dimuat ulang).</p>
                </div>
            </form>
        </div>
    </div>
</x-layouts.app>
