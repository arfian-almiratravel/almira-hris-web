@extends('layouts.app')

@section('content')
    @php
        $master = is_array($master ?? null) ? $master : ['key' => '', 'label' => 'Master'];
        $record = is_array($record ?? null) ? $record : null;
        $types = is_array($types ?? null) ? $types : [];
        $parentOptions = is_array($parentOptions ?? null) ? $parentOptions : [];
        $can = is_array($can ?? null) ? $can : [];
        $old = is_array($old ?? null) ? $old : [];
        $errors = is_array($errors ?? null) ? $errors : [];
        $hubHref = $hubHref ?? route('organization.index');
        $listHref = route('organization.masters.index', ['master' => $master['key'] ?? '']);
        $archivedAt = $record['archived_at'] ?? null;
    @endphp

    <div class="mx-auto flex max-w-4xl flex-col gap-6">
        <x-t11.page-header
            eyebrow="Organisasi"
            :title="$title ?? ('Edit '.strtolower($master['label'] ?? 'master'))"
            subtitle="Perbarui data master. Arsip tidak menghapus permanen dan ditolak jika masih direferensikan."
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

        @if ($record === null)
            <div class="card">
                <x-empty-state
                    title="Master tidak ditemukan"
                    description="Data master tidak tersedia pada tenant aktif."
                    icon="inbox"
                >
                    <a href="{{ $listHref }}" class="btn btn-secondary btn-sm">Kembali ke daftar</a>
                </x-empty-state>
            </div>
        @else
            @if ($archivedAt)
                <div class="alert alert-warning" role="status">
                    <x-icon name="alert" :size="18" />
                    <div class="min-w-0">
                        <p class="font-semibold">Master ini sudah diarsipkan.</p>
                        <p class="mt-1 text-[0.8125rem]">
                            Diarsipkan {{ \Illuminate\Support\Carbon::parse($archivedAt)->format('d-m-Y H:i') }}. Data tetap
                            dapat dilihat, tetapi tidak dapat dipilih pada assignment baru.
                        </p>
                    </div>
                </div>
            @endif

            @include('organization.partials.master-form', [
                'master' => $master,
                'record' => $record,
                'old' => $old,
                'errors' => $errors,
                'types' => $types,
                'parentOptions' => $parentOptions,
                'can' => $can,
                'formAction' => route('organization.masters.update', ['master' => $master['key'] ?? '', 'record' => $record['id'] ?? '']),
                'cancelHref' => $listHref,
            ])
        @endif
    </div>
@endsection
