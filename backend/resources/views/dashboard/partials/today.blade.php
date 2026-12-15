@php
    $mode = $todayPanel['mode'] ?? 'empty';
    $rows = $todayPanel['rows'] ?? [];
    $note = $todayPanel['note'] ?? '';
    $emptyText = $todayPanel['empty'] ?? 'Tidak ada data kehadiran hari ini.';

    $columns = [
        ['key' => 'employee', 'label' => 'Karyawan'],
        ['key' => 'shift', 'label' => 'Shift'],
        ['key' => 'clock_in', 'label' => 'Masuk'],
        ['key' => 'clock_out', 'label' => 'Keluar'],
        ['key' => 'status', 'label' => 'Status'],
    ];

    $clockHref = null;
    foreach ($quickActions as $action) {
        if (($action['label'] ?? '') === 'Clock in/out') {
            $clockHref = $action['href'];
            break;
        }
    }
@endphp

<section class="card" aria-labelledby="dashboard-today-heading" data-dashboard-today>
    <div class="flex items-center justify-between gap-2">
        <h2 id="dashboard-today-heading" class="text-[1rem] font-semibold">{{ $todayPanel['heading'] ?? 'Hari ini' }}</h2>
        @if ($note !== '')
            <span class="text-[0.75rem] text-[var(--text-secondary)]">{{ $note }}</span>
        @endif
    </div>

    @if ($mode === 'self')
        <div class="mt-3 flex flex-wrap items-center justify-between gap-3 rounded-[var(--radius-md)] bg-[var(--surface-subtle)] p-3">
            <p class="text-[0.875rem] font-medium">{{ $note !== '' ? $note : $emptyText }}</p>
            @if ($clockHref)
                <a href="{{ $clockHref }}" class="btn btn-primary btn-sm">
                    <x-icon name="clock" :size="16" />
                    Buka clock in/out
                </a>
            @endif
        </div>
    @elseif ($mode === 'table')
        @if (count($rows) === 0)
            <p class="mt-3 text-[0.8125rem] text-[var(--text-secondary)]" role="status">{{ $emptyText }}</p>
        @else
            <div class="mt-3">
                <x-t11.data-table
                    :table="[
                        'columns' => $columns,
                        'rows' => $rows,
                        'empty' => ['title' => $emptyText],
                    ]"
                    label="Kehadiran hari ini"
                />
            </div>
        @endif
    @else
        <p class="mt-3 text-[0.8125rem] text-[var(--text-secondary)]" role="status">{{ $emptyText }}</p>
    @endif
</section>
