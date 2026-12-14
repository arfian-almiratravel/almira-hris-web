@props([
    'filters' => [],
    'filterFields' => [],
    'hiddenFilterFields' => [],
    'activeFilterCount' => 0,
    'action' => null,
    'resetHref' => null,
    'id' => 'approval-filters',
])

@php
    $formAction = $action ?? url()->current();
    $resetUrl = $resetHref ?? $formAction;
    $count = (int) $activeFilterCount;
    $visibleNames = collect($filterFields)->pluck('name')->all();
    $hiddenFields = collect($hiddenFilterFields)->reject(
        fn ($field) => in_array($field['name'] ?? null, $visibleNames, true)
    );
@endphp

<div class="space-y-3" data-approval-filters>
    <x-filter-bar
        :id="$id"
        :action="$formAction"
        :fields="$filterFields"
        :count="$count > 0 ? $count : null"
        count-label="filter aktif"
        :reset-href="$resetUrl"
    />

    {{-- Hidden sort/direction travel with the visible filter form. --}}
    @foreach ($hiddenFields as $field)
        <input
            type="hidden"
            name="{{ $field['name'] }}"
            value="{{ $field['value'] ?? '' }}"
            form="{{ $id }}"
        >
    @endforeach
</div>
