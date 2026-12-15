@extends('layouts.app')

@section('content')
    @php
        $denied = (bool) ($denied ?? false);
        $pageError = $pageError ?? null;
        $hasPageError = is_array($pageError) && count($pageError) > 0;
        $filters = $filters ?? [];
        $filterFields = $filterFields ?? [];
        $hiddenFilterFields = $hiddenFilterFields ?? [];
        $filterOptions = $filterOptions ?? [];
        $summary = $summary ?? [];
        $table = $table ?? ['columns' => [], 'rows' => [], 'loading' => false, 'error' => null, 'empty' => null];
        $export = $export ?? null;
        $can = array_merge(['export' => false, 'view_team' => false, 'view_all' => false], $can ?? []);
        $timezone = $timezone ?? ($summary['timezone'] ?? null);
        $scopeLabel = $scopeLabel ?? 'Cakupan mengikuti peran';
        $emptyState = $emptyState ?? [];
        $activeFilterCount = (int) ($activeFilterCount ?? 0);
        $tableLoading = (bool) ($table['loading'] ?? false);
        $tableRows = $table['rows'] ?? [];
        $showFilteredSummary = ! $tableLoading && ! $hasPageError && ! $denied
            && count($tableRows) === 0 && $activeFilterCount > 0;

        $metrics = [
            ['key' => 'total', 'label' => 'Total event', 'unit' => 'event absensi'],
            ['key' => 'on_time', 'label' => 'Tepat waktu', 'unit' => 'sesuai jadwal'],
            ['key' => 'late', 'label' => 'Terlambat', 'unit' => 'masuk setelah jadwal'],
            ['key' => 'absent', 'label' => 'Tidak hadir', 'unit' => 'tanpa event'],
            ['key' => 'incomplete', 'label' => 'Belum lengkap', 'unit' => 'clock in/out tidak lengkap'],
        ];

        $filterAction = route('reports.attendance');
        // Reset must keep a valid, required date range or the follow-up GET 422s.
        $resetHref = route('reports.attendance', [
            'date_from' => $filters['date_from'] ?? now()->startOfMonth()->toDateString(),
            'date_to' => $filters['date_to'] ?? now()->endOfMonth()->toDateString(),
        ]);
        $reportsHref = $reportsHref ?? route('reports.index');
    @endphp

    <div
        class="mx-auto flex max-w-6xl flex-col gap-6"
        data-t15
        data-reports-attendance
    >
        @include('reports.partials.styles')

        <x-t11.page-header
            eyebrow="Laporan absensi"
            :title="$title ?? 'Laporan absensi'"
            subtitle="Ringkasan kehadiran dan rincian event dari server. Waktu mengikuti zona waktu tenant; angka tidak dihitung ulang di browser."
            :breadcrumbs="$breadcrumbs ?? []"
        >
            <x-slot:actions>
                <a href="{{ $reportsHref }}" class="btn btn-ghost">
                    <x-icon name="chevron-left" :size="16" />
                    Laporan
                </a>
            </x-slot:actions>
        </x-t11.page-header>

        <x-t11.flash :flash="$flash ?? []" />

        @if ($denied || $hasPageError)
            @include('reports.partials.page-error', [
                'pageError' => $pageError,
                'denied' => $denied,
                'title' => $denied ? 'Akses ditolak' : 'Laporan absensi tidak dapat dimuat',
            ])
        @else
            <div class="card-inner flex flex-wrap items-center justify-between gap-2 p-3" data-report-scope>
                <p class="text-[0.75rem] text-[var(--text-secondary)]">
                    Cakupan: <span class="font-semibold text-[var(--text-primary)]">{{ $scopeLabel }}</span>
                </p>
                @if ($timezone)
                    <p class="text-[0.75rem] text-[var(--text-secondary)]">
                        <x-icon name="clock" :size="13" class="inline align-[-2px]" />
                        Zona waktu: {{ $timezone }}
                    </p>
                @endif
            </div>

            @include('reports.partials.summary', [
                'summary' => $summary,
                'metrics' => $metrics,
                'loading' => $tableLoading,
                'title' => 'Ringkasan kehadiran',
                'id' => 't15-attendance-summary',
                'meta' => 'Zona waktu '.$timezone,
            ])

            @include('reports.partials.filters', [
                'filterFields' => $filterFields,
                'hiddenFilterFields' => $hiddenFilterFields,
                'action' => $filterAction,
                'resetHref' => $resetHref,
                'timezone' => $timezone,
                'activeFilterCount' => $activeFilterCount,
                'id' => 't15-attendance-filters',
            ])

            @if ($showFilteredSummary)
                <div
                    class="card-inner flex flex-wrap items-center justify-between gap-3 p-4"
                    data-filtered-empty
                    role="status"
                    aria-live="polite"
                >
                    <div class="flex min-w-0 items-start gap-2">
                        <x-icon name="filter" :size="18" class="mt-0.5 shrink-0 text-[var(--text-secondary)]" />
                        <div class="min-w-0">
                            <p class="text-[0.8125rem] font-semibold text-[var(--text-primary)]">
                                <span data-active-filter-count>{{ $activeFilterCount }}</span> filter aktif
                            </p>
                            <p class="mt-0.5 text-[0.75rem] text-[var(--text-secondary)]">
                                {{ $emptyState['description'] ?? 'Tidak ada absensi yang cocok dengan filter aktif.' }}
                            </p>
                        </div>
                    </div>
                    <a href="{{ $resetHref }}" class="btn btn-secondary btn-sm" data-filter-reset>
                        <x-icon name="refresh" :size="16" />
                        Reset filter
                    </a>
                </div>
            @endif

            @include('reports.partials.table', [
                'table' => $table,
                'label' => 'Laporan absensi tenant',
                'caption' => 'Ringkasan kehadiran dengan karyawan, tanggal kerja, shift, jadwal, aktual, status, dan sumber.',
                'note' => 'Tidak memuat data pribadi sensitif, alasan koreksi, atau data pengupahan.',
            ])

            @if (is_array($export))
                @include('reports.partials.export-control', [
                    'export' => $export,
                    'report' => 'attendance',
                    'canExport' => (bool) ($can['export'] ?? false),
                ])
            @endif
        @endif
    </div>
@endsection
