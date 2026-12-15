@extends('layouts.app')

@section('content')
    @php
        $master = is_array($master ?? null) ? $master : ['key' => '', 'label' => 'Master'];
        $types = is_array($types ?? null) ? $types : [];
        $parentOptions = is_array($parentOptions ?? null) ? $parentOptions : [];
        $can = is_array($can ?? null) ? $can : [];
        $old = is_array($old ?? null) ? $old : [];
        $errors = is_array($errors ?? null) ? $errors : [];
        $hubHref = $hubHref ?? route('organization.index');
        $listHref = route('organization.masters.index', ['master' => $master['key'] ?? '']);
    @endphp

    <div class="mx-auto flex max-w-4xl flex-col gap-6">
        <x-t11.page-header
            eyebrow="Organisasi"
            :title="$title ?? ('Tambah '.strtolower($master['label'] ?? 'master'))"
            subtitle="Kode unik per tenant per master. Validasi dan otorisasi diputuskan server."
            :breadcrumbs="$breadcrumbs ?? []"
        >
            <x-slot:actions>
                <a href="{{ $listHref }}" class="btn btn-secondary">
                    <x-icon name="chevron-left" :size="16" />
                    Kembali ke daftar
                </a>
            </x-slot:actions>
        </x-t11.page-header>

        <x-t11.flash :flash="$flash ?? []" />

        @include('organization.partials.master-form', [
            'master' => $master,
            'record' => null,
            'old' => $old,
            'errors' => $errors,
            'types' => $types,
            'parentOptions' => $parentOptions,
            'can' => $can,
            'formAction' => route('organization.masters.store', ['master' => $master['key'] ?? '']),
            'cancelHref' => $listHref,
        ])
    </div>
@endsection
