@extends('layouts.app')

@section('content')
    @php
        $isDenied = (bool) ($denied ?? false);
        $state = 'default';
        $hasPageError = is_array($pageError ?? null) && count($pageError) > 0;
        $canCreate = (bool) ($can['create'] ?? false);
        $rows = $table['rows'] ?? [];
        $tableLoading = (bool) ($table['loading'] ?? false);
        $tableError = $table['error'] ?? null;
        $activeFilterCount = (int) ($activeFilterCount ?? 0);
        $filterAction = $filterAction ?? route('leave.index');
        $createHref = $createHref ?? route('leave.create');
        $resetHref = $resetHref ?? $filterAction;
        $showFilteredSummary = ! $tableLoading && ! $tableError && count($rows) === 0 && $activeFilterCount > 0;
        $timezone = $timezone ?? null;
    @endphp

    <div
        class="mx-auto flex max-w-6xl flex-col gap-6"
        data-leave-index
    >
        <x-t11.page-header
            eyebrow="Cuti & izin"
            :title="$title ?? 'Cuti & izin'"
            subtitle="Saldo cuti, pengajuan, dan status persetujuan. Saldo dan eligibility ditentukan server; permintaan yang overlap atau saldo kurang akan ditolak."
            :breadcrumbs="$breadcrumbs ?? []"
        >
            <x-slot:actions>
                @if ($canCreate)
                    <a href="{{ $createHref }}" class="btn btn-primary" data-create-leave>
                        <x-icon name="plus" :size="16" />
                        Ajukan cuti
                    </a>
                @elseif ($state === 'disabled')
                    <button
                        type="button"
                        class="btn btn-primary"
                        disabled
                        aria-disabled="true"
                        title="Anda tidak memiliki izin untuk mengajukan cuti"
                    >
                        <x-icon name="plus" :size="16" />
                        Ajukan cuti
                    </button>
                @endif
            </x-slot:actions>
        </x-t11.page-header>

        <x-t11.flash :flash="$flash ?? []" />

        @if ($isDenied)
            @include('leave.partials.error', [
                'pageError' => $pageError ?? ['message' => 'Anda tidak memiliki izin untuk melihat data cuti.'],
                'title' => 'Akses ditolak',
            ])
        @elseif ($hasPageError)
            @include('leave.partials.error', [
                'pageError' => $pageError,
                'title' => 'Data cuti tidak dapat dimuat',
            ])
        @else
            @include('leave.partials.balances', [
                'balances' => $balances ?? [],
                'loading' => $tableLoading,
                'title' => 'Saldo cuti',
            ])

            @include('leave.partials.filters', [
                'filterFields' => $filterFields ?? [],
                'hiddenFilterFields' => $hiddenFilterFields ?? [],
                'activeFilterCount' => $activeFilterCount,
                'action' => $filterAction,
                'resetHref' => $resetHref,
                'timezone' => $timezone,
            ])

            @if ($showFilteredSummary)
                @include('leave.partials.filtered-empty', [
                    'emptyState' => $emptyState ?? [],
                    'activeFilterCount' => $activeFilterCount,
                    'resetHref' => $resetHref,
                ])
            @endif

            @include('leave.partials.table', [
                'table' => $table,
                'label' => 'Daftar pengajuan cuti',
            ])
        @endif
    </div>
@endsection
