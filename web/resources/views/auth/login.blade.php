<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>Masuk - {{ config('app.name', 'PlanOptima') }}</title>

        @fonts
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="min-h-dvh bg-canvas font-sans text-ink">
        <main class="mx-auto flex min-h-dvh w-full max-w-md items-center px-4 py-10">
            <section class="w-full rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card sm:p-8" aria-labelledby="login-title">
                <h1 id="login-title" class="font-display text-2xl font-bold tracking-[-0.5px] text-ink">Masuk</h1>
                <p class="pt-1 text-sm leading-[20.3px] text-muted">Masuk ke ruang kerja PlanOptima sesuai peran akun Anda.</p>

                @if (session('success'))
                    <div class="mt-6 rounded-control border-[0.667px] border-success/30 bg-success-soft p-4 text-sm text-success" role="status">
                        {{ session('success') }}
                    </div>
                @endif

                @if ($errors->any())
                    <div class="mt-6 rounded-control border-[0.667px] border-danger/30 bg-danger-soft p-4 text-sm text-danger" role="alert">
                        <ul class="list-disc ps-5">
                            @foreach ($errors->all() as $message)
                                <li>{{ $message }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <form method="POST" action="{{ route('auth.login.store') }}" class="mt-6 flex flex-col gap-4">
                    @csrf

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
                            autocomplete="current-password"
                            class="mt-2 block w-full rounded-control border-[0.667px] border-line bg-canvas px-3 py-2 text-sm text-ink"
                        >
                        @error('password')
                            <p class="pt-1 text-xs text-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    <label class="flex cursor-pointer items-center gap-2 text-sm text-muted">
                        <input type="checkbox" name="remember" value="1" class="size-4 rounded-control border-line">
                        Ingat saya
                    </label>

                    <button
                        type="submit"
                        class="inline-flex h-11 items-center justify-center rounded-control bg-brand-strong px-4 text-sm font-semibold text-white transition-colors hover:bg-ink"
                    >
                        Masuk
                    </button>
                </form>

                <p class="pt-5 text-center text-sm text-muted">
                    Belum punya akun?
                    <a href="{{ route('auth.signup') }}" class="font-semibold text-brand-strong hover:text-ink">Daftar sebagai Manajer Produksi</a>
                </p>
            </section>
        </main>
    </body>
</html>
