@php
    $filterFields = $filterFields ?? [];
    $hiddenFilterFields = $hiddenFilterFields ?? [];
    $action = $action ?? null;
    $resetHref = $resetHref ?? null;
    $timezone = $timezone ?? null;
    $activeFilterCount = (int) ($activeFilterCount ?? 0);
    $id = $id ?? 't15-report-filters';

    $formAction = $action ?? url()->current();
    $resetUrl = $resetHref ?? $formAction;
    $visibleNames = collect($filterFields)->pluck('name')->all();
    $hiddenFields = collect($hiddenFilterFields)->reject(
        fn (array $field): bool => in_array($field['name'] ?? null, $visibleNames, true)
    );
@endphp

<div class="space-y-3" data-t15-report-filters>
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
