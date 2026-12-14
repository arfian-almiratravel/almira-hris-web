@extends('layouts.app')

@section('content')
    @php
        $denied = (bool) ($denied ?? false);
        $pageError = $pageError ?? null;
        $hasPageError = is_array($pageError) && count($pageError) > 0;
        $table = $table ?? [];
        $export = $export ?? null;
        $can = array_merge(['retry' => false, 'view_jobs' => false], $can ?? []);
        $permissionRevoked = (bool) ($permissionRevoked ?? false);
        $reportsHref = $reportsHref ?? route('reports.index');
        $notificationsHref = $notificationsHref ?? route('notifications.index');
    @endphp

    <div
        class="mx-auto flex max-w-6xl flex-col gap-6"
        data-t15
        data-reports-jobs
    >
        @include('reports.partials.styles')

        <x-t11.page-header
            eyebrow="Job & export"
            :title="$title ?? 'Job & export'"
            subtitle="Status job tenant-scoped, korelasi, percobaan, dan unduhan export CSV. Retry hanya untuk job gagal dan hanya Admin; Auditor read-only."
            :breadcrumbs="$breadcrumbs ?? []"
        >
            <x-slot:actions>
                <a href="{{ $reportsHref }}" class="btn btn-ghost">
                    <x-icon name="chevron-left" :size="16" />
                    Laporan
                </a>
                <a href="{{ $notificationsHref }}" class="btn btn-outline">
                    <x-icon name="inbox" :size="16" />
                    Notifikasi
                </a>
            </x-slot:actions>
        </x-t11.page-header>

        <x-t11.flash :flash="$flash ?? []" />

        @if ($denied || $hasPageError)
            @include('reports.partials.page-error', [
                'pageError' => $pageError,
                'denied' => $denied,
                'title' => $denied ? 'Akses ditolak' : 'Status job tidak dapat dimuat',
            ])
        @else
            @if ($permissionRevoked)
                <div class="alert alert-danger" role="alert" data-t15-permission-revoked>
                    <x-icon name="shield" :size="18" />
                    <span>Izin unduh export dicabut server. Metadata job tetap dapat dilihat, tetapi file tidak dapat diunduh.</span>
                </div>
            @endif

            @include('reports.partials.jobs-table', [
                'table' => $table,
                'canRetry' => (bool) ($can['retry'] ?? false),
                'label' => 'Tabel status job export',
            ])

            @if (is_array($export))
                @include('reports.partials.export-status', [
                    'export' => $export,
                ])
            @endif

            <div class="card-inner p-4 text-[0.75rem] text-[var(--text-secondary)]" data-t15-jobs-note>
                <p>
                    Job dan export tenant-scoped memakai ULID. Status yang ditampilkan dibaca dari backend;
                    notifikasi bukan sumber status. File privat tidak pernah menampilkan lokasi penyimpanan internal.
                </p>
                <p class="mt-2">
                    Queued/berjalan tidak dapat di-retry. Replay retry mengembalikan 302 tanpa job/file baru.
                </p>
            </div>
        @endif
    </div>
@endsection
