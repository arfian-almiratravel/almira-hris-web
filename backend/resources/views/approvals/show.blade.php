@extends('layouts.app')

@section('content')
    @php
        $approval = $approval ?? null;
        $subject = $subject ?? null;
        $timeline = $timeline ?? [];
        $can = $can ?? [];
        $form = $form ?? [];
        $delegation = $delegation ?? null;
        $errors = $errors ?? [];
        $old = $old ?? [];
        $stale = $stale ?? null;
        $pageError = $pageError ?? null;
        $loading = (bool) ($loading ?? false);
        $breadcrumbs = $breadcrumbs ?? [];
        $hasPageError = is_array($pageError) && count($pageError) > 0;
        $isDenied = (bool) ($denied ?? false);
    @endphp

    <div
        class="mx-auto flex max-w-6xl flex-col gap-6"
        data-approval-detail
    >
        @if (count($breadcrumbs) > 0)
            <nav aria-label="Breadcrumb" class="text-[0.75rem] text-[var(--text-secondary)]">
                <ol class="flex flex-wrap items-center gap-1">
                    @foreach ($breadcrumbs as $crumb)
                        <li class="flex items-center gap-1">
                            @if (! empty($crumb['href']))
                                <a href="{{ $crumb['href'] }}" class="underline underline-offset-2">{{ $crumb['label'] }}</a>
                            @else
                                <span class="font-medium text-[var(--text-primary)]" aria-current="page">{{ $crumb['label'] }}</span>
                            @endif
                            @if (! $loop->last)
                                <x-icon name="chevron-right" :size="12" />
                            @endif
                        </li>
                    @endforeach
                </ol>
            </nav>
        @endif

        @if ($loading)
            <div class="card" aria-busy="true">
                <p class="sr-only" role="status">Memuat detail approval.</p>
                <div class="space-y-3">
                    <span class="skeleton block h-7 w-2/3"></span>
                    <span class="skeleton block h-4 w-1/3"></span>
                    <span class="skeleton block h-24 w-full"></span>
                    <span class="skeleton block h-16 w-full"></span>
                </div>
            </div>
        @elseif ($isDenied || ($hasPageError && $approval === null))
            <div class="card">
                <x-error-state
                    :title="$isDenied ? 'Akses ditolak' : 'Tidak dapat menampilkan detail'"
                    :description="$pageError['message'] ?? 'Anda tidak memiliki izin untuk membuka halaman ini.'"
                    :correlation="$pageError['correlation'] ?? null"
                    :retry-href="$pageError['retryHref'] ?? null"
                    retry-label="Kembali ke daftar"
                />
            </div>
        @elseif ($approval === null)
            <div class="card">
                <x-empty-state
                    title="Approval tidak ditemukan"
                    description="Instance approval tidak tersedia atau bukan bagian dari tenant aktif. Hubungi Admin/HR bila ini keliru."
                    icon="inbox"
                />
            </div>
        @else
            @include('approvals.partials.show-header', [
                'approval' => $approval,
                'subject' => $subject,
            ])

            <x-t11.flash :flash="$flash ?? []" />

            @if ($hasPageError)
                <x-error-state
                    :title="'Tindakan tidak dapat dilanjutkan'"
                    :description="$pageError['message'] ?? null"
                    :correlation="$pageError['correlation'] ?? null"
                    :retry-href="$pageError['retryHref'] ?? null"
                />
            @endif

            @if ($stale !== null)
                <div class="rounded-[var(--radius-card-inner)] border-l-4 border-[var(--warning)] bg-[var(--warning-soft)] px-4 py-3">
                    <p class="text-[0.875rem] font-semibold text-[var(--text-primary)]">
                        Versi data terbaru: {{ $stale['currentVersion'] ?? '—' }}
                    </p>
                    <p class="mt-1 text-[0.8125rem] text-[var(--text-secondary)]">
                        Diperbarui {{ $stale['updatedAt'] ?? '—' }}. Muat ulang sebelum menyimpan agar tidak menimpa perubahan lain.
                    </p>
                    <a href="{{ $stale['reloadHref'] ?? '#' }}" class="btn btn-secondary btn-sm mt-2">
                        <x-icon name="refresh" :size="16" />
                        Muat ulang data
                    </a>
                </div>
            @endif

            <div class="grid gap-6 lg:grid-cols-3">
                <div class="flex flex-col gap-6 lg:col-span-2">
                    @include('approvals.partials.show-subject', [
                        'subject' => $subject,
                        'can' => $can,
                    ])
                    @include('approvals.partials.show-timeline', [
                        'timeline' => $timeline,
                    ])
                </div>

                <div class="flex flex-col gap-6">
                    @include('approvals.partials.show-delegation', [
                        'delegation' => $delegation,
                    ])
                    @include('approvals.partials.show-decision', [
                        'approval' => $approval,
                        'can' => $can,
                        'form' => $form,
                        'errors' => $errors,
                        'old' => $old,
                        'stale' => $stale,
                        'pageError' => $pageError,
                    ])
                </div>
            </div>
        @endif
    </div>
@endsection
