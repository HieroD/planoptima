@props(['title' => 'Dashboard Produksi'])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ $title }} — {{ config('app.name', 'PlanOptima') }}</title>

        @fonts
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="min-h-dvh bg-canvas font-sans text-ink">
        <a
            href="#main-content"
            class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-[100] focus:rounded-control focus:bg-surface focus:px-4 focus:py-2 focus:text-sm focus:font-semibold focus:text-ink focus:shadow-card"
        >
            Lewati ke konten
        </a>

        <div x-data="{ sidebarOpen: false }" class="min-h-dvh">
            <x-shell.sidebar />

            <div class="lg:pl-[240px]">
                <x-shell.header :title="$title" />

                <main id="main-content" class="min-h-[calc(100dvh-72px)]">
                    {{ $slot }}
                </main>
            </div>
        </div>
    </body>
</html>
