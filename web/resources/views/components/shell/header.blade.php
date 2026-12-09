@props(['title' => 'Dashboard Produksi'])

@php
    $managerName = auth()->user()?->name ?? config('planoptima.manager_fallback');
    $managerRole = 'Manajer Produksi';
    $initials = collect(explode(' ', $managerName))
        ->filter()
        ->take(2)
        ->map(fn (string $part): string => mb_substr($part, 0, 1))
        ->implode('');
@endphp

<header class="sticky top-0 z-30 flex h-[72px] items-center justify-between border-b-[0.667px] border-line bg-surface px-4 sm:px-6 lg:px-8">
    <div class="flex min-w-0 items-center gap-3">
        <button
            type="button"
            class="grid size-[38px] shrink-0 place-items-center rounded-control border-[0.667px] border-line bg-surface text-ink lg:hidden"
            @click="sidebarOpen = ! sidebarOpen"
            :aria-expanded="sidebarOpen"
            aria-controls="main-navigation"
            aria-label="Buka navigasi"
        >
            <x-fas-bars class="size-[19px]" />
        </button>

        <nav class="flex min-w-0 items-center gap-[9px] text-xs" aria-label="Breadcrumb">
            <span class="truncate font-medium leading-[17.4px] text-muted">PlanOptima</span>
            <span class="font-medium leading-[17.4px] text-muted" aria-hidden="true">/</span>
            <span class="truncate font-semibold leading-[17.4px] text-ink">{{ $title }}</span>
        </nav>
    </div>

    <div class="flex items-center gap-3">
        <div class="relative" x-data="{ open: false }" @keydown.escape.window="open = false">
            <button
                type="button"
                class="relative grid size-[38px] place-items-center rounded-control border-[0.667px] border-line bg-surface text-ink transition-colors hover:bg-canvas"
                @click="open = ! open"
                :aria-expanded="open"
                aria-label="Notifikasi"
            >
                <x-fas-bell class="size-[19px]" />
                <span class="absolute left-[23px] top-[7px] size-[7px] rounded-full border-[0.667px] border-white bg-danger" aria-hidden="true"></span>
            </button>

            <div
                x-show="open"
                x-cloak
                x-transition
                @click.outside="open = false"
                class="absolute right-0 top-[46px] w-64 rounded-control border-[0.667px] border-line bg-surface p-4 text-sm text-muted shadow-card"
            >
                Belum ada notifikasi baru.
            </div>
        </div>

        <a
            href="{{ route('features.show', 'profil') }}"
            class="flex items-center gap-[9px] rounded-control bg-surface p-[3px] transition-colors hover:bg-canvas"
            aria-label="Buka profil pengguna"
        >
            <span class="grid size-9 place-items-center rounded-control bg-brand-strong font-display text-xs font-bold text-white">
                {{ $initials }}
            </span>
            <span class="hidden min-w-0 flex-col text-left sm:flex">
                <span class="truncate text-xs font-bold leading-[17.4px] text-ink">{{ $managerName }}</span>
                <span class="truncate text-[10px] font-normal leading-[14.5px] text-muted">{{ $managerRole }}</span>
            </span>
            <x-fas-chevron-down class="hidden size-4 shrink-0 text-muted sm:block" />
        </a>
    </div>
</header>
