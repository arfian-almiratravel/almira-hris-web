@php
    $visible = (bool) ($upcoming['visible'] ?? false);
    $rows = $upcoming['rows'] ?? [];
    $empty = $upcoming['empty'] ?? 'Tidak ada cuti terjadwal dalam 7 hari.';

    $columns = [
        ['key' => 'employee', 'label' => 'Karyawan'],
        ['key' => 'dates', 'label' => 'Tanggal'],
        ['key' => 'policy', 'label' => 'Kebijakan'],
        ['key' => 'status', 'label' => 'Status'],
    ];
@endphp

@if ($visible)
    <section class="card" aria-labelledby="dashboard-upcoming-heading" data-dashboard-upcoming-leave>
        <h2 id="dashboard-upcoming-heading" class="text-[1rem] font-semibold">Cuti mendatang</h2>
        <p class="mt-1 text-[0.75rem] text-[var(--text-secondary)]">7 hari ke depan sesuai cakupan Anda.</p>

        @if (count($rows) === 0)
            <p class="mt-3 text-[0.8125rem] text-[var(--text-secondary)]" role="status">{{ $empty }}</p>
        @else
            <div class="mt-3">
                <x-t11.data-table
                    :table="[
                        'columns' => $columns,
                        'rows' => $rows,
                        'empty' => ['title' => $empty],
                    ]"
                    label="Cuti mendatang"
                />
            </div>
        @endif
    </section>
@endif
