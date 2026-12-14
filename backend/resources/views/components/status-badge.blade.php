@props([
    'status' => 'neutral',
    'label' => null,
    'icon' => null,
])

@php
    $tone = in_array($status, ['success', 'danger', 'warning', 'neutral', 'accent'], true)
        ? $status
        : 'neutral';

    $iconMap = [
        'success' => 'check-circle',
        'danger' => 'x-circle',
        'warning' => 'alert',
        'neutral' => 'dot',
        'accent' => 'dot',
    ];

    $resolvedIcon = $icon ?? ($iconMap[$tone] ?? 'dot');
    $resolvedLabel = $label ?? ucfirst($status);
@endphp

<span {{ $attributes->merge(['class' => 'badge badge-' . $tone]) }}>
    <x-icon :name="$resolvedIcon" :size="14" />
    <span>{{ $resolvedLabel }}</span>
</span>
