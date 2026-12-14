@extends('layouts.app')

@section('content')
    @php
        $denied = (bool) ($denied ?? false);
        $loading = (bool) ($loading ?? false);
        $pageError = $pageError ?? null;
        $hasPageError = is_array($pageError) && count($pageError) > 0;
        $cards = $cards ?? [];
        $notificationUnread = (int) ($notificationUnread ?? 0);
        $can = array_merge(['view_jobs' => false], $can ?? []);
        $flash = $flash ?? [];
        $scopeLabel = $scopeLabel ?? 'Cakupan mengikuti peran';
        $notificationsHref = $notificationsHref ?? route('notifications.index');
    @endphp

    <div
        class="mx-auto flex max-w-6xl flex-col gap-6"
        data-t15
        data-reports-hub
    >
        @include('reports.partials.styles')

        <x-t11.page-header
            eyebrow="Laporan"
            :title="$title ?? 'Laporan'"
            subtitle="Laporan inti R1 bersifat tetap: ringkasan absensi dan cuti dari data server, plus status job export CSV. Bukan report builder dan tanpa payroll."
            :breadcrumbs="$breadcrumbs ?? []"
        >
            <x-slot:actions>
                <a href="{{ $notificationsHref }}" class="btn btn-outline" data-hub-notifications-link>
                    <x-icon name="inbox" :size="16" />
                    Notifikasi
                    @if ($notificationUnread > 0)
                        <span class="badge badge-accent" data-notification-unread>{{ $notificationUnread }}</span>
                        <span class="sr-only">{{ $notificationUnread }} belum dibaca</span>
                    @endif
                </a>
            </x-slot:actions>
        </x-t11.page-header>

        <x-t11.flash :flash="$flash" />

        @if ($denied || $hasPageError)
            @include('reports.partials.page-error', [
                'pageError' => $pageError,
                'denied' => $denied,
                'title' => $denied ? 'Akses ditolak' : 'Laporan tidak dapat dimuat',
            ])
        @else
            <div class="card-inner flex flex-wrap items-center justify-between gap-3 p-4" data-hub-scope>
                <div class="flex min-w-0 items-start gap-2">
                    <x-icon name="shield" :size="18" class="mt-0.5 shrink-0 text-[var(--text-secondary)]" />
                    <div class="min-w-0">
                        <p class="text-[0.8125rem] font-semibold text-[var(--text-primary)]">Cakupan laporan</p>
                        <p class="mt-0.5 text-[0.75rem] text-[var(--text-secondary)]">
                            {{ $scopeLabel }}. Server tetap menolak akses di luar cakupan peran.
                        </p>
                    </div>
                </div>

                @if ($notificationUnread > 0)
                    <a href="{{ $notificationsHref }}" class="btn btn-ghost btn-sm">
                        <x-icon name="inbox" :size="15" />
                        {{ $notificationUnread }} notifikasi belum dibaca
                    </a>
                @endif
            </div>

            @if ($loading)
                <div class="t15-hub-grid" aria-busy="true">
                    @for ($i = 0; $i < 3; $i++)
                        <article class="card flex flex-col gap-3" aria-hidden="true">
                            <span class="skeleton block h-5 w-1/2"></span>
                            <span class="skeleton block h-3 w-full"></span>
                            <span class="skeleton block h-3 w-3/4"></span>
                            <span class="skeleton mt-3 block h-8 w-28"></span>
                        </article>
                    @endfor
                </div>
                <p class="sr-only" role="status" aria-live="polite">Memuat kartu laporan.</p>
            @else
            <div class="t15-hub-grid">
                @foreach ($cards as $card)
                    @php
                        $allowed = (bool) ($card['can'] ?? false);
                        $cardKey = $card['key'] ?? 'report';
                    @endphp
                    <article
                        class="card flex flex-col gap-3 {{ $allowed ? '' : 't15-card-disabled' }}"
                        data-report-card="{{ $cardKey }}"
                        data-report-card-can="{{ $allowed ? 'true' : 'false' }}"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <h2 class="text-[1rem] font-semibold">{{ $card['label'] ?? 'Laporan' }}</h2>
                            @if ($allowed)
                                <x-status-badge status="success" label="Tersedia" />
                            @else
                                <x-status-badge status="neutral" label="Tidak tersedia" />
                            @endif
                        </div>

                        <p class="text-[0.8125rem] leading-relaxed text-[var(--text-secondary)]">
                            {{ $card['description'] ?? '' }}
                        </p>

                        <div class="mt-auto">
                            @if ($allowed && ! empty($card['href']))
                                <a href="{{ $card['href'] }}" class="btn btn-secondary btn-sm">
                                    Buka laporan
                                    <x-icon name="chevron-right" :size="15" />
                                </a>
                            @else
                                <button
                                    type="button"
                                    class="btn btn-secondary btn-sm"
                                    disabled
                                    aria-disabled="true"
                                    title="Tidak tersedia untuk peran ini"
                                >
                                    Buka laporan
                                </button>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>
            @endif

            <div class="card-inner p-4 text-[0.75rem] text-[var(--text-secondary)]" data-hub-note>
                <p>
                    Export CSV memakai kolom tetap dan dibuat sebagai job tenant-scoped. Status export dibaca dari
                    backend; notifikasi hanya pemberitahuan. Retry hanya untuk job gagal dan hanya Admin.
                </p>
                <p class="mt-2">
                    Laporan tidak memuat data pribadi sensitif, alasan medis, lampiran, atau data pengupahan.
                </p>
            </div>
        @endif
    </div>
@endsection
