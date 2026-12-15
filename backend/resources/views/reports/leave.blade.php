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
        $scopeLabel = $scopeLabel ?? 'Cakupan mengikuti peran';
        $emptyState = $emptyState ?? [];
        $activeFilterCount = (int) ($activeFilterCount ?? 0);
        $tableLoading = (bool) ($table['loading'] ?? false);
        $tableRows = $table['rows'] ?? [];
        $showFilteredSummary = ! $tableLoading && ! $hasPageError && ! $denied
            && count($tableRows) === 0 && $activeFilterCount > 0;

        $metrics = [
            ['key' => 'employees', 'label' => 'Karyawan', 'unit' => 'dengan pengajuan'],
            ['key' => 'requests', 'label' => 'Pengajuan', 'unit' => 'total pengajuan'],
            ['key' => 'days_used', 'label' => 'Hari terpakai', 'unit' => 'disetujui'],
            ['key' => 'days_pending', 'label' => 'Hari menunggu', 'unit' => 'belum final'],
        ];

        $filterAction = route('reports.leave');
        // Reset carries the required year; a bare route 422s on missing year.
        $resetHref = route('reports.leave', [
            'year' => $filters['year'] ?? now()->year,
        ]);
        $reportsHref = $reportsHref ?? route('reports.index');
    @endphp

    <div
        class="mx-auto flex max-w-6xl flex-col gap-6"
        data-t15
        data-reports-leave
    >
        @include('reports.partials.styles')

        <x-t11.page-header
            eyebrow="Laporan cuti"
            :title="$title ?? 'Laporan cuti'"
            subtitle="Penggunaan dan pengajuan cuti dari ledger serta request server. Reason, detail medis, dan lampiran tidak ditampilkan di laporan."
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
                'title' => $denied ? 'Akses ditolak' : 'Laporan cuti tidak dapat dimuat',
            ])
        @else
            <div class="card-inner flex flex-wrap items-center justify-between gap-2 p-3" data-report-scope>
                <p class="text-[0.75rem] text-[var(--text-secondary)]">
                    Cakupan: <span class="font-semibold text-[var(--text-primary)]">{{ $scopeLabel }}</span>
                </p>
                <p class="text-[0.75rem] text-[var(--text-secondary)]">
                    Saldo berasal dari ledger server; nilai pending bukan saldo final.
                </p>
            </div>

            @include('reports.partials.summary', [
                'summary' => $summary,
                'metrics' => $metrics,
                'loading' => $tableLoading,
                'title' => 'Ringkasan cuti',
                'id' => 't15-leave-summary',
                'meta' => null,
            ])

            @include('reports.partials.filters', [
                'filterFields' => $filterFields,
                'hiddenFilterFields' => $hiddenFilterFields,
                'action' => $filterAction,
                'resetHref' => $resetHref,
                'timezone' => null,
                'activeFilterCount' => $activeFilterCount,
                'id' => 't15-leave-filters',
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
                                {{ $emptyState['description'] ?? 'Tidak ada pengajuan cuti yang cocok dengan filter aktif.' }}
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
                'label' => 'Laporan cuti tenant',
                'caption' => 'Ringkasan cuti dengan karyawan, kebijakan, periode, jumlah, status, dan status persetujuan.',
                'note' => 'Tidak memuat alasan, detail medis, lampiran, data pribadi sensitif, atau data pengupahan.',
            ])

            @if (is_array($export))
                @include('reports.partials.export-control', [
                    'export' => $export,
                    'report' => 'leave',
                    'canExport' => (bool) ($can['export'] ?? false),
                ])
            @endif
        @endif
    </div>
@endsection
