@php
    $items = config('planoptima.navigation', []);
    $facilityName = config('planoptima.facility_name');
    $initials = collect(explode(' ', $facilityName))
        ->filter()
        ->take(2)
        ->map(fn (string $part): string => mb_substr($part, 0, 1))
        ->implode('');
@endphp

<div
    x-show="sidebarOpen"
    x-cloak
    x-transition.opacity
    class="fixed inset-0 z-40 bg-ink/30 backdrop-blur-[1px] lg:hidden"
    @click="sidebarOpen = false"
    aria-hidden="true"
></div>

<aside
    id="main-navigation"
    class="fixed inset-y-0 left-0 z-50 flex w-[240px] -translate-x-full flex-col border-r-[0.667px] border-line bg-surface px-4 pb-5 pt-6 transition-transform duration-200 ease-out lg:translate-x-0"
    :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'"
    aria-label="Navigasi utama"
>
    <div class="flex items-center gap-[10px] px-2 pb-6">
        <span class="grid size-[34px] shrink-0 place-items-center rounded-control bg-brand-strong text-white">
            <x-fas-bread-slice class="size-5" />
        </span>
        <span class="font-display text-[21px] font-bold leading-[30px] tracking-[-0.4px] text-ink">
            PlanOptima
        </span>
    </div>

    <div class="pb-6">
        <div class="flex w-full items-center gap-[9px] rounded-[12px] border-[0.667px] border-line bg-canvas p-[10px]">
            <span class="grid size-[34px] shrink-0 place-items-center rounded-[9px] bg-brand-mid font-display text-xs font-semibold text-white">
                {{ $initials }}
            </span>
            <span class="min-w-0">
                <span class="block truncate font-display text-xs font-semibold text-ink">{{ $facilityName }}</span>
                <span class="block pt-0.5 text-[10px] leading-[14.5px] text-muted">Manajer Produksi</span>
            </span>
        </div>
    </div>

    <nav class="flex-1" aria-label="Ruang kerja">
        <p class="px-3 text-[10px] font-bold tracking-[1.2px] text-muted">RUANG KERJA</p>

        <div class="mt-2 space-y-[3px]">
            @foreach ($items as $item)
                @php
                    $isActive = isset($item['route'])
                        ? request()->routeIs($item['route'])
                        : request()->route('feature') === ($item['feature'] ?? null);
                    $href = isset($item['route'])
                        ? route($item['route'])
                        : route('features.show', $item['feature']);
                @endphp

                <a
                    href="{{ $href }}"
                    class="flex h-[43px] items-center gap-3 rounded-control px-3 transition-colors {{ $isActive ? 'bg-brand-strong text-white shadow-toggle' : 'text-muted hover:bg-canvas hover:text-ink' }}"
                    @if ($isActive) aria-current="page" @endif
                >
                    @svg($item['icon'], 'size-[19px] shrink-0')
                    <span class="text-[13px] font-medium leading-[18.85px]">{{ $item['label'] }}</span>
                </a>
            @endforeach
        </div>
    </nav>

    <div class="pt-4">
        <form method="POST" action="{{ route('auth.logout') }}">
            @csrf
            <button
                type="submit"
                class="flex h-[43px] w-full items-center gap-3 rounded-control px-3 text-muted transition-colors hover:bg-canvas hover:text-ink"
            >
                <x-fas-arrow-right-from-bracket class="size-[19px]" />
                <span class="text-[13px] font-medium">Keluar</span>
            </button>
        </form>
    </div>
</aside>
