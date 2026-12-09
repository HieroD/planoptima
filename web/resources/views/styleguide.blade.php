@php
    $colors = [
        'Canvas' => ['#e2eff6', 'bg-canvas'],
        'Surface' => ['#ffffff', 'bg-surface'],
        'Border' => ['#b7d7ea', 'bg-line'],
        'Ink' => ['#17324d', 'bg-ink'],
        'Muted' => ['#5b7a94', 'bg-muted'],
        'Brand' => ['#4893c6', 'bg-brand'],
        'Brand strong' => ['#35779f', 'bg-brand-strong'],
        'Brand mid' => ['#8dbedc', 'bg-brand-mid'],
        'Success' => ['#23885a', 'bg-success'],
        'Success soft' => ['#e7f6ef', 'bg-success-soft'],
        'Danger' => ['#c94b55', 'bg-danger'],
        'Danger soft' => ['#fdecee', 'bg-danger-soft'],
    ];
@endphp

<x-layouts.app title="Design Tokens">
    <div class="mx-auto max-w-[1600px] px-4 pb-28 pt-6 sm:px-6 lg:px-8">
        <div>
            <h1 class="font-display text-[28px] leading-[33.6px] tracking-[-0.7px] text-ink">Design Tokens</h1>
            <p class="pt-1 text-sm leading-[20.3px] text-muted">Token warna, tipografi, radius, bayangan, dan komponen dari Figma Dashboard.</p>
        </div>

        <div class="space-y-6 pt-6">
            <section class="rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card">
                <h2 class="font-display text-lg text-ink">Warna</h2>
                <div class="grid grid-cols-2 gap-3 pt-5 sm:grid-cols-3 xl:grid-cols-4">
                    @foreach ($colors as $name => [$hex, $class])
                        <div class="overflow-hidden rounded-control border-[0.667px] border-line">
                            <div class="h-16 {{ $class }}"></div>
                            <div class="bg-surface p-3">
                                <p class="text-xs font-semibold text-ink">{{ $name }}</p>
                                <code class="text-[11px] text-muted">{{ $hex }}</code>
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>

            <section class="rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card">
                <h2 class="font-display text-lg text-ink">Tipografi</h2>
                <div class="grid gap-6 pt-5 lg:grid-cols-2">
                    <div class="rounded-control bg-canvas p-5">
                        <p class="text-[10px] font-bold tracking-[1.2px] text-muted">Display · Poppins</p>
                        <p class="pt-3 font-display text-[28px] leading-[33.6px] tracking-[-0.7px] text-ink">Dashboard Produksi</p>
                        <p class="pt-2 font-display text-lg text-ink">Rekomendasi Produksi Terakhir</p>
                        <p class="pt-2 font-display text-[28px] font-bold tracking-[-1px] text-ink">14.250</p>
                    </div>
                    <div class="rounded-control bg-canvas p-5">
                        <p class="text-[10px] font-bold tracking-[1.2px] text-muted">Body · Inter</p>
                        <p class="pt-3 text-sm leading-6 text-ink">Ringkasan perencanaan dan kesiapan produksi Roti Makmur.</p>
                        <p class="pt-2 text-xs leading-[17.4px] text-muted">Permintaan aktual dan perkiraan mingguan.</p>
                        <p class="pt-2 text-[10px] leading-[14.5px] text-muted">+6,4% dari periode lalu · unit</p>
                    </div>
                </div>
            </section>

            <section class="grid gap-6 lg:grid-cols-2">
                <div class="rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card">
                    <h2 class="font-display text-lg text-ink">Radius &amp; Bayangan</h2>
                    <div class="grid gap-4 pt-5 sm:grid-cols-2">
                        <div class="rounded-card border-[0.667px] border-line bg-canvas p-5">
                            <p class="text-xs font-semibold text-ink">Card</p>
                            <code class="text-[11px] text-muted">rounded-card · 16px</code>
                        </div>
                        <div class="rounded-control border-[0.667px] border-line bg-canvas p-5">
                            <p class="text-xs font-semibold text-ink">Control</p>
                            <code class="text-[11px] text-muted">rounded-control · 10px</code>
                        </div>
                        <div class="rounded-card border-[0.667px] border-line bg-surface p-5 shadow-card">
                            <p class="text-xs font-semibold text-ink">Shadow card</p>
                            <code class="text-[11px] text-muted">shadow-card</code>
                        </div>
                        <div class="rounded-pill bg-canvas px-5 py-2">
                            <p class="text-xs font-semibold text-ink">Pill</p>
                            <code class="text-[11px] text-muted">rounded-pill</code>
                        </div>
                    </div>
                </div>

                <div class="rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card">
                    <h2 class="font-display text-lg text-ink">Kontrol &amp; Badge</h2>
                    <div class="flex flex-wrap items-center gap-3 pt-5">
                        <span class="inline-flex h-11 items-center rounded-control bg-brand-strong px-4 text-xs font-semibold text-white">Tombol utama</span>
                        <span class="inline-flex h-11 items-center rounded-control border-[0.667px] border-line bg-surface px-4 text-xs font-semibold text-ink">Tombol kedua</span>
                        <span class="inline-flex h-11 cursor-not-allowed items-center rounded-control bg-canvas px-4 text-xs font-semibold text-muted opacity-70">Nonaktif</span>
                    </div>
                    <div class="flex flex-wrap items-center gap-3 pt-5">
                        <x-badge tone="success" icon="fas-circle-check">LAYAK</x-badge>
                        <x-badge tone="danger" icon="fas-triangle-exclamation">TIDAK LAYAK</x-badge>
                        <x-badge tone="neutral" icon="fas-circle-info">Menunggu rencana</x-badge>
                        <x-badge tone="warning" icon="fas-circle-info">Perlu perhatian</x-badge>
                    </div>
                </div>
            </section>

            <section class="rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card">
                <h2 class="font-display text-lg text-ink">Ikon · Font Awesome</h2>
                <div class="flex flex-wrap gap-4 pt-5 text-muted">
                    @foreach (['fas-gauge-high', 'fas-database', 'fas-chart-line', 'fas-clipboard-list', 'fas-sliders', 'fas-industry', 'fas-clock-rotate-left', 'fas-bell', 'fas-calendar-days', 'fas-wallet', 'fas-bullseye', 'fas-users', 'fas-gears', 'fas-print'] as $icon)
                        <span class="grid size-10 place-items-center rounded-control bg-canvas">
                            @svg($icon, 'size-[19px]')
                        </span>
                    @endforeach
                </div>
            </section>

            <section>
                <h2 class="pb-4 font-display text-lg text-ink">Contoh Kartu KPI</h2>
                <div class="grid max-w-md grid-cols-1 gap-6">
                    <x-kpi-card title="Prediksi Permintaan" icon="fas-chart-line" value="14.250" hint="+6,4% dari periode lalu · unit" />
                </div>
            </section>

            <section>
                <h2 class="pb-4 font-display text-lg text-ink">Contoh Empty State</h2>
                <x-empty-state
                    icon="fas-file-circle-plus"
                    title="Belum ada data permintaan"
                    description="Unggah data permintaan historis untuk mulai menghitung prediksi, target produksi, dan rekomendasi."
                />
            </section>
        </div>
    </div>
</x-layouts.app>
