@props([
    'action' => null,
    'fields' => [],
    'resetHref' => null,
    'count' => null,
    'countLabel' => 'hasil',
    'submitLabel' => 'Terapkan',
    'timezone' => null,
])

@php
    $formAction = $action ?? url()->current();
    $resetUrl = $resetHref ?? $formAction;
@endphp

<form
    {{ $attributes->merge(['class' => 'filter-bar']) }}
    method="get"
    action="{{ $formAction }}"
    role="search"
    aria-label="Filter data"
>
    @foreach ($fields as $field)
        @php
            $attributes = $field['inputAttributes'] ?? [];
            if (! empty($field['debounce'])) {
                $attributes['data-debounce'] = $field['debounce'];
            }
        @endphp
        <x-form-field
            :label="$field['label'] ?? null"
            :name="$field['name']"
            :id="$field['id'] ?? null"
            :type="$field['type'] ?? 'search'"
            :value="$field['value'] ?? null"
            :placeholder="$field['placeholder'] ?? null"
            :options="$field['options'] ?? []"
            :input-attributes="$attributes"
            class="flex-1 basis-48"
        />
    @endforeach

    <div class="flex w-full flex-wrap items-center gap-2 pt-1 sm:w-auto">
        @if ($timezone)
            <span class="text-[0.75rem] text-[var(--text-secondary)]">
                <x-icon name="clock" :size="13" class="inline align-[-2px]" />
                Zona waktu: {{ $timezone }}
            </span>
        @endif

        @if ($count !== null)
            <span class="badge badge-neutral">
                <x-icon name="filter" :size="14" />
                <span data-filter-count>{{ $count }}</span>
                <span>{{ $countLabel }}</span>
            </span>
        @endif

        <a
            href="{{ $resetUrl }}"
            class="btn btn-ghost btn-sm"
            data-filter-reset
            aria-disabled="true"
        >
            Reset
        </a>

        <button type="submit" class="btn btn-secondary btn-sm">
            {{ $submitLabel }}
        </button>
    </div>
</form>
