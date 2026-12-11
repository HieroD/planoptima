@php
    $errorBag = session('errors')?->getBag('default');
    $initialStep = 1;
    $stepHasError = [1 => false, 2 => false, 3 => false, 4 => false, 5 => false];
    $stepLabels = [1 => 'Susun Stasiun', 2 => 'Konversi Material', 3 => 'Waktu & Kapasitas', 4 => 'Batasan Sumber Daya', 5 => 'Biaya'];

    if ($errorBag !== null) {
        $resolvedInitialStep = false;

        foreach ($errorBag->keys() as $key) {
            $stepForKey = match ($key) {
                'Rmin', 'Rmax', 'Tmax' => 4,
                'CLdaily', 'name', 'train_n_samples', 'train_splits', 'config' => 5,
                default => null,
            };

            if ($stepForKey === null && str_starts_with($key, 'processes.')) {
                $stepForKey = match (explode('.', $key)[2] ?? '') {
                    'name', 'operation_type' => 1,
                    'alpha', 'beta' => 2,
                    'rho', 'tau_ut', 'tau_bt', 't_ut', 't_bt', 't_set' => 3,
                    'Mmin', 'Mmax', 'Lmin', 'Lmax', 'Lm', 'Mlabor', 'Rmin', 'Rmax', 'Tmax' => 4,
                    'CMdaily', 'CLdaily', 'train_n_samples', 'train_splits' => 5,
                    default => 1,
                };
            }

            if ($stepForKey !== null) {
                $stepHasError[$stepForKey] = true;

                if (! $resolvedInitialStep) {
                    $initialStep = $stepForKey;
                    $resolvedInitialStep = true;
                }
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
        'l' => 'Tenaga Kerja Manual',
        'lom' => 'Pekerja Mengoperasikan Mesin',
        'lmi' => 'Mesin per Pekerja',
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
            <p class="pt-1 text-sm leading-[20.3px] text-muted">Atur alur proses, kapasitas, sumber daya, dan biaya operasional.</p>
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
                      ratioFor(index) {
                          const block = document.querySelector('[data-process-index=&quot;' + index + '&quot;]');
                          const out = block ? block.querySelector('[id^=&quot;ratio-&quot;]') : null;
                          if (! block || ! out) return;
                          const aEl = block.querySelector('input[name$=&quot;[alpha]&quot;]');
                          const bEl = block.querySelector('input[name$=&quot;[beta]&quot;]');
                          const a = parseFloat(aEl ? aEl.value : '');
                          const b = parseFloat(bEl ? bEl.value : '');
                          if (! isFinite(a) || ! isFinite(b) || a === 0) { out.textContent = '—'; return; }
                          out.textContent = (b / a).toFixed(4).replace(/\.?0+$/, '');
                      },
                      syncName(event, index) {
                          const value = event.target.value;
                          document.querySelectorAll('[data-process-index=&quot;' + index + '&quot;] [data-process-name], [data-process-index=&quot;' + index + '&quot;] [data-station-name]').forEach((el) => { el.textContent = value; });
                      },
                      badgeFor(index) {
                          const block = document.querySelector('[data-process-index=&quot;' + index + '&quot;]');
                          const radio = block ? block.querySelector('input[type=&quot;radio&quot;]:checked') : null;
                          const badge = block ? block.querySelector('[data-type-badge]') : null;
                          if (! radio || ! badge) return;
                          const labels = { l: 'Tenaga Kerja Manual', lom: 'Pekerja Mengoperasikan Mesin', lmi: 'Mesin per Pekerja' };
                          badge.textContent = labels[radio.value] || radio.value;
                          badge.classList.toggle('border-line', radio.value !== 'l');
                          badge.classList.toggle('text-brand-deep', radio.value !== 'l');
                          badge.classList.toggle('text-muted', radio.value === 'l');
                      },
                      toggleEdit(event) {
                          const row = event.currentTarget.closest('[data-process-index]');
                          const panel = row ? row.querySelector('[data-edit-panel]') : null;
                          if (! panel) return;
                          panel.classList.toggle('hidden');
                          event.currentTarget.setAttribute('aria-expanded', panel.classList.contains('hidden') ? 'false' : 'true');
                      },
                      dragStart(event, index) {
                          window.__konfigDrag = index;
                          if (event.dataTransfer) {
                              event.dataTransfer.effectAllowed = 'move';
                              try { event.dataTransfer.setData('text/plain', String(index)); } catch (e) {}
                          }
                      },
                      dropOn(event, target) {
                          event.preventDefault();
                          let from = window.__konfigDrag;
                          if ((from === undefined || from === null) && event.dataTransfer) {
                              const parsed = parseInt(event.dataTransfer.getData('text/plain'), 10);
                              from = isNaN(parsed) ? null : parsed;
                          }
                          window.__konfigDrag = null;
                          if (from === null || from === undefined || from === target) return;
                          document.querySelectorAll('[data-block-container]').forEach((container) => {
                              const blocks = [...container.querySelectorAll(':scope > [data-process-index]')];
                              const node = blocks[from];
                              if (! node || ! blocks[target]) return;
                              if (target < from) { container.insertBefore(node, blocks[target]); }
                              else { container.insertBefore(node, blocks[target].nextSibling); }
                          });
                          this.renumber();
                      },
                      renumberBlock(block, index) {
                          block.dataset.processIndex = index;
                          block.querySelectorAll('input, select, textarea').forEach((el) => {
                              if (el.name) el.name = el.name.replace(/processes\[(-?\d+|-i-)\]/, 'processes[' + index + ']');
                              if (el.id) el.id = el.id.replace(/proc--i--/, 'proc-' + index + '-').replace(/proc-\d+-/, 'proc-' + index + '-');
                              if (el.id && (el.id.endsWith('-alpha') || el.id.endsWith('-beta'))) el.setAttribute('@input', 'ratioFor(' + index + ')');
                              if (el.name && el.name.endsWith('[name]')) el.setAttribute('@input', 'syncName($event, ' + index + ')');
                              if (el.type === 'radio') el.setAttribute('@change', 'badgeFor(' + index + ')');
                          });
                          block.querySelectorAll('label[for]').forEach((label) => {
                              label.htmlFor = label.htmlFor.replace(/proc--i--/, 'proc-' + index + '-').replace(/proc-\d+-/, 'proc-' + index + '-');
                          });
                          const numEl = block.querySelector('[data-station-number]');
                          if (numEl) numEl.textContent = String(index + 1).padStart(2, '0');
                          const prefixEl = block.querySelector('[data-process-prefix]');
                          if (prefixEl) prefixEl.textContent = 'P' + (index + 1);
                          const nameInput = document.querySelector('input[name=&quot;processes[' + index + '][name]&quot;]');
                          if (nameInput) block.querySelectorAll('[data-process-name], [data-station-name]').forEach((el) => { el.textContent = nameInput.value; });
                          const ratioEl = block.querySelector('[id^=&quot;ratio-&quot;]');
                          if (ratioEl) ratioEl.id = 'ratio-' + index;
                          const group = block.querySelector('[role=&quot;radiogroup&quot;]');
                          if (group) group.setAttribute('aria-label', 'Tipe operasi proses ' + (index + 1));
                          const grip = block.querySelector('[data-drag-handle]');
                          if (grip) {
                              grip.setAttribute('@dragstart', 'dragStart($event, ' + index + ')');
                              grip.setAttribute('@drop', 'dropOn($event, ' + index + ')');
                          }
                          const editBtn = block.querySelector('[data-edit-button]');
                          if (editBtn) editBtn.setAttribute('aria-label', 'Ubah stasiun ' + (index + 1));
                          const delBtn = block.querySelector('[data-delete-button]');
                          if (delBtn) delBtn.setAttribute('aria-label', 'Hapus stasiun ' + (index + 1));
                      },
                      renumber() {
                          document.querySelectorAll('[data-block-container]').forEach((container) => {
                              container.querySelectorAll(':scope > [data-process-index]').forEach((block, index) => { this.renumberBlock(block, index); });
                          });
                          const count = document.querySelectorAll('#station-list > [data-process-index]').length;
                          const addBtn = document.getElementById('add-station-button');
                          if (addBtn) { addBtn.classList.toggle('hidden', count >= 6); addBtn.classList.toggle('inline-flex', count < 6); }
                          document.querySelectorAll('[data-delete-button]').forEach((btn) => { btn.disabled = count <= 1; });
                      },
                      addProcess() {
                          const count = document.querySelectorAll('#station-list > [data-process-index]').length;
                          if (count >= 6) return;
                          const template = document.getElementById('process-template');
                          if (! template) return;
                          [...template.content.children].forEach((child) => {
                              const container = document.querySelector('[data-block-container=&quot;' + child.dataset.processIndex + '&quot;]');
                              if (container) container.appendChild(child.cloneNode(true));
                          });
                          this.renumber();
                      },
                      removeProcess(event) {
                          const row = event.currentTarget.closest('[data-process-index]');
                          if (! row) return;
                          const count = document.querySelectorAll('#station-list > [data-process-index]').length;
                          if (count <= 1) return;
                          const index = row.dataset.processIndex;
                          document.querySelectorAll('[data-block-container]').forEach((container) => {
                              const block = container.querySelector(':scope > [data-process-index=&quot;' + index + '&quot;]');
                              if (block) block.remove();
                          });
                          this.renumber();
                      },
                  }"
                  @submit.prevent="submitting = true; $el.submit()">

                @csrf

                <nav aria-label="Langkah konfigurasi" class="sticky top-[72px] z-20 -mx-4 mb-6 border-b-[0.667px] border-line bg-surface px-4 py-3 shadow-card sm:-mx-6 sm:px-6 lg:-mx-8 lg:px-8">
                    <ol class="flex gap-2 overflow-x-auto whitespace-nowrap pb-1">
                        @foreach ($stepLabels as $stepNum => $stepLabel)
                            <li class="shrink-0">
                                <button type="button"
                                        @click="step = {{ $stepNum }}"
                                        :disabled="submitting"
                                        :aria-current="step === {{ $stepNum }} ? 'step' : false"
                                        aria-label="Langkah {{ $stepNum }}: {{ $stepLabel }}"
                                        class="inline-flex h-11 items-center gap-2 rounded-control border-[0.667px] border-line px-4 text-xs font-semibold transition-colors disabled:cursor-not-allowed disabled:opacity-60"
                                        :class="step === {{ $stepNum }} ? 'border-brand bg-brand text-white' : (step > {{ $stepNum }} ? 'border-line bg-brand-soft text-brand-deep' : 'bg-surface text-muted hover:bg-canvas')">
                                    <span class="relative grid size-6 shrink-0 place-items-center rounded-full border-[0.667px] text-[11px] font-bold"
                                          :class="step === {{ $stepNum }} ? 'border-white/60 bg-white/20 text-white' : (step > {{ $stepNum }} ? 'border-brand-mid bg-brand-soft text-brand-deep' : 'border-line bg-canvas text-muted')">
                                        <span x-show="step > {{ $stepNum }}" x-cloak>
                                            <x-fas-check class="size-3" />
                                        </span>
                                        <span x-show="step <= {{ $stepNum }}">{{ $stepNum }}</span>
                                        @if ($stepHasError[$stepNum])
                                            <span data-step-error="{{ $stepNum }}" class="absolute -right-0.5 -top-0.5 size-2.5 rounded-full border border-white bg-danger" aria-hidden="true"></span>
                                        @endif
                                    </span>
                                    <span>{{ $stepLabel }}</span>
                                    @if ($stepHasError[$stepNum])
                                        <span class="sr-only">(ada kesalahan)</span>
                                    @endif
                                </button>
                            </li>
                        @endforeach
                    </ol>
                    <div class="mt-2 h-1 overflow-hidden rounded-pill bg-line/60" aria-hidden="true">
                        <div class="h-full bg-brand transition-all" :style="'width: ' + (step / 5 * 100) + '%'"></div>
                    </div>
                </nav>

                <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_417px]">
                    <div class="min-w-0 space-y-6">
                        <section x-show="step === 1" x-cloak class="rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card" aria-label="Langkah 1: Tipe proses">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div>
                                    <h2 class="font-display text-lg leading-[23.4px] tracking-[-0.25px] text-ink">Susun Stasiun &amp; Tipe Proses</h2>
                                    <p class="pt-1 text-xs leading-[17.4px] text-muted">Seret stasiun untuk mengubah urutan proses produksi.</p>
                                </div>
                                <button type="button" id="add-station-button" @click="addProcess()" class="h-11 items-center justify-center gap-2 rounded-control bg-brand px-4 text-xs font-semibold text-white transition-colors hover:bg-brand-strong {{ $processCount >= 6 ? 'hidden' : 'inline-flex' }}">
                                    <x-fas-plus class="size-[17px]" />
                                    Tambah Stasiun
                                </button>
                            </div>

                            <div id="station-list" data-block-container="1" class="mt-4 space-y-[9px]">
                                @foreach ($displayProcesses as $i => $process)
                                    <div data-process-index="{{ $i }}" class="rounded-[12px] border-[0.667px] border-line bg-surface px-3 py-2.5">
                                        <div class="grid grid-cols-[22px_35px_minmax(0,1fr)_32px_32px] items-center">
                                            <span data-drag-handle draggable="true" @dragstart="dragStart($event, {{ $i }})" @dragover.prevent @drop="dropOn($event, {{ $i }})" class="cursor-grab text-muted" role="button" aria-label="Seret untuk mengubah urutan stasiun {{ $i + 1 }}" title="Seret untuk mengubah urutan">
                                                <x-fas-grip-vertical class="size-[19px]" />
                                            </span>
                                            <span data-station-number class="font-display text-[11px] font-bold text-brand-number">{{ str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT) }}</span>
                                            <span class="flex min-w-0 flex-wrap items-center gap-2.5">
                                                <span data-station-name class="text-[11px] font-bold text-ink">{{ $field($i, 'name') }}</span>
                                                <span data-type-badge class="rounded-[20px] border-[0.667px] px-[9px] py-1 text-[10px] font-bold leading-[14.5px] {{ ($displayProcesses[$i]['operation_type'] ?? 'l') === 'l' ? 'border-transparent text-muted' : 'border-line bg-canvas text-brand-deep' }}">{{ $operationTypes[$displayProcesses[$i]['operation_type'] ?? 'l'] }}</span>
                                            </span>
                                            <button type="button" data-edit-button @click="toggleEdit($event)" aria-expanded="false" aria-label="Ubah stasiun {{ $i + 1 }}" class="grid size-8 place-items-center justify-self-end rounded-control text-muted transition-colors hover:bg-canvas hover:text-ink">
                                                <x-fas-pen class="size-[17px]" />
                                            </button>
                                            <button type="button" data-delete-button @click="removeProcess($event)" aria-label="Hapus stasiun {{ $i + 1 }}" @disabled($processCount <= 1) class="grid size-8 place-items-center justify-self-end rounded-control text-muted transition-colors hover:bg-canvas hover:text-danger disabled:cursor-not-allowed disabled:opacity-40">
                                                <x-fas-trash class="size-[17px]" />
                                            </button>
                                        </div>

                                        <div data-edit-panel class="hidden pt-3">
                                            <label for="proc-{{ $i }}-name" class="text-xs font-semibold uppercase tracking-wide text-muted">Nama proses <span class="text-danger" aria-hidden="true">*</span></label>
                                            <input id="proc-{{ $i }}-name" type="text" name="processes[{{ $i }}][name]" value="{{ $field($i, 'name') }}" @input="syncName($event, {{ $i }})" class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink">
                                            @error("processes.{$i}.name")
                                                <p class="pt-2 text-sm text-danger">{{ $message }}</p>
                                            @enderror

                                            <div class="grid gap-2 pt-3 sm:grid-cols-3" role="radiogroup" aria-label="Tipe operasi proses {{ $i + 1 }}">
                                                @foreach ($operationTypes as $value => $label)
                                                    <label class="flex cursor-pointer items-start gap-3 rounded-control border-[0.667px] border-line bg-canvas p-3">
                                                        <input type="radio" name="processes[{{ $i }}][operation_type]" value="{{ $value }}" class="mt-1 size-4 accent-brand-strong" @checked(($displayProcesses[$i]['operation_type'] ?? 'l') === $value) @change="badgeFor({{ $i }})">
                                                        <span class="text-sm text-ink">{{ $label }}</span>
                                                    </label>
                                                @endforeach
                                            </div>
                                            @error("processes.{$i}.operation_type")
                                                <p class="pt-2 text-sm text-danger">{{ $message }}</p>
                                            @enderror
                                        </div>

                                        @error("processes.{$i}.name")
                                            <p class="pt-2 text-sm text-danger">{{ $message }}</p>
                                        @enderror
                                        @error("processes.{$i}.operation_type")
                                            <p class="pt-2 text-sm text-danger">{{ $message }}</p>
                                        @enderror
                                    </div>
                                @endforeach
                            </div>
                        </section>

                        <section x-show="step === 2" x-cloak class="rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card" aria-label="Langkah 2: Konversi material">
                            
                            <h2 class="pt-1 font-display text-lg leading-[23.4px] tracking-[-0.25px] text-ink">2. Konversi Material</h2>
                            <p class="pt-1 text-xs leading-[17.4px] text-muted">Alpha = jumlah input, beta = jumlah output. Rasio konversi = beta / alpha.</p>

                            <div data-block-container="2" class="mt-4 space-y-4">
                                @foreach ($displayProcesses as $i => $process)
                                    <div data-process-index="{{ $i }}" class="rounded-control border-[0.667px] border-line bg-canvas/60 p-4">
                                        <p class="text-sm font-semibold text-ink"><span data-process-prefix>P{{ $i + 1 }}</span> - <span data-process-name>{{ $process['name'] ?? '' }}</span></p>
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
                            
                            <h2 class="pt-1 font-display text-lg leading-[23.4px] tracking-[-0.25px] text-ink">3. Waktu &amp; Kapasitas</h2>
                            <p class="pt-1 text-xs leading-[17.4px] text-muted">Laju proses (rho), pemilih transfer tau, dan waktu transfer/setup per proses.</p>

                            <div data-block-container="3" class="mt-4 space-y-4">
                                @foreach ($displayProcesses as $i => $process)
                                    <div data-process-index="{{ $i }}" class="rounded-control border-[0.667px] border-line bg-canvas/60 p-4">
                                        <p class="text-sm font-semibold text-ink"><span data-process-prefix>P{{ $i + 1 }}</span> - <span data-process-name>{{ $process['name'] ?? '' }}</span></p>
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
                            
                            <h2 class="pt-1 font-display text-lg leading-[23.4px] tracking-[-0.25px] text-ink">4. Batasan Sumber Daya</h2>
                            <p class="pt-1 text-xs leading-[17.4px] text-muted">Minimum/maksimum mesin dan pekerja per proses, koefisien Lm/Mlabor, serta Rmin/Rmax global.</p>

                            <div class="grid gap-4 pt-4 sm:grid-cols-2">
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
                            </div>

                            <div data-block-container="4" class="mt-4 space-y-4">
                                @foreach ($displayProcesses as $i => $process)
                                    <div data-process-index="{{ $i }}" class="rounded-control border-[0.667px] border-line bg-canvas/60 p-4">
                                        <p class="text-sm font-semibold text-ink"><span data-process-prefix>P{{ $i + 1 }}</span> - <span data-process-name>{{ $process['name'] ?? '' }}</span></p>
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
                            
                            <h2 class="pt-1 font-display text-lg leading-[23.4px] tracking-[-0.25px] text-ink">5. Biaya</h2>
                            <p class="pt-1 text-xs leading-[17.4px] text-muted">Biaya per proses dan biaya pekerja global. Menyimpan selalu melatih ulang model - termasuk perubahan biaya saja.</p>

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
                                    <label for="train_n_samples" class="text-xs font-semibold uppercase tracking-wide text-muted">Train samples (100–100000) <span class="text-danger" aria-hidden="true">*</span></label>
                                    <input id="train_n_samples" type="text" inputmode="numeric" name="train_n_samples" value="{{ $oldGlobals['train_n_samples'] }}" class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink">
                                    @error('train_n_samples')
                                        <p class="pt-2 text-sm text-danger">{{ $message }}</p>
                                    @enderror
                                </div>
                                <div>
                                    <label for="train_splits" class="text-xs font-semibold uppercase tracking-wide text-muted">Train splits (pisahkan koma, desimal titik) <span class="text-danger" aria-hidden="true">*</span></label>
                                    <input id="train_splits" type="text" name="train_splits" value="{{ $oldGlobals['train_splits'] }}" placeholder="0.25, 0.5, 0.75" class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink">
                                    <p class="pt-1 text-xs text-muted">Contoh: 0.25, 0.5 - setiap nilai harus di antara 0 dan 1.</p>
                                    @error('train_splits')
                                        <p class="pt-2 text-sm text-danger">{{ $message }}</p>
                                    @enderror
                                </div>
                            </div>

                            <div data-block-container="5" class="mt-4 space-y-4">
                                @foreach ($displayProcesses as $i => $process)
                                    <div data-process-index="{{ $i }}" class="rounded-control border-[0.667px] border-line bg-canvas/60 p-4">
                                        <p class="text-sm font-semibold text-ink"><span data-process-prefix>P{{ $i + 1 }}</span> - <span data-process-name>{{ $process['name'] ?? '' }}</span></p>
                                        <div class="grid gap-4 pt-3 sm:grid-cols-3">
                                            <div>
                                                <label for="proc-{{ $i }}-CMdaily" class="text-xs font-semibold uppercase tracking-wide text-muted">CMdaily <span class="text-danger" aria-hidden="true">*</span></label>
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
                                <p class="pt-1">Setelah disimpan, layanan akan melatih ulang beberapa menit - jangan tutup halaman ini. Perubahan biaya saja pun tetap melatih ulang model secara penuh; tidak ada penyimpanan biaya-tanpa-latihan. Perubahan di langkah ini tetap melatih ulang.</p>
                            </div>
                        </section>
                    </div>

                    <aside class="min-w-0 space-y-[9px] self-start lg:sticky lg:top-24" aria-label="Ringkasan konfigurasi">
                        <section class="rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card" aria-labelledby="baseline-biaya-title">
                            <div class="flex items-start justify-between gap-3">
                                <div>
                                    <h2 id="baseline-biaya-title" class="font-display text-lg leading-[23.4px] tracking-[-0.25px] text-ink">Baseline Biaya</h2>
                                    <p class="pt-1 text-xs leading-[17.4px] text-muted">Nilai dasar untuk kalkulasi optimasi.</p>
                                </div>
                                <x-fas-wallet class="size-[19px] shrink-0 text-muted" />
                            </div>

                            <div class="space-y-4 pt-4">
                                <div>
                                    <label for="CLdaily" class="text-xs font-semibold text-ink">Upah Harian per Pekerja <span class="text-danger" aria-hidden="true">*</span></label>
                                    <input id="CLdaily" type="text" inputmode="decimal" name="CLdaily" value="{{ $oldGlobals['CLdaily'] }}" class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink">
                                    <p class="pt-1 text-[11px] leading-[16.5px] text-muted">Nilai dalam ribuan rupiah - 300 berarti Rp300.000 per pekerja per hari.</p>
                                    @error('CLdaily')
                                        <p class="pt-2 text-sm text-danger">{{ $message }}</p>
                                    @enderror
                                </div>
                                <div>
                                    <label for="Tmax" class="text-xs font-semibold text-ink">Durasi Standar per Hari (jam) <span class="text-danger" aria-hidden="true">*</span></label>
                                    <input id="Tmax" type="text" inputmode="decimal" name="Tmax" value="{{ $oldGlobals['Tmax'] }}" class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink">
                                    <p class="pt-1 text-[11px] leading-[16.5px] text-muted">Biaya tenaga kerja dihitung proporsional terhadap durasi operasi.</p>
                                    @error('Tmax')
                                        <p class="pt-2 text-sm text-danger">{{ $message }}</p>
                                    @enderror
                                </div>
                            </div>
                        </section>

                        <section class="rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card" aria-labelledby="versi-konfigurasi-title">
                            <div class="flex items-start gap-3">
                                <span class="grid size-9 shrink-0 place-items-center rounded-full bg-canvas text-brand-deep">
                                    <x-fas-clock-rotate-left class="size-[17px]" />
                                </span>
                                <div>
                                    <h2 id="versi-konfigurasi-title" class="text-sm font-bold text-ink">Versi Konfigurasi</h2>
                                    <p class="pt-1 text-[11px] leading-[16.5px] text-muted">
                                        @if ($configVersion !== null)
                                            Perubahan akan disimpan sebagai versi v{{ $configVersion + 1 }}. Rencana lama tetap menggunakan konfigurasi sebelumnya.
                                        @else
                                            Perubahan akan disimpan sebagai versi baru. Rencana lama tetap menggunakan konfigurasi sebelumnya.
                                        @endif
                                    </p>
                                    <a href="{{ route('riwayat-perencanaan.index') }}" class="mt-2 inline-flex items-center gap-1.5 text-[11px] font-bold text-brand-deep hover:text-brand-strong">
                                        Lihat riwayat versi
                                        <x-fas-arrow-right class="size-3" />
                                    </a>
                                </div>
                            </div>
                        </section>
                    </aside>
                </div>

                <div class="sticky bottom-4 z-10 mt-6 flex flex-wrap items-center justify-between gap-3 rounded-card border-[0.667px] border-line bg-surface px-5 py-3 shadow-card">
                    <div class="flex flex-wrap items-center gap-3">
                        <a href="{{ route('dashboard') }}" class="inline-flex h-11 items-center justify-center gap-2 rounded-control border-[0.667px] border-line bg-canvas px-4 text-xs font-semibold text-ink transition-colors hover:bg-surface">
                            Kembali ke Dashboard
                        </a>
                        <button type="button" x-show="step > 1" x-cloak @click="step--" class="inline-flex h-11 items-center justify-center gap-2 rounded-control border-[0.667px] border-line bg-canvas px-4 text-xs font-semibold text-ink transition-colors hover:bg-surface">
                            Sebelumnya
                        </button>
                        <span class="text-xs font-semibold text-muted" aria-live="polite">Langkah <span x-text="step"></span> dari 5</span>
                    </div>
                    <div class="flex flex-wrap items-center gap-3">
                        <button type="button" x-show="step < 5" x-cloak @click="step++" class="inline-flex h-11 items-center justify-center gap-2 rounded-control border-[0.667px] border-line bg-canvas px-4 text-xs font-semibold text-ink transition-colors hover:bg-surface">
                            Berikutnya
                        </button>
                        <button type="submit" :disabled="submitting" class="inline-flex h-11 items-center justify-center gap-2 rounded-control bg-brand px-4 text-xs font-semibold text-white transition-colors hover:bg-brand-strong disabled:cursor-not-allowed disabled:opacity-60">
                            <span x-show="!submitting" class="inline-flex items-center gap-2">
                                <x-fas-check class="size-[17px]" />
                                Simpan Konfigurasi Pabrik
                            </span>
                            <span x-show="submitting" x-cloak class="inline-flex items-center gap-2">
                                <x-fas-circle-notch class="size-[17px] animate-spin" />
                                Menyimpan + melatih ulang... beberapa menit, jangan tutup halaman
                            </span>
                        </button>
                    </div>
                </div>

                <p class="pt-3 text-sm text-muted">Draf hanya tersimpan sementara di halaman ini (hilang saat dimuat ulang).</p>
            </form>
        </div>
    </div>

    <template id="process-template">
        <div data-process-index="1" class="rounded-[12px] border-[0.667px] border-line bg-surface px-3 py-2.5">
            <div class="grid grid-cols-[22px_35px_minmax(0,1fr)_32px_32px] items-center">
                <span data-drag-handle draggable="true" @dragstart="dragStart($event, -i-)" @dragover.prevent @drop="dropOn($event, -i-)" class="cursor-grab text-muted" role="button" aria-label="Seret untuk mengubah urutan stasiun" title="Seret untuk mengubah urutan">
                    <x-fas-grip-vertical class="size-[19px]" />
                </span>
                <span data-station-number class="font-display text-[11px] font-bold text-brand-number">00</span>
                <span class="flex min-w-0 flex-wrap items-center gap-2.5">
                    <span data-station-name class="text-[11px] font-bold text-ink"></span>
                    <span data-type-badge class="rounded-[20px] border-[0.667px] border-transparent px-[9px] py-1 text-[10px] font-bold leading-[14.5px] text-muted">Tenaga Kerja Manual</span>
                </span>
                <button type="button" data-edit-button @click="toggleEdit($event)" aria-expanded="false" aria-label="Ubah stasiun" class="grid size-8 place-items-center justify-self-end rounded-control text-muted transition-colors hover:bg-canvas hover:text-ink">
                    <x-fas-pen class="size-[17px]" />
                </button>
                <button type="button" data-delete-button @click="removeProcess($event)" aria-label="Hapus stasiun" class="grid size-8 place-items-center justify-self-end rounded-control text-muted transition-colors hover:bg-canvas hover:text-danger disabled:cursor-not-allowed disabled:opacity-40">
                    <x-fas-trash class="size-[17px]" />
                </button>
            </div>
            <div data-edit-panel class="hidden pt-3">
                <label for="proc--i--name" class="text-xs font-semibold uppercase tracking-wide text-muted">Nama proses <span class="text-danger" aria-hidden="true">*</span></label>
                <input id="proc--i--name" type="text" name="processes[-i-][name]" value="" @input="syncName($event, -i-)" class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink">
                <div class="grid gap-2 pt-3 sm:grid-cols-3" role="radiogroup" aria-label="Tipe operasi proses">
                    <label class="flex cursor-pointer items-start gap-3 rounded-control border-[0.667px] border-line bg-canvas p-3">
                        <input type="radio" name="processes[-i-][operation_type]" value="l" class="mt-1 size-4 accent-brand-strong" checked @change="badgeFor(-i-)">
                        <span class="text-sm text-ink">Tenaga Kerja Manual</span>
                    </label>
                    <label class="flex cursor-pointer items-start gap-3 rounded-control border-[0.667px] border-line bg-canvas p-3">
                        <input type="radio" name="processes[-i-][operation_type]" value="lom" class="mt-1 size-4 accent-brand-strong" @change="badgeFor(-i-)">
                        <span class="text-sm text-ink">Pekerja Mengoperasikan Mesin</span>
                    </label>
                    <label class="flex cursor-pointer items-start gap-3 rounded-control border-[0.667px] border-line bg-canvas p-3">
                        <input type="radio" name="processes[-i-][operation_type]" value="lmi" class="mt-1 size-4 accent-brand-strong" @change="badgeFor(-i-)">
                        <span class="text-sm text-ink">Mesin per Pekerja</span>
                    </label>
                </div>
            </div>
        </div>
        <div data-process-index="2" class="rounded-control border-[0.667px] border-line bg-canvas/60 p-4">
            <p class="text-sm font-semibold text-ink"><span data-process-prefix>P1</span> - <span data-process-name></span></p>
            <div class="grid gap-4 pt-3 sm:grid-cols-3">
                <div>
                    <label for="proc--i--alpha" class="text-xs font-semibold uppercase tracking-wide text-muted">Alpha (input) <span class="text-danger" aria-hidden="true">*</span></label>
                    <input id="proc--i--alpha" type="text" inputmode="numeric" name="processes[-i-][alpha]" value="" @input="ratioFor(-i-)" class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink">
                </div>
                <div>
                    <label for="proc--i--beta" class="text-xs font-semibold uppercase tracking-wide text-muted">Beta (output) <span class="text-danger" aria-hidden="true">*</span></label>
                    <input id="proc--i--beta" type="text" inputmode="numeric" name="processes[-i-][beta]" value="" @input="ratioFor(-i-)" class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink">
                </div>
                <div>
                    <span class="text-xs font-semibold uppercase tracking-wide text-muted">Rasio beta/alpha</span>
                    <p id="ratio--i-" class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas/60 px-3 py-2 text-sm font-semibold text-ink">—</p>
                </div>
            </div>
        </div>
        <div data-process-index="3" class="rounded-control border-[0.667px] border-line bg-canvas/60 p-4">
            <p class="text-sm font-semibold text-ink"><span data-process-prefix>P1</span> - <span data-process-name></span></p>
            <div class="grid gap-4 pt-3 sm:grid-cols-3 lg:grid-cols-4">
                <div>
                    <label for="proc--i--rho" class="text-xs font-semibold uppercase tracking-wide text-muted">Rho (laju) <span class="text-danger" aria-hidden="true">*</span></label>
                    <input id="proc--i--rho" type="text" inputmode="decimal" name="processes[-i-][rho]" value="" class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink">
                </div>
                <div>
                    <label for="proc--i--tau-ut" class="text-xs font-semibold uppercase tracking-wide text-muted">Tau unit (0/1) <span class="text-danger" aria-hidden="true">*</span></label>
                    <input id="proc--i--tau-ut" type="text" inputmode="numeric" name="processes[-i-][tau_ut]" value="1" class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink">
                </div>
                <div>
                    <label for="proc--i--tau-bt" class="text-xs font-semibold uppercase tracking-wide text-muted">Tau batch (0/1) <span class="text-danger" aria-hidden="true">*</span></label>
                    <input id="proc--i--tau-bt" type="text" inputmode="numeric" name="processes[-i-][tau_bt]" value="0" class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink">
                </div>
                <div>
                    <label for="proc--i--t-set" class="text-xs font-semibold uppercase tracking-wide text-muted">Waktu setup (t_set) <span class="text-danger" aria-hidden="true">*</span></label>
                    <input id="proc--i--t-set" type="text" inputmode="decimal" name="processes[-i-][t_set]" value="" class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink">
                </div>
                <div>
                    <label for="proc--i--t-ut" class="text-xs font-semibold uppercase tracking-wide text-muted">Waktu transfer unit <span class="text-danger" aria-hidden="true">*</span></label>
                    <input id="proc--i--t-ut" type="text" inputmode="decimal" name="processes[-i-][t_ut]" value="" class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink">
                </div>
                <div>
                    <label for="proc--i--t-bt" class="text-xs font-semibold uppercase tracking-wide text-muted">Waktu transfer batch <span class="text-danger" aria-hidden="true">*</span></label>
                    <input id="proc--i--t-bt" type="text" inputmode="decimal" name="processes[-i-][t_bt]" value="" class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink">
                </div>
            </div>
        </div>
        <div data-process-index="4" class="rounded-control border-[0.667px] border-line bg-canvas/60 p-4">
            <p class="text-sm font-semibold text-ink"><span data-process-prefix>P1</span> - <span data-process-name></span></p>
            <div class="grid gap-4 pt-3 sm:grid-cols-3 lg:grid-cols-6">
                <div>
                    <label for="proc--i--Mmin" class="text-xs font-semibold uppercase tracking-wide text-muted">Mesin min <span class="text-danger" aria-hidden="true">*</span></label>
                    <input id="proc--i--Mmin" type="text" inputmode="numeric" name="processes[-i-][Mmin]" value="" class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink">
                </div>
                <div>
                    <label for="proc--i--Mmax" class="text-xs font-semibold uppercase tracking-wide text-muted">Mesin max <span class="text-danger" aria-hidden="true">*</span></label>
                    <input id="proc--i--Mmax" type="text" inputmode="numeric" name="processes[-i-][Mmax]" value="" class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink">
                </div>
                <div>
                    <label for="proc--i--Lmin" class="text-xs font-semibold uppercase tracking-wide text-muted">Pekerja min <span class="text-danger" aria-hidden="true">*</span></label>
                    <input id="proc--i--Lmin" type="text" inputmode="numeric" name="processes[-i-][Lmin]" value="" class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink">
                </div>
                <div>
                    <label for="proc--i--Lmax" class="text-xs font-semibold uppercase tracking-wide text-muted">Pekerja max <span class="text-danger" aria-hidden="true">*</span></label>
                    <input id="proc--i--Lmax" type="text" inputmode="numeric" name="processes[-i-][Lmax]" value="" class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink">
                </div>
                <div>
                    <label for="proc--i--Lm" class="text-xs font-semibold uppercase tracking-wide text-muted">Lm (pekerja/mesin) <span class="text-danger" aria-hidden="true">*</span></label>
                    <input id="proc--i--Lm" type="text" inputmode="numeric" name="processes[-i-][Lm]" value="" class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink">
                </div>
                <div>
                    <label for="proc--i--Mlabor" class="text-xs font-semibold uppercase tracking-wide text-muted">Mlabor (mesin/pekerja) <span class="text-danger" aria-hidden="true">*</span></label>
                    <input id="proc--i--Mlabor" type="text" inputmode="numeric" name="processes[-i-][Mlabor]" value="" class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink">
                </div>
            </div>
        </div>
        <div data-process-index="5" class="rounded-control border-[0.667px] border-line bg-canvas/60 p-4">
            <p class="text-sm font-semibold text-ink"><span data-process-prefix>P1</span> - <span data-process-name></span></p>
            <div class="grid gap-4 pt-3 sm:grid-cols-3">
                <div>
                    <label for="proc--i--CMdaily" class="text-xs font-semibold uppercase tracking-wide text-muted">CMdaily <span class="text-danger" aria-hidden="true">*</span></label>
                    <input id="proc--i--CMdaily" type="text" inputmode="decimal" name="processes[-i-][CMdaily]" value="" class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink">
                </div>
            </div>
        </div>
    </template>
</x-layouts.app>
