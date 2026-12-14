@extends('layouts.app')

@section('content')
    @php
        $rows = $table['rows'] ?? [];
        $tableLoading = (bool) ($table['loading'] ?? false);
        $tableError = $table['error'] ?? null;
        $canCreate = (bool) ($can['create'] ?? false);
        $isDenied = (bool) ($denied ?? false);
        $hasPageError = is_array($pageError ?? null) && count($pageError) > 0;
        $resetHref = route('employees.index');
        $showFilteredSummary = ! $tableLoading && ! $tableError && count($rows) === 0 && (int) $activeFilterCount > 0;
    @endphp

    <div class="mx-auto flex max-w-6xl flex-col gap-6" data-employee-directory>
        <x-t11.page-header
            eyebrow="Employee directory"
            :title="$title"
            subtitle="Cari, filter, dan tinjau data karyawan tenant aktif. Data pribadi yang sensitif tidak ditampilkan di direktori."
            :breadcrumbs="$breadcrumbs"
        >
            <x-slot:actions>
                @if ($canCreate)
                    <a href="{{ route('employees.create') }}" class="btn btn-primary" data-create-employee>
                        <x-icon name="plus" :size="16" />
                        Tambah karyawan
                    </a>
                @else
                    <button
                        type="button"
                        class="btn btn-primary"
                        disabled
                        aria-disabled="true"
                        title="Anda tidak memiliki izin untuk menambah karyawan"
                    >
                        <x-icon name="plus" :size="16" />
                        Tambah karyawan
                    </button>
                @endif
            </x-slot:actions>
        </x-t11.page-header>

        <x-t11.flash :flash="$flash" />

        @if ($isDenied || $hasPageError)
            @include('employees.partials.directory-error', [
                'pageError' => $pageError ?? ['message' => 'Anda tidak memiliki izin untuk melihat direktori karyawan.'],
                'title' => $isDenied ? 'Akses ditolak' : 'Terjadi kesalahan',
            ])
        @else
            @include('employees.partials.directory-filters', [
                'filters' => $filters,
                'filterFields' => $filterFields,
                'hiddenFilterFields' => $hiddenFilterFields,
                'activeFilterCount' => $activeFilterCount,
                'action' => url('/employees'),
                'resetHref' => $resetHref,
            ])

            @if ($showFilteredSummary)
                @include('employees.partials.directory-empty', [
                    'emptyState' => $emptyState,
                    'activeFilterCount' => $activeFilterCount,
                    'resetHref' => $resetHref,
                ])
            @endif

            @include('employees.partials.directory-table', [
                'table' => $table,
                'label' => 'Direktori karyawan',
            ])
        @endif
    </div>
@endsection
