<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>Pengaturan Sistem - {{ config('app.name', 'PlanOptima') }}</title>

        @fonts

        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="min-h-dvh bg-canvas font-sans text-ink">
        <main class="mx-auto max-w-[1600px] px-4 pb-28 pt-6 sm:px-6 lg:px-8">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h1 class="font-display text-[28px] leading-[33.6px] tracking-[-0.7px] text-ink">Pengaturan Sistem</h1>
                    <p class="pt-1 text-sm leading-[20.3px] text-muted">Nilai konfigurasi aktual PlanOptima dan kendali mode perawatan.</p>
                </div>

                <div class="flex flex-wrap items-center gap-3">
                    <a href="{{ route('admin.dashboard') }}" class="inline-flex h-11 items-center justify-center gap-2 rounded-control border-[0.667px] border-line bg-surface px-4 text-xs font-semibold text-ink transition-colors hover:bg-canvas">
                        Dashboard Admin
                    </a>
                    <form method="POST" action="{{ route('auth.logout') }}">
                        @csrf
                        <button type="submit" class="inline-flex h-11 items-center justify-center gap-2 rounded-control border-[0.667px] border-line bg-surface px-4 text-xs font-semibold text-ink transition-colors hover:bg-canvas">
                            <x-fas-arrow-right-from-bracket class="size-[17px]" />
                            Keluar
                        </button>
                    </form>
                </div>
            </div>

            <div class="space-y-6 pt-6">
                @if (session('success'))
                    <div class="rounded-control border-[0.667px] border-success/30 bg-success-soft p-4 text-sm text-success" role="status">
                        {{ session('success') }}
                    </div>
                @endif

                @if ($errors->any())
                    <div class="rounded-card border-[0.667px] border-danger/30 bg-danger-soft p-4 text-sm text-danger" role="alert">
                        <ul class="list-disc ps-5">
                            @foreach ($errors->all() as $message)
                                <li>{{ $message }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <section class="rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card" aria-label="Konfigurasi aplikasi">
                    <h2 class="font-display text-lg leading-[23.4px] tracking-[-0.25px] text-ink">Aplikasi</h2>
                    <dl class="grid gap-4 pt-4 text-sm sm:grid-cols-3">
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-wide text-muted">Nama aplikasi</dt>
                            <dd class="pt-1 font-semibold text-ink">{{ $appName }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-wide text-muted">Lingkungan</dt>
                            <dd class="pt-1 font-semibold text-ink">{{ $appEnv }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-wide text-muted">Nama fasilitas</dt>
                            <dd class="pt-1 font-semibold text-ink">{{ $facilityName }}</dd>
                        </div>
                    </dl>
                </section>

                <section class="rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card" aria-label="Konfigurasi layanan simulasi">
                    <h2 class="font-display text-lg leading-[23.4px] tracking-[-0.25px] text-ink">Layanan Simulasi</h2>
                    <dl class="grid gap-4 pt-4 text-sm sm:grid-cols-3">
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-wide text-muted">URL dasar</dt>
                            <dd class="pt-1 font-semibold text-ink">{{ $simBaseUrl }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-wide text-muted">ID lini produksi</dt>
                            <dd class="pt-1 font-semibold text-ink">{{ $simLineId }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-wide text-muted">Batas waktu (detik)</dt>
                            <dd class="pt-1 font-semibold text-ink">{{ $simTimeout }}</dd>
                        </div>
                    </dl>
                </section>

                <section class="rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card" aria-label="Ketentuan data dan pendaftaran">
                    <h2 class="font-display text-lg leading-[23.4px] tracking-[-0.25px] text-ink">Ketentuan Data &amp; Pendaftaran</h2>
                    <dl class="grid gap-4 pt-4 text-sm sm:grid-cols-2">
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-wide text-muted">Berkas permintaan</dt>
                            <dd class="pt-1 leading-6 text-ink">Satu berkas wajib diunggah (kolom <code>date</code> dan <code>demand</code>).</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-wide text-muted">Dataset permintaan</dt>
                            <dd class="pt-1 leading-6 text-ink">minimal 5 baris; peringatan jika kurang dari 50 baris (risiko overfit LSTM).</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-wide text-muted">Kebijakan pendaftaran</dt>
                            <dd class="pt-1 leading-6 text-ink">{{ $registrationPolicy }}</dd>
                        </div>
                    </dl>
                </section>

                <section class="rounded-card border-[0.667px] border-danger/40 bg-surface p-6 shadow-card" aria-label="Mode perawatan">
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                        <div>
                            <h2 class="font-display text-lg leading-[23.4px] tracking-[-0.25px] text-danger">Mode Perawatan</h2>
                            <p class="pt-1 text-sm text-muted">Saat aktif, seluruh aplikasi berada di halaman perawatan dan tidak dapat diakses pengguna. Halaman ini tetap dapat diakses admin untuk menonaktifkannya; bila tidak dapat masuk, jalankan <code>php artisan up</code> di server.</p>
                        </div>
                        @if ($isMaintenance)
                            <x-badge tone="danger" icon="fas-triangle-exclamation">{{ $maintenanceStatusText }}</x-badge>
                        @else
                            <x-badge tone="success" icon="fas-circle-check">{{ $maintenanceStatusText }}</x-badge>
                        @endif
                    </div>

                    @if ($isMaintenance)
                        <form method="POST" action="{{ route('admin.settings.maintenance') }}" onsubmit="return confirm('Nonaktifkan mode perawatan? Aplikasi kembali dapat diakses.');" class="pt-4">
                            @csrf
                            <input type="hidden" name="enabled" value="0">
                            <button type="submit" class="inline-flex h-11 items-center justify-center gap-2 rounded-control border-[0.667px] border-line bg-surface px-4 text-xs font-semibold text-ink transition-colors hover:bg-canvas">
                                Nonaktifkan Mode Perawatan
                            </button>
                        </form>
                    @else
                        <form method="POST" action="{{ route('admin.settings.maintenance') }}" onsubmit="return confirm('Aktifkan mode perawatan? Seluruh pengguna tidak dapat mengakses aplikasi.');" class="pt-4">
                            @csrf
                            <input type="hidden" name="enabled" value="1">
                            <button type="submit" class="inline-flex h-11 items-center justify-center gap-2 rounded-control border-[0.667px] border-danger/40 bg-surface px-4 text-xs font-semibold text-danger transition-colors hover:bg-danger-soft">
                                Aktifkan Mode Perawatan
                            </button>
                        </form>
                    @endif
                </section>
            </div>
        </main>
    </body>
</html>
