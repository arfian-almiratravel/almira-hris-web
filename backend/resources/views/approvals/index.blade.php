@extends('layouts.app')

@section('content')
    @php
        $table = $table ?? ['columns' => [], 'rows' => [], 'pagination' => null, 'loading' => false, 'error' => null, 'empty' => null];
        $rows = $table['rows'] ?? [];
        $tableLoading = (bool) ($table['loading'] ?? false);
        $tableError = $table['error'] ?? null;
        $filters = $filters ?? [];
        $filterFields = $filterFields ?? [];
        $hiddenFilterFields = $hiddenFilterFields ?? [];
        $activeFilterCount = (int) ($activeFilterCount ?? 0);
        $canViewAssigned = (bool) ($can['view_assigned'] ?? false);
        $hasPageError = is_array($pageError ?? null) && count($pageError) > 0;
        $listAction = $listAction ?? route('approvals.index');
        $resetHref = $resetHref ?? $listAction;
        $showFilteredSummary = ! $tableLoading && ! $tableError && count($rows) === 0 && $activeFilterCount > 0;
    @endphp

    <div
        class="mx-auto flex max-w-6xl flex-col gap-6"
        data-approval-list
    >
        <x-t11.page-header
            eyebrow="Persetujuan"
            :title="$title ?? 'Approval'"
            subtitle="Hanya pengajuan yang ditugaskan kepada Anda sebagai approver atau delegate aktif yang ditampilkan. Filter, urutan, dan paginasi diproses di server."
            :breadcrumbs="$breadcrumbs ?? []"
        >
            <x-slot:actions>
                @if ($canViewAssigned)
                    <a href="{{ $listAction }}" class="btn btn-secondary">
                        <x-icon name="refresh" :size="16" />
                        Muat ulang
                    </a>
                @else
                    <button
                        type="button"
                        class="btn btn-secondary"
                        disabled
                        aria-disabled="true"
                        title="Tindakan approval mengikuti izin peran"
                    >
                        <x-icon name="shield" :size="16" />
                        Aksi dinonaktifkan
                    </button>
                @endif
            </x-slot:actions>
        </x-t11.page-header>

        <x-t11.flash :flash="$flash ?? []" />

        @if ($hasPageError)
            @include('approvals.partials.index-error', [
                'pageError' => $pageError,
                'title' => 'Akses ditolak',
            ])
        @else
            @include('approvals.partials.index-filters', [
                'filters' => $filters,
                'filterFields' => $filterFields,
                'hiddenFilterFields' => $hiddenFilterFields,
                'activeFilterCount' => $activeFilterCount,
                'action' => $listAction,
                'resetHref' => $resetHref,
            ])

            @if ($showFilteredSummary)
                @include('approvals.partials.index-empty', [
                    'activeFilterCount' => $activeFilterCount,
                    'resetHref' => $resetHref,
                ])
            @endif

            @include('approvals.partials.index-table', [
                'table' => $table,
                'label' => 'Daftar approval',
            ])
        @endif
    </div>
@endsection
