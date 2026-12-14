@props([
    'filterFields' => [],
    'hiddenFilterFields' => [],
    'action' => null,
    'resetHref' => null,
    'timezone' => null,
    'id' => 'attendance-filters',
    'activeFilterCount' => 0,
])

@php
    $formAction = $action ?? url()->current();
    $resetUrl = $resetHref ?? $formAction;
    $visibleNames = collect($filterFields)->pluck('name')->all();
    $hiddenFields = collect($hiddenFilterFields)->reject(
        fn (array $field): bool => in_array($field['name'] ?? null, $visibleNames, true)
    );
@endphp

<div class="space-y-3" data-attendance-filters>
    <x-filter-bar
        :id="$id"
        :action="$formAction"
        :fields="$filterFields"
        :count="$activeFilterCount > 0 ? $activeFilterCount : null"
        count-label="filter aktif"
        :reset-href="$resetUrl"
        :timezone="$timezone"
    />

    {{-- Hidden state travels with the visible filter form via `form`. --}}
    @foreach ($hiddenFields as $field)
        <input
            type="hidden"
            name="{{ $field['name'] }}"
            value="{{ $field['value'] ?? '' }}"
            form="{{ $id }}"
        >
    @endforeach
</div>
