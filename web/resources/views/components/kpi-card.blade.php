@props([
    'title',
    'icon',
    'value' => '—',
    'hint' => null,
    'badge' => null,
    'badgeIcon' => null,
])

<article class="flex min-h-[185px] flex-col rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card">
    <div class="flex items-start justify-between">
        <span class="grid size-9 place-items-center rounded-control bg-brand-soft text-brand-strong">
            @svg($icon, 'size-[19px]')
        </span>
        <span class="text-sm leading-[20.3px] tracking-[2px] text-line" aria-hidden="true">•••</span>
    </div>

    <p class="pt-3 text-[11px] leading-[15.95px] text-muted">{{ $title }}</p>

    <p class="pt-0.5 font-display text-[28px] font-bold leading-[42px] tracking-[-1px] {{ $value === '—' ? 'text-muted' : 'text-ink' }}">
        {{ $value }}
    </p>

    <div class="flex min-h-[27px] items-center gap-1.5 pt-1.5">
        @if ($badge)
            <x-badge :tone="$badge['tone']" :icon="$badgeIcon">{{ $badge['label'] }}</x-badge>
        @elseif ($hint)
            <p class="text-[10px] leading-[14.5px] text-muted">{{ $hint }}</p>
        @endif
    </div>
</article>
