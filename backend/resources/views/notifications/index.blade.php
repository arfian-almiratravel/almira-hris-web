@extends('layouts.app')

@section('content')
    @php
        $denied = (bool) ($denied ?? false);
        $loading = (bool) ($loading ?? false);
        $pageError = $pageError ?? null;
        $hasPageError = is_array($pageError) && count($pageError) > 0;
        $items = $items ?? [];
        $unreadCount = (int) ($unread_count ?? 0);
        $pagination = $pagination ?? null;
        $can = array_merge(['read_all' => false], $can ?? []);
        $emptyState = $emptyState ?? [];
        $readAllUrl = $read_all_url ?? route('notifications.read-all');
    @endphp

    <div
        class="mx-auto flex max-w-4xl flex-col gap-6"
        data-t15
        data-notifications-index
    >
        @include('notifications.partials.styles')

        <x-t11.page-header
            eyebrow="Notifikasi"
            title="Notifikasi"
            subtitle="Pemberitahuan in-app milik membership aktif pada tenant ini. Notifikasi bukan sumber status; halaman terkait selalu dibaca ulang."
            :breadcrumbs="$breadcrumbs ?? []"
        >
            <x-slot:actions>
                <span class="badge {{ $unreadCount > 0 ? 'badge-accent' : 'badge-neutral' }}" data-notification-unread-count>
                    <x-icon name="inbox" :size="14" />
                    {{ $unreadCount }} belum dibaca
                </span>

                @if (($can['read_all'] ?? false) && $unreadCount > 0)
                    <form method="POST" action="{{ $readAllUrl }}" data-t15-read-all-form>
                        @csrf
                        <button type="submit" class="btn btn-secondary btn-sm">
                            <x-icon name="check" :size="16" />
                            Tandai semua dibaca
                        </button>
                    </form>
                @else
                    <button
                        type="button"
                        class="btn btn-secondary btn-sm"
                        disabled
                        aria-disabled="true"
                        title="Tidak ada notifikasi belum dibaca"
                    >
                        <x-icon name="check" :size="16" />
                        Tandai semua dibaca
                    </button>
                @endif
            </x-slot:actions>
        </x-t11.page-header>

        <x-t11.flash :flash="$flash ?? []" />

        @if ($denied || $hasPageError)
            @include('reports.partials.page-error', [
                'pageError' => $pageError,
                'denied' => $denied,
                'title' => $denied ? 'Akses ditolak' : 'Notifikasi tidak dapat dimuat',
            ])
        @else
            @if ($loading)
                <div class="card" aria-busy="true">
                    <ul class="t15-notification-list" aria-label="Notifikasi sedang memuat">
                        @for ($i = 0; $i < 3; $i++)
                            <li class="t15-notification-item">
                                <div class="min-w-0 flex-1">
                                    <span class="skeleton block h-4 w-2/3" aria-hidden="true"></span>
                                    <span class="skeleton mt-2 block h-3 w-full" aria-hidden="true"></span>
                                    <span class="skeleton mt-1 block h-3 w-1/2" aria-hidden="true"></span>
                                </div>
                            </li>
                        @endfor
                    </ul>
                    <p class="sr-only" role="status" aria-live="polite">Memuat notifikasi.</p>
                </div>
            @elseif (count($items) === 0)
                <div class="card">
                    <x-empty-state
                        :title="$emptyState['title'] ?? 'Tidak ada notifikasi'"
                        :description="$emptyState['description'] ?? null"
                        icon="inbox"
                        live
                    />
                </div>
            @else
                <ul class="t15-notification-list" aria-label="Daftar notifikasi">
                    @foreach ($items as $item)
                        @php
                            $isUnread = ($item['read_at'] ?? null) === null;
                            $canOpen = (bool) ($item['can_open'] ?? false);
                            $linkUrl = $item['link_url'] ?? null;
                            $readUrl = $item['read_url'] ?? url('/notifications/'.($item['id'] ?? '').'/read');
                        @endphp
                        <li
                            class="t15-notification-item"
                            data-notification-id="{{ $item['id'] ?? '' }}"
                            data-read="{{ $isUnread ? 'false' : 'true' }}"
                        >
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <h2 class="t15-notification-title">{{ $item['title'] ?? 'Notifikasi' }}</h2>
                                    @if ($isUnread)
                                        <x-status-badge status="accent" label="Belum dibaca" />
                                    @else
                                        <x-status-badge status="neutral" label="Dibaca" />
                                    @endif
                                </div>

                                <p class="t15-notification-message">{{ $item['message'] ?? '' }}</p>

                                @if (! empty($item['data_minimal']) && is_array($item['data_minimal']))
                                    <p class="t15-notification-meta">
                                        @foreach ($item['data_minimal'] as $key => $value)
                                            <span>{{ $key }}: {{ $value }}</span>
                                            @if (! $loop->last)
                                                <span aria-hidden="true"> · </span>
                                            @endif
                                        @endforeach
                                    </p>
                                @endif

                                <p class="t15-notification-meta">
                                    <span class="tabular">{{ $item['created_at'] ?? '—' }}</span>
                                    <span aria-hidden="true"> · </span>
                                    <span>{{ $isUnread ? 'Belum dibaca' : 'Dibaca '.($item['read_at'] ?? '') }}</span>
                                    <span class="sr-only">. Status akhir selalu dibaca ulang dari halaman terkait.</span>
                                </p>
                            </div>

                            <div class="t15-notification-actions">
                                @if ($canOpen && ! empty($item['id']))
                                    {{-- Always go through the open route so audit + subject Policy recheck run. --}}
                                    <a href="{{ route('notifications.open', ['notification' => $item['id']]) }}" class="btn btn-outline btn-sm" data-notification-open>
                                        Buka
                                        <x-icon name="chevron-right" :size="15" />
                                    </a>
                                @elseif ($linkUrl)
                                    <button
                                        type="button"
                                        class="btn btn-outline btn-sm"
                                        disabled
                                        aria-disabled="true"
                                        title="Anda tidak memiliki izin membuka subjek ini"
                                    >
                                        Buka
                                    </button>
                                @else
                                    <span class="field-help">Subjek tidak tersedia</span>
                                @endif

                                @if ($isUnread)
                                    <form method="POST" action="{{ $readUrl }}" data-t15-mark-read-form>
                                        @csrf
                                        <button type="submit" class="btn btn-ghost btn-sm">
                                            <x-icon name="check" :size="15" />
                                            Tandai dibaca
                                            <span class="sr-only">: {{ $item['title'] ?? 'notifikasi' }}</span>
                                        </button>
                                    </form>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>

                @if (is_array($pagination) && ($pagination['pages'] ?? 1) > 1)
                    @php
                        $currentPage = (int) ($pagination['page'] ?? 1);
                        $pages = (int) ($pagination['pages'] ?? 1);
                    @endphp
                    <nav class="pagination" aria-label="Navigasi halaman notifikasi">
                        <p class="m-0">
                            Menampilkan <span class="font-semibold tabular">{{ $pagination['from'] ?? 0 }}–{{ $pagination['to'] ?? 0 }}</span>
                            dari <span class="font-semibold tabular">{{ $pagination['total'] ?? 0 }}</span> notifikasi
                        </p>
                        <div class="pagination-pages">
                            @if ($currentPage > 1)
                                <a class="page-link" href="{{ request()->fullUrlWithQuery(['page' => $currentPage - 1]) }}" rel="prev" aria-label="Halaman sebelumnya">
                                    <x-icon name="chevron-left" :size="15" />
                                </a>
                            @else
                                <span class="page-link" aria-disabled="true" aria-label="Halaman sebelumnya (tidak tersedia)">
                                    <x-icon name="chevron-left" :size="15" />
                                </span>
                            @endif

                            @for ($i = 1; $i <= $pages; $i++)
                                @if ($i === $currentPage)
                                    <span class="page-link" aria-current="page">{{ $i }}</span>
                                @else
                                    <a class="page-link" href="{{ request()->fullUrlWithQuery(['page' => $i]) }}" aria-label="Halaman {{ $i }}">{{ $i }}</a>
                                @endif
                            @endfor

                            @if ($currentPage < $pages)
                                <a class="page-link" href="{{ request()->fullUrlWithQuery(['page' => $currentPage + 1]) }}" rel="next" aria-label="Halaman berikutnya">
                                    <x-icon name="chevron-right" :size="15" />
                                </a>
                            @else
                                <span class="page-link" aria-disabled="true" aria-label="Halaman berikutnya (tidak tersedia)">
                                    <x-icon name="chevron-right" :size="15" />
                                </span>
                            @endif
                        </div>
                    </nav>
                @endif
            @endif

            <div class="card-inner p-4 text-[0.75rem] text-[var(--text-secondary)]" data-t15-notification-note>
                <p>
                    Notifikasi hanya pemberitahuan. Status persetujuan, saldo, dan export selalu dibaca ulang dari
                    halaman atau endpoint backend terkait. Payload tidak memuat data pribadi sensitif, token,
                    lampiran, atau data pengupahan.
                </p>
            </div>
        @endif
    </div>
@endsection
