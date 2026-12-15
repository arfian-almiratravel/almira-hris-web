@php
    $table = $table ?? [];
    $label = $label ?? 'Tabel laporan';
    $caption = $caption ?? null;
    $note = $note ?? null;
    $pageCapped = (bool) ($table['page_capped'] ?? false);
    $maxVisibleRows = (int) ($table['max_visible_rows'] ?? 0);
@endphp

@if ($pageCapped)
    <div class="alert alert-warning" role="status" aria-live="polite" data-t15-page-capped>
        <x-icon name="info" :size="16" />
        <span>
            Hanya {{ $maxVisibleRows }} baris pertama yang dapat ditampilkan untuk filter ini.
            Persempit rentang tanggal/status atau gunakan ekspor CSV untuk data lengkap.
        </span>
    </div>
@endif

<x-t11.data-table
    :table="$table"
    :label="$label"
    :caption="$caption"
    class="t15-report-table"
/>

@if ($note)
    <p class="mt-2 text-[0.75rem] text-[var(--text-secondary)]">{{ $note }}</p>
@endif
