<x-layouts.app title="Profil & Pengaturan">
    <div class="mx-auto max-w-[1600px] px-4 pb-10 pt-6 sm:px-6 lg:px-8">
        <div>
            <h1 class="font-display text-[28px] leading-[33.6px] tracking-[-0.7px] text-ink">Profil &amp; Pengaturan</h1>
            <p class="pt-1 text-sm leading-[20.3px] text-muted">Kelola akun, profil UMKM, keamanan, dan preferensi sistem.</p>
        </div>

        <div
            x-data="{
                activeTab: '{{ $errors->hasAny(['current_password', 'password', 'password_confirmation']) ? 'keamanan' : (in_array(session('active_tab'), ['profil', 'keamanan', 'preferensi', 'notifikasi'], true) ? session('active_tab') : 'profil') }}',
                dirty: false,
                passwordStrength: 0,
                scorePassword(value) {
                    let score = 0;
                    if (value.length >= 8) score++;
                    if (value.length >= 12) score++;
                    if (/[0-9]/.test(value) && /[^A-Za-z0-9]/.test(value)) score++;
                    if (/[a-z]/.test(value) && /[A-Z]/.test(value)) score++;
                    return score;
                },
            }"
            x-init="$watch('activeTab', () => { dirty = false; passwordStrength = 0; })"
            class="flex flex-col gap-6 pt-6"
        >
            <div
                class="inline-flex flex-wrap self-start gap-1 rounded-[12px] border-[0.667px] border-line bg-surface p-[5px]"
                role="tablist"
                aria-label="Pengaturan profil"
            >
                <button
                    type="button"
                    role="tab"
                    :aria-selected="activeTab === 'profil'"
                    @click="activeTab = 'profil'"
                    :class="activeTab === 'profil' ? 'bg-canvas text-brand' : 'text-muted hover:text-ink'"
                    class="rounded-[8px] px-3 py-[9px] text-[11px] font-semibold leading-[15.95px] transition-colors"
                >
                    Profil Pengguna &amp; UMKM
                </button>
                <button
                    type="button"
                    role="tab"
                    :aria-selected="activeTab === 'keamanan'"
                    @click="activeTab = 'keamanan'"
                    :class="activeTab === 'keamanan' ? 'bg-canvas text-brand' : 'text-muted hover:text-ink'"
                    class="rounded-[8px] px-3 py-[9px] text-[11px] font-semibold leading-[15.95px] transition-colors"
                >
                    Keamanan &amp; Kata Sandi
                </button>
                <button
                    type="button"
                    role="tab"
                    :aria-selected="activeTab === 'preferensi'"
                    @click="activeTab = 'preferensi'"
                    :class="activeTab === 'preferensi' ? 'bg-canvas text-brand' : 'text-muted hover:text-ink'"
                    class="rounded-[8px] px-3 py-[9px] text-[11px] font-semibold leading-[15.95px] transition-colors"
                >
                    Preferensi Sistem
                </button>
                <button
                    type="button"
                    role="tab"
                    :aria-selected="activeTab === 'notifikasi'"
                    @click="activeTab = 'notifikasi'"
                    :class="activeTab === 'notifikasi' ? 'bg-canvas text-brand' : 'text-muted hover:text-ink'"
                    class="rounded-[8px] px-3 py-[9px] text-[11px] font-semibold leading-[15.95px] transition-colors"
                >
                    Notifikasi
                </button>
            </div>

            @if (session('success'))
                <div class="rounded-control border-[0.667px] border-success/30 bg-success-soft p-4 text-sm text-success" role="status">
                    {{ session('success') }}
                </div>
            @endif

            <div class="grid gap-6 xl:grid-cols-[250px_1fr]">
                <section
                    class="rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card xl:self-start"
                    aria-label="Ringkasan pengguna"
                >
                    <div class="flex flex-col items-center">
                        <span class="grid size-[82px] place-items-center rounded-[20px] bg-brand font-display text-2xl font-bold text-white" aria-hidden="true">
                            {{ $initials }}
                        </span>
                        <p class="pt-3 text-center font-display text-[17px] leading-[24.65px] text-ink">{{ $user->name }}</p>
                        <p class="pt-[3px] text-center text-[11px] leading-[15.95px] text-muted">{{ $roleLabel }}</p>

                        <div class="flex h-[21.375px] w-full items-center justify-center gap-1 rounded-[20px] bg-success-soft">
                            <x-fas-check class="size-[13px] text-success" />
                            <span class="text-[9px] font-bold leading-[13.05px] text-success">Akun Aktif</span>
                        </div>

                        <button
                            type="button"
                            disabled
                            aria-disabled="true"
                            title="Upload foto belum tersedia"
                            class="mt-[18px] flex h-11 w-full cursor-not-allowed items-center justify-center gap-2 rounded-control border-[0.667px] border-line bg-surface px-4 text-xs font-semibold text-ink opacity-60"
                        >
                            <x-fas-upload class="size-[17px]" />
                            Ubah Foto
                        </button>
                        <p class="pt-1.5 text-center text-[8px] leading-[11.6px] text-muted">JPG atau PNG, maksimal 2 MB</p>

                        <div class="pt-3 text-center">
                            <p class="text-[9px] leading-[13.05px] text-muted">Terdaftar sejak</p>
                            <p class="pt-[3px] text-[9px] font-bold leading-[13.05px] text-ink">{{ $memberSince }}</p>
                        </div>
                    </div>
                </section>

                <div>
                    <section x-show="activeTab === 'profil'" x-cloak aria-label="Profil Pengguna dan UMKM">
                        <form method="POST" action="{{ route('profile.update') }}" class="flex flex-col gap-6" @input="dirty = true">
                            @csrf
                            @method('PUT')

                            <div class="rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card">
                                <h2 class="font-display text-lg leading-[23.4px] tracking-[-0.25px] text-ink">Informasi Pribadi</h2>
                                <p class="pt-1 text-xs leading-[17.4px] text-muted">Informasi dasar pemilik akun.</p>

                                <div class="grid gap-5 pt-6 sm:grid-cols-2">
                                    <div>
                                        <label for="name" class="text-sm font-semibold leading-[20.3px] text-ink">Nama Lengkap</label>
                                        <input
                                            id="name"
                                            type="text"
                                            name="name"
                                            required
                                            autocomplete="name"
                                            value="{{ old('name', $user->name) }}"
                                            class="mt-2 block h-11 w-full rounded-[12px] border-[0.667px] border-line bg-surface px-3 text-xs leading-[17.4px] text-ink"
                                        >
                                        @error('name')
                                            <p class="pt-1 text-xs text-danger">{{ $message }}</p>
                                        @enderror
                                    </div>

                                    <div>
                                        <label for="jabatan" class="text-sm font-semibold leading-[20.3px] text-ink">Jabatan</label>
                                        <input
                                            id="jabatan"
                                            type="text"
                                            value="{{ $roleLabel }}"
                                            disabled
                                            aria-describedby="jabatan-help"
                                            class="mt-2 block h-11 w-full cursor-not-allowed rounded-[12px] border-[0.667px] border-line bg-surface px-3 text-xs leading-[17.4px] text-ink opacity-60"
                                        >
                                        <p id="jabatan-help" class="pt-1 text-xs leading-5 text-muted">Jabatan mengikuti peran akun dan tidak dapat diubah di sini.</p>
                                    </div>

                                    <div>
                                        <label for="email" class="text-sm font-semibold leading-[20.3px] text-ink">Email</label>
                                        <input
                                            id="email"
                                            type="email"
                                            value="{{ $user->email }}"
                                            disabled
                                            aria-describedby="email-help"
                                            class="mt-2 block h-11 w-full cursor-not-allowed rounded-[12px] border-[0.667px] border-line bg-surface px-3 text-xs leading-[17.4px] text-ink opacity-60"
                                        >
                                        <p id="email-help" class="pt-1 text-xs leading-5 text-muted">Email akun tidak dapat diubah dari halaman ini.</p>
                                    </div>

                                    <div>
                                        <label for="phone" class="text-sm font-semibold leading-[20.3px] text-ink">Nomor Telepon</label>
                                        <input
                                            id="phone"
                                            type="tel"
                                            placeholder="Nomor telepon belum tersedia"
                                            disabled
                                            aria-describedby="phone-help"
                                            class="mt-2 block h-11 w-full cursor-not-allowed rounded-[12px] border-[0.667px] border-line bg-surface px-3 text-xs leading-[17.4px] text-ink opacity-60"
                                        >
                                        <p id="phone-help" class="pt-1 text-xs leading-5 text-muted">Nomor telepon belum tersedia - hubungi administrator untuk memperbaruinya.</p>
                                    </div>
                                </div>
                            </div>

                            <div class="rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card">
                                <h2 class="font-display text-lg leading-[23.4px] tracking-[-0.25px] text-ink">Profil UMKM &amp; Fasilitas</h2>
                                <p class="pt-1 text-xs leading-[17.4px] text-muted">Informasi organisasi yang digunakan sistem.</p>

                                <div class="grid gap-5 pt-6 sm:grid-cols-2">
                                    <div>
                                        <label for="facility_name" class="text-sm font-semibold leading-[20.3px] text-ink">Nama UMKM</label>
                                        <input
                                            id="facility_name"
                                            type="text"
                                            name="facility_name"
                                            required
                                            autocomplete="organization"
                                            value="{{ old('facility_name', $user->facility_name) }}"
                                            class="mt-2 block h-11 w-full rounded-[12px] border-[0.667px] border-line bg-surface px-3 text-xs leading-[17.4px] text-ink"
                                        >
                                        @error('facility_name')
                                            <p class="pt-1 text-xs text-danger">{{ $message }}</p>
                                        @enderror
                                    </div>

                                    <div>
                                        <label for="industry_type" class="text-sm font-semibold leading-[20.3px] text-ink">Jenis Industri</label>
                                        <input
                                            id="industry_type"
                                            type="text"
                                            name="industry_type"
                                            required
                                            value="{{ old('industry_type', $user->industry_type) }}"
                                            class="mt-2 block h-11 w-full rounded-[12px] border-[0.667px] border-line bg-surface px-3 text-xs leading-[17.4px] text-ink"
                                        >
                                        @error('industry_type')
                                            <p class="pt-1 text-xs text-danger">{{ $message }}</p>
                                        @enderror
                                    </div>

                                    <div>
                                        <label for="facility_location" class="text-sm font-semibold leading-[20.3px] text-ink">Lokasi Fasilitas</label>
                                        <input
                                            id="facility_location"
                                            type="text"
                                            placeholder="Lokasi belum tersedia"
                                            disabled
                                            aria-describedby="facility-location-help"
                                            class="mt-2 block h-11 w-full cursor-not-allowed rounded-[12px] border-[0.667px] border-line bg-surface px-3 text-xs leading-[17.4px] text-ink opacity-60"
                                        >
                                        <p id="facility-location-help" class="pt-1 text-xs leading-5 text-muted">Lokasi fasilitas belum tersedia di sistem.</p>
                                    </div>
                                </div>
                            </div>

                            <div class="flex flex-wrap items-center justify-between gap-3">
                                <p class="text-[9px] leading-[13.05px] text-muted" x-show="dirty">Perubahan belum disimpan</p>
                                <span x-show="!dirty" aria-hidden="true"></span>
                                <div class="flex gap-2">
                                    <button
                                        type="reset"
                                        @click="dirty = false"
                                        class="inline-flex h-11 items-center justify-center rounded-control border-[0.667px] border-line bg-surface px-4 text-xs font-semibold text-ink transition-colors hover:bg-canvas"
                                    >
                                        Batal
                                    </button>
                                    <button
                                        type="submit"
                                        class="inline-flex h-11 items-center justify-center gap-2 rounded-control bg-brand px-4 text-xs font-semibold text-white transition-colors hover:bg-ink"
                                    >
                                        <x-fas-check class="size-[17px]" />
                                        Simpan Perubahan
                                    </button>
                                </div>
                            </div>
                        </form>
                    </section>

                    <section x-show="activeTab === 'keamanan'" x-cloak aria-label="Keamanan dan Kata Sandi">
                        <form method="POST" action="{{ route('profile.password') }}" class="flex flex-col gap-6" @input="dirty = true">
                            @csrf

                            <div class="rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card">
                                <div class="flex items-start justify-between gap-4">
                                    <div>
                                        <h2 class="font-display text-lg leading-[23.4px] tracking-[-0.25px] text-ink">Ubah Kata Sandi</h2>
                                        <p class="pt-1 text-xs leading-[17.4px] text-muted">Gunakan minimal 8 karakter dengan kombinasi angka dan simbol.</p>
                                    </div>
                                    <x-fas-shield-halved class="size-6 shrink-0 text-ink" />
                                </div>

                                <div class="flex flex-col gap-5 pt-6">
                                    <div>
                                        <label for="current_password" class="text-sm font-semibold leading-[20.3px] text-ink">Kata Sandi Saat Ini</label>
                                        <input
                                            id="current_password"
                                            type="password"
                                            name="current_password"
                                            required
                                            autocomplete="current-password"
                                            class="mt-2 block h-11 w-full rounded-[12px] border-[0.667px] border-line bg-surface px-3 text-xs leading-[17.4px] text-ink"
                                        >
                                        @error('current_password')
                                            <p class="pt-1 text-xs text-danger">{{ $message }}</p>
                                        @enderror
                                    </div>

                                    <div>
                                        <label for="password" class="text-sm font-semibold leading-[20.3px] text-ink">Kata Sandi Baru</label>
                                        <input
                                            id="password"
                                            type="password"
                                            name="password"
                                            required
                                            autocomplete="new-password"
                                            placeholder="Masukkan kata sandi baru"
                                            @input="passwordStrength = scorePassword($event.target.value)"
                                            class="mt-2 block h-11 w-full rounded-[12px] border-[0.667px] border-line bg-surface px-3 text-xs leading-[17.4px] text-ink"
                                        >
                                        @error('password')
                                            <p class="pt-1 text-xs text-danger">{{ $message }}</p>
                                        @enderror
                                    </div>

                                    <div>
                                        <label for="password_confirmation" class="text-sm font-semibold leading-[20.3px] text-ink">Konfirmasi Kata Sandi Baru</label>
                                        <input
                                            id="password_confirmation"
                                            type="password"
                                            name="password_confirmation"
                                            required
                                            autocomplete="new-password"
                                            placeholder="Ulangi kata sandi baru"
                                            class="mt-2 block h-11 w-full rounded-[12px] border-[0.667px] border-line bg-surface px-3 text-xs leading-[17.4px] text-ink"
                                        >
                                    </div>

                                    <div class="flex items-center gap-3" aria-live="polite">
                                        <span class="shrink-0 text-[10px] leading-[14.5px] text-ink">Kekuatan kata sandi</span>
                                        <span class="flex flex-1 gap-1" aria-hidden="true">
                                            <template x-for="segment in 4" :key="segment">
                                                <span
                                                    class="h-[5px] flex-1 rounded-[4px]"
                                                    :class="segment <= passwordStrength ? 'bg-success' : 'bg-line'"
                                                ></span>
                                            </template>
                                        </span>
                                        <span
                                            class="shrink-0 text-[10px] font-bold leading-[14.5px]"
                                            :class="passwordStrength >= 3 ? 'text-success' : (passwordStrength === 2 ? 'text-warning' : 'text-danger')"
                                            x-text="passwordStrength >= 3 ? 'Kuat' : (passwordStrength === 2 ? 'Sedang' : (passwordStrength === 1 ? 'Lemah' : ''))"
                                        ></span>
                                    </div>

                                    <div class="flex gap-[9px] rounded-control bg-canvas p-[11px]">
                                        <x-fas-circle-info class="size-[19px] shrink-0 text-ink" />
                                        <p class="text-[10px] leading-[14.5px] text-muted">Terakhir diubah {{ \Illuminate\Support\Carbon::parse($user->updated_at)->locale('id')->diffForHumans() }}. Untuk keamanan, ubah kata sandi secara berkala.</p>
                                    </div>

                                    <p class="text-xs leading-5 text-muted">Perangkat lain akan dikeluarkan setelah kata sandi diubah.</p>
                                </div>
                            </div>

                            <div class="flex flex-wrap items-center justify-between gap-3">
                                <p class="text-[9px] leading-[13.05px] text-muted" x-show="dirty">Perubahan belum disimpan</p>
                                <span x-show="!dirty" aria-hidden="true"></span>
                                <div class="flex gap-2">
                                    <button
                                        type="reset"
                                        @click="dirty = false; passwordStrength = 0"
                                        class="inline-flex h-11 items-center justify-center rounded-control border-[0.667px] border-line bg-surface px-4 text-xs font-semibold text-ink transition-colors hover:bg-canvas"
                                    >
                                        Batal
                                    </button>
                                    <button
                                        type="submit"
                                        class="inline-flex h-11 items-center justify-center gap-2 rounded-control bg-brand px-4 text-xs font-semibold text-white transition-colors hover:bg-ink"
                                    >
                                        <x-fas-check class="size-[17px]" />
                                        Simpan Perubahan
                                    </button>
                                </div>
                            </div>
                        </form>
                    </section>

                    <section x-show="activeTab === 'preferensi'" x-cloak aria-label="Preferensi Sistem">
                        <div class="rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card">
                            <h2 class="font-display text-lg leading-[23.4px] tracking-[-0.25px] text-ink">Parameter DSS Default</h2>
                            <p class="pt-1 text-xs leading-[17.4px] text-muted">Nilai awal untuk setiap skenario baru.</p>

                            <fieldset disabled aria-describedby="preferensi-help" class="opacity-60">
                                <div class="grid gap-5 pt-6 sm:grid-cols-2">
                                    <div>
                                        <label for="pref_horizon" class="text-sm font-semibold leading-[20.3px] text-ink">Horizon Forecasting</label>
                                        <div class="relative mt-2">
                                            <select id="pref_horizon" class="h-11 w-full cursor-not-allowed appearance-none rounded-[12px] border-[0.667px] border-line bg-surface px-3 pr-10 text-xs leading-[17.4px] text-ink">
                                                <option selected>12 Minggu</option>
                                                <option>24 Minggu</option>
                                            </select>
                                            <x-fas-chevron-down class="pointer-events-none absolute right-3 top-1/2 size-4 -translate-y-1/2 text-muted" />
                                        </div>
                                    </div>

                                    <div>
                                        <label for="pref_priority" class="text-sm font-semibold leading-[20.3px] text-ink">Prioritas Optimasi</label>
                                        <div class="relative mt-2">
                                            <select id="pref_priority" class="h-11 w-full cursor-not-allowed appearance-none rounded-[12px] border-[0.667px] border-line bg-surface px-3 pr-10 text-xs leading-[17.4px] text-ink">
                                                <option selected>Minimalkan Biaya</option>
                                                <option>Maksimalkan Pemenuhan Target</option>
                                            </select>
                                            <x-fas-chevron-down class="pointer-events-none absolute right-3 top-1/2 size-4 -translate-y-1/2 text-muted" />
                                        </div>
                                    </div>

                                    <div>
                                        <label for="pref_model" class="text-sm font-semibold leading-[20.3px] text-ink">Model Default</label>
                                        <div class="relative mt-2">
                                            <select id="pref_model" class="h-11 w-full cursor-not-allowed appearance-none rounded-[12px] border-[0.667px] border-line bg-surface px-3 pr-10 text-xs leading-[17.4px] text-ink">
                                                <option selected>ARIMA-LSTM Ensemble</option>
                                                <option>ARIMA</option>
                                                <option>LSTM</option>
                                            </select>
                                            <x-fas-chevron-down class="pointer-events-none absolute right-3 top-1/2 size-4 -translate-y-1/2 text-muted" />
                                        </div>
                                    </div>

                                    <div>
                                        <label for="pref_format" class="text-sm font-semibold leading-[20.3px] text-ink">Format Laporan</label>
                                        <div class="relative mt-2">
                                            <select id="pref_format" class="h-11 w-full cursor-not-allowed appearance-none rounded-[12px] border-[0.667px] border-line bg-surface px-3 pr-10 text-xs leading-[17.4px] text-ink">
                                                <option selected>PDF</option>
                                                <option>HTML</option>
                                            </select>
                                            <x-fas-chevron-down class="pointer-events-none absolute right-3 top-1/2 size-4 -translate-y-1/2 text-muted" />
                                        </div>
                                    </div>
                                </div>
                            </fieldset>
                            <p id="preferensi-help" class="pt-4 text-xs leading-5 text-muted">Preferensi sistem belum tersedia - nilai default mengikuti konfigurasi layanan saat ini.</p>
                        </div>
                    </section>

                    <section x-show="activeTab === 'notifikasi'" x-cloak aria-label="Notifikasi">
                        <div class="rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card">
                            <h2 class="font-display text-lg leading-[23.4px] tracking-[-0.25px] text-ink">Preferensi Notifikasi</h2>
                            <p class="pt-1 text-xs leading-[17.4px] text-muted">Pilih informasi yang ingin Anda terima.</p>

                            <fieldset disabled aria-describedby="notifikasi-help">
                                <div class="divide-y-[0.667px] divide-line">
                                    <div class="flex items-center justify-between gap-4 py-[15px]">
                                        <div>
                                            <p class="text-[11px] font-bold leading-[15.95px] text-ink">Forecasting selesai diproses</p>
                                            <p class="pt-0.5 text-[9px] leading-[13.05px] text-muted">Notifikasi di dalam aplikasi</p>
                                        </div>
                                        <span class="relative h-[21px] w-[38px] shrink-0 rounded-[12px] bg-brand" aria-hidden="true">
                                            <span class="absolute left-[19px] top-[2px] size-[17px] rounded-[8.5px] bg-white"></span>
                                        </span>
                                    </div>
                                    <div class="flex items-center justify-between gap-4 py-[15px]">
                                        <div>
                                            <p class="text-[11px] font-bold leading-[15.95px] text-ink">Optimasi selesai dijalankan</p>
                                            <p class="pt-0.5 text-[9px] leading-[13.05px] text-muted">Notifikasi di dalam aplikasi</p>
                                        </div>
                                        <span class="relative h-[21px] w-[38px] shrink-0 rounded-[12px] bg-brand" aria-hidden="true">
                                            <span class="absolute left-[19px] top-[2px] size-[17px] rounded-[8.5px] bg-white"></span>
                                        </span>
                                    </div>
                                    <div class="flex items-center justify-between gap-4 py-[15px]">
                                        <div>
                                            <p class="text-[11px] font-bold leading-[15.95px] text-ink">Ringkasan mingguan melalui email</p>
                                            <p class="pt-0.5 text-[9px] leading-[13.05px] text-muted">Dikirim setiap Senin pukul 08.00</p>
                                        </div>
                                        <span class="relative h-[21px] w-[38px] shrink-0 rounded-[12px] bg-brand" aria-hidden="true">
                                            <span class="absolute left-[19px] top-[2px] size-[17px] rounded-[8.5px] bg-white"></span>
                                        </span>
                                    </div>
                                </div>
                            </fieldset>
                            <p id="notifikasi-help" class="pt-4 text-xs leading-5 text-muted">Preferensi notifikasi belum tersedia - notifikasi penting tetap dikirim ke email akun.</p>
                        </div>
                    </section>
                </div>
            </div>
        </div>
    </div>
</x-layouts.app>
