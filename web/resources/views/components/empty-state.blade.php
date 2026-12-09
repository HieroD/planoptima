@props([
    'icon' => 'fas-circle-info',
    'title',
    'description',
    'tone' => 'brand',
])

@php
    $iconClasses = match ($tone) {
        'danger' => 'bg-danger-soft text-danger',
        'warning' => 'bg-warning-soft text-warning',
        default => 'bg-brand-soft text-brand-strong',
    };
@endphp

<section class="mx-auto max-w-3xl rounded-card border-[0.667px] border-line bg-surface p-8 text-center shadow-card sm:p-12">
    <span class="mx-auto grid size-16 place-items-center rounded-2xl {{ $iconClasses }}">
        @svg($icon, 'size-7')
    </span>

    <h2 class="pt-5 font-display text-2xl leading-tight tracking-[-0.3px] text-ink">{{ $title }}</h2>
    <p class="mx-auto max-w-xl pt-2 text-sm leading-6 text-muted">{{ $description }}</p>

    @isset($steps)
        <div class="pt-8 text-left">{{ $steps }}</div>
    @endisset

    @isset($actions)
        <div class="flex flex-col items-center justify-center gap-3 pt-8 sm:flex-row">{{ $actions }}</div>
    @endisset
</section>
