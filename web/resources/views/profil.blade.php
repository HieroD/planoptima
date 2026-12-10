<x-layouts.app title="Profil dan Pengaturan">
    <div class="mx-auto max-w-[1600px] px-4 pb-28 pt-6 sm:px-6 lg:px-8">
        <div>
            <h1 class="font-display text-[28px] leading-[33.6px] tracking-[-0.7px] text-ink">Profil dan Pengaturan</h1>
            <p class="pt-1 text-sm leading-[20.3px] text-muted">Informasi {{ $user->facility_name ?? '—' }} dan parameter sistem — ubah akun, fasilitas, dan kata sandi Anda di sini.</p>
        </div>

        @if (session('success'))
            <div class="mt-6 rounded-control border-[0.667px] border-success/30 bg-success-soft p-4 text-sm text-success" role="status">
                {{ session('success') }}
            </div>
        @endif

        <div class="grid gap-6 pt-6 lg:grid-cols-2">
            <section class="rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card" aria-label="Akun">
                <h2 class="font-display text-lg font-bold text-ink">Akun</h2>
                <form method="POST" action="{{ route('profile.update') }}" class="flex flex-col gap-4 pt-4">
                    @csrf
                    @method('PUT')

                    <div>
                        <label for="name" class="text-sm font-semibold text-ink">Nama manajer</label>
                        <input
                            id="name"
                            type="text"
                            name="name"
                            required
                            autocomplete="name"
                            value="{{ old('name', $user->name) }}"
                            class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink"
                        >
                        @error('name')
                            <p class="pt-1 text-xs text-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="facility_name" class="text-sm font-semibold text-ink">Nama fasilitas</label>
                        <input
                            id="facility_name"
                            type="text"
                            name="facility_name"
                            required
                            autocomplete="organization"
                            value="{{ old('facility_name', $user->facility_name) }}"
                            class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink"
                        >
                        @error('facility_name')
                            <p class="pt-1 text-xs text-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="industry_type" class="text-sm font-semibold text-ink">Jenis industri</label>
                        <input
                            id="industry_type"
                            type="text"
                            name="industry_type"
                            required
                            value="{{ old('industry_type', $user->industry_type) }}"
                            class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink"
                        >
                        @error('industry_type')
                            <p class="pt-1 text-xs text-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    <dl class="grid gap-4 pt-2 text-sm sm:grid-cols-2">
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-wide text-muted">Peran</dt>
                            <dd class="pt-1 font-semibold text-ink">{{ $roleLabel }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-wide text-muted">Email</dt>
                            <dd class="pt-1 font-semibold text-ink">{{ $user->email }}</dd>
                        </div>
                    </dl>
                    <p class="text-sm leading-6 text-muted">Peran dan email akun tidak dapat diubah dari halaman ini.</p>

                    <button
                        type="submit"
                        class="inline-flex h-11 items-center justify-center rounded-control bg-brand-strong px-4 text-sm font-semibold text-white transition-colors hover:bg-ink"
                    >
                        Simpan Profil
                    </button>
                </form>
            </section>

            <section class="rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card" aria-label="Fasilitas">
                <h2 class="font-display text-lg font-bold text-ink">Fasilitas</h2>
                <dl class="grid gap-4 pt-4 text-sm sm:grid-cols-2">
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-muted">Nama fasilitas</dt>
                        <dd class="pt-1 font-semibold text-ink">{{ $user->facility_name ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-muted">Lini produksi</dt>
                        <dd class="pt-1 font-semibold text-ink">{{ $lineId }}</dd>
                    </div>
                </dl>
            </section>

            <section class="rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card" aria-label="Parameter sistem">
                <h2 class="font-display text-lg font-bold text-ink">Parameter Sistem</h2>
                <dl class="grid gap-4 pt-4 text-sm sm:grid-cols-2">
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-muted">Layanan simulasi</dt>
                        <dd class="pt-1 font-semibold text-ink">{{ $simHost }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-muted">Timeout permintaan standar</dt>
                        <dd class="pt-1 font-semibold text-ink">{{ $timeout }} detik</dd>
                    </div>
                </dl>
                <p class="pt-4 text-sm leading-6 text-muted">Nilai timeout di atas berlaku untuk Permintaan standar. Pelatihan forecasting menggunakan timeout per-request terpisah (300 detik).</p>
            </section>

            <section class="rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card" aria-label="Keamanan">
                <h2 class="font-display text-lg font-bold text-ink">Keamanan</h2>
                <form method="POST" action="{{ route('profile.password') }}" class="flex flex-col gap-4 pt-4">
                    @csrf

                    <div>
                        <label for="current_password" class="text-sm font-semibold text-ink">Kata Sandi Saat Ini</label>
                        <input
                            id="current_password"
                            type="password"
                            name="current_password"
                            required
                            autocomplete="current-password"
                            class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink"
                        >
                        @error('current_password')
                            <p class="pt-1 text-xs text-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="password" class="text-sm font-semibold text-ink">Kata Sandi Baru</label>
                        <input
                            id="password"
                            type="password"
                            name="password"
                            required
                            autocomplete="new-password"
                            class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink"
                        >
                        @error('password')
                            <p class="pt-1 text-xs text-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="password_confirmation" class="text-sm font-semibold text-ink">Konfirmasi Kata Sandi Baru</label>
                        <input
                            id="password_confirmation"
                            type="password"
                            name="password_confirmation"
                            required
                            autocomplete="new-password"
                            class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink"
                        >
                    </div>

                    <p class="text-sm leading-6 text-muted">Perangkat lain akan dikeluarkan setelah kata sandi diubah.</p>

                    <button
                        type="submit"
                        class="inline-flex h-11 items-center justify-center rounded-control bg-brand-strong px-4 text-sm font-semibold text-white transition-colors hover:bg-ink"
                    >
                        Ubah Kata Sandi
                    </button>
                </form>
            </section>
        </div>
    </div>
</x-layouts.app>
