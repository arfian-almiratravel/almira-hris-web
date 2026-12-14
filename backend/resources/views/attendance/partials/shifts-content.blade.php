@php
    $shifts = $shifts ?? ['columns' => [], 'rows' => [], 'pagination' => null, 'loading' => false, 'error' => null, 'empty' => null];
    $breadcrumbs = $breadcrumbs ?? [];
    $flash = array_merge(['status' => [], 'error' => null, 'warning' => null], $flash ?? []);
    $timezone = $timezone ?? 'Asia/Jakarta';
    $denied = (bool) ($denied ?? false);

    $shiftRows = $shifts['rows'] ?? [];
    $shiftsLoading = (bool) ($shifts['loading'] ?? false);
    $shiftEmpty = $shifts['empty'] ?? null;
@endphp

<section
    class="card"
    aria-labelledby="shift-master-heading"
    data-attendance-shifts
    @if ($shiftsLoading) aria-busy="true" @endif
>
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
            <h2 id="shift-master-heading" class="text-[1rem] font-semibold">Master shift</h2>
            <p class="mt-1 text-[0.8125rem] text-[var(--text-secondary)]">
                Daftar shift read-only. Lintas hari berarti jam selesai jatuh pada hari berikutnya; break dalam menit.
            </p>
        </div>
        <span class="badge badge-neutral">
            <x-icon name="shield" :size="14" />
            Read-only · backend T13-BE
        </span>
    </div>

    @if ($shiftsLoading)
        <div class="mt-4" aria-busy="true">
            <span class="skeleton block h-4 w-full"></span>
            <span class="skeleton mt-2 block h-4 w-3/4"></span>
            <p class="sr-only" role="status" aria-live="polite">Memuat master shift.</p>
        </div>
    @elseif (count($shiftRows) === 0)
        <div class="mt-4">
            <x-empty-state
                :title="$shiftEmpty['title'] ?? 'Belum ada shift'"
                :description="$shiftEmpty['description'] ?? 'Master shift belum tersedia pada tenant ini.'"
                icon="calendar"
            />
        </div>
    @else
        <div class="table-scroll mt-4" role="region" aria-label="Master shift read-only" tabindex="0">
            <table class="data-table">
                <caption class="sr-only">Daftar master shift read-only</caption>
                <thead>
                    <tr>
                        @foreach ($shifts['columns'] as $column)
                            <th scope="col" class="{{ ($column['numeric'] ?? false) ? 'cell-numeric' : '' }}">
                                {{ $column['label'] ?? ucfirst($column['key'] ?? '') }}
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($shiftRows as $row)
                        @php $cells = $row['cells'] ?? []; @endphp
                        <tr @if (! empty($row['id'])) data-row-id="{{ $row['id'] }}" @endif>
                            @foreach ($shifts['columns'] as $column)
                                @php
                                    $value = $cells[$column['key']] ?? null;
                                    $alignClass = ($column['numeric'] ?? false) ? 'cell-numeric' : '';
                                @endphp
                                @if ($loop->first)
                                    <th scope="row" class="{{ $alignClass }}">
                                        @include('components.partials.table-cell', ['value' => $value])
                                    </th>
                                @else
                                    <td class="{{ $alignClass }}">
                                        @include('components.partials.table-cell', ['value' => $value])
                                    </td>
                                @endif
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>
