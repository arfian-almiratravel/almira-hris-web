@extends('layouts.app')

@section('content')
    @php
        $statuses = is_array($statuses ?? []) ? $statuses : [];
        $can = is_array($can ?? []) ? $can : [];
        $hubHref = $hubHref ?? route('organization.index');
        $totalEmployees = 0;

        foreach ($statuses as $status) {
            $totalEmployees += (int) ($status['employee_count'] ?? 0);
        }
    @endphp

    <div class="mx-auto flex max-w-5xl flex-col gap-6">
        <x-t11.page-header
            eyebrow="Organisasi"
            :title="$title ?? 'Status karyawan'"
            subtitle="Status karyawan adalah enum tetap dan baca-saja. R1 tidak menyediakan status kustom."
            :breadcrumbs="$breadcrumbs ?? []"
        >
            <x-slot:actions>
                <a href="{{ $hubHref }}" class="btn btn-secondary">
                    <x-icon name="chevron-left" :size="16" />
                    Hub organisasi
                </a>
            </x-slot:actions>
        </x-t11.page-header>

        <x-t11.flash :flash="$flash ?? []" />

        <div class="alert alert-info" role="note">
            <x-icon name="info" :size="18" />
            <div class="min-w-0">
                <p class="font-semibold">Status tidak dapat ditambah atau diubah.</p>
                <p class="mt-1 text-[0.8125rem]">
                    Status aktif, nonaktif, dan terminated ditetapkan server. Perubahan status karyawan dilakukan dari formulir
                    edit atau proses arsip, bukan dari halaman ini.
                </p>
            </div>
        </div>

        @if (! empty($statuses))
            <p class="text-[0.8125rem] text-[var(--text-secondary)]">
                Total karyawan pada status yang terdaftar: <span class="tabular font-semibold">{{ $totalEmployees }}</span>
            </p>
        @endif

        @include('organization.partials.status-list', ['statuses' => $statuses])
    </div>
@endsection
