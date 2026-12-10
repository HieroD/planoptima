<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>Daftar — {{ config('app.name', 'PlanOptima') }}</title>

        @fonts
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="min-h-dvh bg-canvas font-sans text-ink">
        <main class="mx-auto flex min-h-dvh w-full max-w-md items-center px-4 py-10">
            <section class="w-full rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card sm:p-8" aria-labelledby="signup-title">
                <h1 id="signup-title" class="font-display text-2xl font-bold tracking-[-0.5px] text-ink">Daftar</h1>
                <p class="pt-1 text-sm leading-[20.3px] text-muted">Buat akun Manajer Produksi baru. Akun aktif setelah disetujui administrator.</p>

                <div class="mt-6 rounded-control border-[0.667px] border-warning/30 bg-warning-soft p-4 text-sm text-warning" role="note">
                    Pendaftaran akun Admin hanya melalui administrator organisasi.
                </div>

                @if ($errors->any())
                    <div class="mt-6 rounded-control border-[0.667px] border-danger/30 bg-danger-soft p-4 text-sm text-danger" role="alert">
                        <ul class="list-disc ps-5">
                            @foreach ($errors->all() as $message)
                                <li>{{ $message }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <form method="POST" action="{{ route('auth.signup.store') }}" class="mt-6 flex flex-col gap-4">
                    @csrf

                    <div>
                        <label for="name" class="text-sm font-semibold text-ink">Nama Lengkap</label>
                        <input
                            id="name"
                            type="text"
                            name="name"
                            required
                            autocomplete="name"
                            value="{{ old('name') }}"
                            class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink"
                        >
                        @error('name')
                            <p class="pt-1 text-xs text-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="facility_name" class="text-sm font-semibold text-ink">Nama UMKM</label>
                        <input
                            id="facility_name"
                            type="text"
                            name="facility_name"
                            required
                            autocomplete="organization"
                            value="{{ old('facility_name') }}"
                            class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink"
                        >
                        @error('facility_name')
                            <p class="pt-1 text-xs text-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="industry_type" class="text-sm font-semibold text-ink">Jenis Industri</label>
                        <input
                            id="industry_type"
                            type="text"
                            name="industry_type"
                            required
                            value="{{ old('industry_type') }}"
                            class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink"
                        >
                        @error('industry_type')
                            <p class="pt-1 text-xs text-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="email" class="text-sm font-semibold text-ink">Email</label>
                        <input
                            id="email"
                            type="email"
                            name="email"
                            required
                            autocomplete="email"
                            value="{{ old('email') }}"
                            class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink"
                        >
                        @error('email')
                            <p class="pt-1 text-xs text-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="password" class="text-sm font-semibold text-ink">Kata Sandi</label>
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
                        <label for="password_confirmation" class="text-sm font-semibold text-ink">Konfirmasi Kata Sandi</label>
                        <input
                            id="password_confirmation"
                            type="password"
                            name="password_confirmation"
                            required
                            autocomplete="new-password"
                            class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink"
                        >
                    </div>

                    <label class="flex cursor-pointer items-start gap-2 text-sm text-muted">
                        <input type="checkbox" name="tos" value="1" class="mt-0.5 size-4 shrink-0 rounded-control border-line" @checked(old('tos'))>
                        <span>Saya menyetujui syarat penggunaan PlanOptima.</span>
                    </label>
                    @error('tos')
                        <p class="-mt-2 text-xs text-danger">{{ $message }}</p>
                    @enderror

                    <button
                        type="submit"
                        class="inline-flex h-11 items-center justify-center rounded-control bg-brand-strong px-4 text-sm font-semibold text-white transition-colors hover:bg-ink"
                    >
                        Daftar
                    </button>
                </form>

                <p class="pt-5 text-center text-sm text-muted">
                    Sudah punya akun?
                    <a href="{{ route('auth.login') }}" class="font-semibold text-brand-strong hover:text-ink">Masuk</a>
                </p>
            </section>
        </main>
    </body>
</html>
