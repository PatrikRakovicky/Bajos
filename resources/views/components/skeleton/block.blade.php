@props(['rounded' => 'md'])

@php
    $radius = match ($rounded) {
        'none' => '0',
        'full' => '9999px',
        '3xl' => '1.5rem',
        'xl' => '0.75rem',
        'lg' => 'var(--radius-wk-lg)',
        default => 'var(--radius-wk-md)',
    };
@endphp

<div aria-hidden="true" {{ $attributes->class(['wk-skeleton shrink-0']) }}
    style="background: var(--color-wk-bg-skeleton); border-radius: {{ $radius }};"></div>
