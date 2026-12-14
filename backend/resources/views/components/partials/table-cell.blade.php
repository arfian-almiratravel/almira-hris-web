@php
    $isArray = is_array($value);
    $isBlank = ! $isArray && ($value === null || $value === '');
@endphp

@if ($isBlank)
    <span class="text-[var(--text-muted)]" aria-label="Tidak ada data">—</span>
@elseif ($isArray)
    <span class="flex flex-col gap-0.5">
        <span class="flex flex-wrap items-center gap-2">
            @if (! empty($value['badge']))
                <x-status-badge
                    :status="$value['badge']['status'] ?? 'neutral'"
                    :label="$value['badge']['label'] ?? null"
                />
            @endif
            @if (! empty($value['link']))
                <a href="{{ $value['link'] }}">{{ $value['text'] ?? $value['link'] }}</a>
            @elseif (isset($value['text']))
                <span>{{ $value['text'] }}</span>
            @endif
        </span>
        @if (! empty($value['meta']))
            <span class="text-[0.75rem] text-[var(--text-secondary)]">{{ $value['meta'] }}</span>
        @endif
    </span>
@else
    {{ $value }}
@endif
