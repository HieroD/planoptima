@props([
    'tone' => 'neutral',
    'icon' => null,
])

@php
    $toneClasses = match ($tone) {
        'success' => 'bg-success-soft text-success',
        'danger' => 'bg-danger-soft text-danger',
        'warning' => 'bg-warning-soft text-warning',
        'info' => 'bg-brand-soft text-brand-strong',
        default => 'bg-canvas text-muted',
    };
@endphp

<span class="inline-flex items-center gap-[3px] rounded-pill px-[9px] py-1 text-[10px] font-bold leading-[14.5px] {{ $toneClasses }}">
    @if ($icon)
        @svg($icon, 'size-[13px] shrink-0')
    @endif

    <span>{{ $slot }}</span>
</span>
