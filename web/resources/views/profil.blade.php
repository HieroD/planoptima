<x-layouts.app title="Profil dan Pengaturan">
    <div class="mx-auto max-w-[1600px] px-4 pb-28 pt-6 sm:px-6 lg:px-8">
        <div>
            <h1 class="font-display text-[28px] leading-[33.6px] tracking-[-0.7px] text-ink">Profil dan Pengaturan</h1>
            <p class="pt-1 text-sm leading-[20.3px] text-muted">Informasi {{ $facilityName }} dan parameter sistem — halaman ini hanya menampilkan, tidak mengubah apa pun.</p>
        </div>

        <div class="grid gap-6 pt-6 lg:grid-cols-2">
            <section class="rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card" aria-label="Akun">
                <h2 class="font-display text-lg font-bold text-ink">Akun</h2>
                <dl class="grid gap-4 pt-4 text-sm sm:grid-cols-2">
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-muted">Nama manajer</dt>
                        <dd class="pt-1 font-semibold text-ink">{{ $managerName }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-muted">Peran</dt>
                        <dd class="pt-1 font-semibold text-ink">{{ $roleLabel }}</dd>
                    </div>
                </dl>
                <p class="pt-4 text-sm leading-6 text-muted">Belum ada akun pengguna — nama di atas adalah nama manajer cadangan dari konfigurasi.</p>
            </section>

            <section class="rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card" aria-label="Fasilitas">
                <h2 class="font-display text-lg font-bold text-ink">Fasilitas</h2>
                <dl class="grid gap-4 pt-4 text-sm sm:grid-cols-2">
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-muted">Nama fasilitas</dt>
                        <dd class="pt-1 font-semibold text-ink">{{ $facilityName }}</dd>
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
                <p class="pt-4 text-sm leading-6 text-muted">Pengaturan akun &amp; kata sandi tersedia setelah login (#15)</p>
            </section>
        </div>
    </div>
</x-layouts.app>
