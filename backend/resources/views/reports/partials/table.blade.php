@php
    $table = $table ?? [];
    $label = $label ?? 'Tabel laporan';
    $caption = $caption ?? null;
    $note = $note ?? null;
@endphp

<x-t11.data-table
    :table="$table"
    :label="$label"
    :caption="$caption"
    class="t15-report-table"
/>

@if ($note)
    <p class="mt-2 text-[0.75rem] text-[var(--text-secondary)]">{{ $note }}</p>
@endif
