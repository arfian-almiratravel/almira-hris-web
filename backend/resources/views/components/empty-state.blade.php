@props([
    'title' => 'Belum ada data',
    'description' => null,
    'icon' => 'inbox',
    'actionLabel' => null,
    'actionHref' => null,
    'live' => false,
])

<div
    {{ $attributes->merge(['class' => 'state-block']) }}
    @if ($live) role="status" aria-live="polite" @endif
>
    <span class="inline-flex h-11 w-11 items-center justify-center rounded-full bg-[var(--surface-subtle)] text-[var(--text-secondary)]" aria-hidden="true">
        <x-icon :name="$icon" :size="22" />
    </span>
    <p class="state-title">{{ $title }}</p>
    @if ($description)
        <p class="state-description">{{ $description }}</p>
    @endif

    @if ($actionLabel && $actionHref)
        <div class="mt-2">
            <a href="{{ $actionHref }}" class="btn btn-secondary btn-sm">
                <x-icon name="plus" :size="16" />
                {{ $actionLabel }}
            </a>
        </div>
    @endif

    {{ $slot }}
</div>
