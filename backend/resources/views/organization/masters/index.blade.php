@extends('layouts.app')

@section('content')
    @php
        $master = is_array($master ?? null) ? $master : ['key' => '', 'label' => 'Master', 'description' => null];
        $table = is_array($table ?? null) ? $table : [];
        $filters = is_array($filters ?? null) ? $filters : [];
        $filterFields = is_array($filterFields ?? null) ? $filterFields : [];
        $filterOptions = is_array($filterOptions ?? null) ? $filterOptions : [];
        $can = is_array($can ?? null) ? $can : [];
        $hubHref = $hubHref ?? route('organization.index');
        $listHref = $listHref ?? route('organization.masters.index', ['master' => $master['key'] ?? '']);
        $filtersAction = $filtersAction ?? $listHref;
        $isEmpty = empty($master['key']);
        $showingArchived = (string) ($filters['archived'] ?? '0') === '1';
        $activeHref = request()->fullUrlWithQuery(['archived' => '0', 'page' => 1]);
        $archivedHref = request()->fullUrlWithQuery(['archived' => '1', 'page' => 1]);
    @endphp

    <div class="mx-auto flex max-w-6xl flex-col gap-6">
        <x-t11.page-header
            eyebrow="Organisasi"
            :title="$title ?? ($master['label'] ?? 'Master')"
            :subtitle="$master['description'] ?? null"
            :breadcrumbs="$breadcrumbs ?? []"
        >
            <x-slot:actions>
                <a href="{{ $hubHref }}" class="btn btn-secondary">
                    <x-icon name="chevron-left" :size="16" />
                    Hub organisasi
                </a>
                @if (! empty($can['manage']))
                    <a href="{{ route('organization.masters.create', ['master' => $master['key']]) }}" class="btn btn-primary">
                        <x-icon name="plus" :size="16" />
                        Tambah {{ strtolower($master['label'] ?? 'master') }}
                    </a>
                @endif
            </x-slot:actions>
        </x-t11.page-header>

        <x-t11.flash :flash="$flash ?? []" />

        @if ($isEmpty)
            <div class="card">
                <x-empty-state
                    title="Master tidak dikenal"
                    description="Kembali ke hub organisasi dan pilih salah satu master yang tersedia."
                    icon="inbox"
                >
                    <a href="{{ $hubHref }}" class="btn btn-secondary btn-sm">Kembali ke hub</a>
                </x-empty-state>
            </div>
        @else
            <div class="flex flex-wrap items-center gap-2 text-[0.8125rem] text-[var(--text-secondary)]">
                <a href="{{ $activeHref }}" class="badge {{ $showingArchived ? 'badge-neutral' : 'badge-accent' }} no-underline">
                    Aktif
                </a>
                <a href="{{ $archivedHref }}" class="badge {{ $showingArchived ? 'badge-accent' : 'badge-neutral' }} no-underline">
                    Diarsipkan
                </a>
            </div>

            @include('organization.partials.master-table', [
                'master' => $master,
                'table' => $table,
                'can' => $can,
                'filterFields' => $filterFields,
                'filterOptions' => $filterOptions,
                'filtersAction' => $filtersAction,
                'listHref' => $listHref,
            ])
        @endif
    </div>
@endsection
