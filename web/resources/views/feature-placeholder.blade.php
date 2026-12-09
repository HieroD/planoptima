<x-layouts.app :title="$definition['label']">
    <div class="mx-auto max-w-[1600px] px-4 pb-28 pt-6 sm:px-6 lg:px-8">
        <div>
            <h1 class="font-display text-[28px] leading-[33.6px] tracking-[-0.7px] text-ink">{{ $definition['label'] }}</h1>
            <p class="pt-1 text-sm leading-[20.3px] text-muted">{{ $definition['description'] }}</p>
        </div>

        <div class="pt-6">
            <x-empty-state
                :icon="$definition['icon']"
                title="Halaman ini sedang disiapkan"
                description="Fitur ini akan tersedia pada milestone berikutnya. Dashboard produksi sudah dapat digunakan untuk melihat ringkasan data yang tersedia."
            >
                <x-slot:actions>
                    <a href="{{ route('dashboard') }}" class="inline-flex h-11 items-center justify-center gap-2 rounded-control bg-brand-strong px-4 text-xs font-semibold text-white transition-colors hover:bg-ink">
                        <x-fas-arrow-left class="size-[17px]" />
                        Kembali ke Dashboard
                    </a>
                </x-slot:actions>
            </x-empty-state>
        </div>
    </div>
</x-layouts.app>
