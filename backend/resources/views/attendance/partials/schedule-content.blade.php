@php
    $title = $title ?? 'Jadwal & shift';
    $breadcrumbs = $breadcrumbs ?? [];
    $flash = array_merge(['status' => [], 'error' => null, 'warning' => null], $flash ?? []);
    $table = $table ?? ['columns' => [], 'rows' => [], 'pagination' => null, 'loading' => false, 'error' => null, 'empty' => null];
    $filters = $filters ?? [];
    $filterFields = $filterFields ?? [];
    $hiddenFilterFields = $hiddenFilterFields ?? [];
    $denied = (bool) ($denied ?? false);
    $pageError = $pageError ?? null;
    $timezone = $timezone ?? 'Asia/Jakarta';
    $links = $links ?? [];

    $rows = $table['rows'] ?? [];
    $tableLoading = (bool) ($table['loading'] ?? false);
    $hasPageError = is_array($pageError) && count($pageError) > 0;

    $activeFilterCount = collect(['employee_id', 'org_unit_id'])
        ->filter(fn (string $key): bool => ! empty($filters[$key]))
        ->count();
    $showFilteredSummary = ! $tableLoading && ! $hasPageError && ! $denied && count($rows) === 0 && $activeFilterCount > 0;
    $resetHref = $links['schedule'] ?? url()->current();
@endphp

<div
    class="mx-auto flex max-w-6xl flex-col gap-6"
    data-attendance
    data-attendance-schedule
>
    @include('attendance.partials.styles')

    <x-t11.page-header
        eyebrow="Kehadiran"
        :title="$title"
        subtitle="Jadwal shift per karyawan (read-only). Shift overnight ditandai lintas hari; break mengikuti master shift."
        :breadcrumbs="$breadcrumbs"
        :meta="'Zona waktu: '.$timezone"
    />

    <x-t11.flash :flash="$flash" />

    <div class="alert alert-info" role="note" data-schedule-readonly>
        <x-icon name="info" :size="18" />
        <div class="min-w-0">
            <p class="font-semibold">Jadwal bersifat read-only di UI</p>
            <p class="mt-1 text-[0.8125rem]">
                Shift dan schedule assignment dikelola backend T13-BE (unique per employee/tanggal, arsip bukan hard delete).
                Tidak ada form CRUD shift di T13-FE.
            </p>
        </div>
    </div>

    @if ($denied || $hasPageError)
        @include('attendance.partials.page-error', [
            'pageError' => $pageError,
            'denied' => $denied,
            'title' => 'Gagal memuat data',
        ])
    @else
        @include('attendance.partials.filters', [
            'filterFields' => $filterFields,
            'hiddenFilterFields' => $hiddenFilterFields,
            'action' => $links['schedule'] ?? url()->current(),
            'resetHref' => $resetHref,
            'timezone' => $timezone,
            'id' => 'schedule-filters',
            'activeFilterCount' => $activeFilterCount,
        ])

        @if ($showFilteredSummary)
            <div class="card-inner flex flex-wrap items-center justify-between gap-3 p-4" data-filtered-empty role="status" aria-live="polite">
                <div class="flex min-w-0 items-start gap-2">
                    <x-icon name="filter" :size="18" class="mt-0.5 shrink-0 text-[var(--text-secondary)]" />
                    <div class="min-w-0">
                        <p class="text-[0.8125rem] font-semibold text-[var(--text-primary)]">
                            <span data-active-filter-count>{{ $activeFilterCount }}</span> filter aktif
                        </p>
                        <p class="mt-0.5 text-[0.75rem] text-[var(--text-secondary)]">
                            Tidak ada jadwal yang cocok. Ubah rentang tanggal atau reset filter.
                        </p>
                    </div>
                </div>
                <a href="{{ $resetHref }}" class="btn btn-secondary btn-sm" data-filter-reset>
                    <x-icon name="refresh" :size="16" />
                    Reset filter
                </a>
            </div>
        @endif

        <x-t11.data-table
            :table="$table"
            class="attendance-table"
            label="Jadwal shift karyawan"
            caption="Jadwal shift read-only dengan tanggal kerja, shift, jam masuk/keluar, istirahat, dan status jadwal."
        />
    @endif
</div>
