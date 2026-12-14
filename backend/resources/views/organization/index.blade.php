@extends('layouts.app')

@section('content')
    @php
        $masters = $masters ?? [];
        $can = $can ?? [];
        $breadcrumbs = $breadcrumbs ?? [];
        $flash = array_merge(['status' => [], 'error' => null, 'warning' => null], $flash ?? []);
        $flashStatuses = is_array($flash['status'] ?? null) ? $flash['status'] : array_filter([$flash['status'] ?? null]);
        $pageError = $pageError ?? null;
        $denied = $denied ?? false;
        $structureHref = $structureHref ?? url('/organization/structure');
        $statusesHref = $statusesHref ?? url('/organization/statuses');
    @endphp

    <div class="mx-auto flex max-w-6xl flex-col gap-6">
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

        @if ($denied)
            <div class="card">
                <x-error-state
                    title="Akses ditolak"
                    :description="$pageError['message'] ?? 'Anda tidak memiliki izin mengelola organisasi.'"
                    :retry-href="$pageError['retryHref'] ?? null"
                />
            </div>
        @else
            @foreach ($flashStatuses as $message)
                <div class="alert alert-success" role="status" aria-live="polite">
                    <x-icon name="check-circle" :size="18" />
                    <span>{{ $message }}</span>
                </div>
            @endforeach

            @if (! empty($flash['warning']))
                <div class="alert alert-warning" role="alert">
                    <x-icon name="alert" :size="18" />
                    <span>{{ $flash['warning'] }}</span>
                </div>
            @endif

            @if ($pageError !== null)
                <x-error-state
                    title="Perhatian"
                    :description="$pageError['message'] ?? 'Tindakan tidak dapat dilanjutkan.'"
                    :correlation="$pageError['correlation'] ?? null"
                    :retry-href="$pageError['retryHref'] ?? null"
                />
            @endif

            <header class="flex flex-col gap-2">
                <p class="eyebrow">Organisasi</p>
                <h1 class="text-[1.625rem] font-semibold leading-tight tracking-tight md:text-[1.75rem]">Master organisasi</h1>
                <p class="max-w-3xl text-[0.875rem] leading-relaxed text-[var(--text-secondary)]">
                    Kelola unit organisasi, jabatan, job level, dan grade. Status karyawan adalah enum baca-saja.
                    Perubahan berlaku pada assignment berikutnya, bukan mengubah riwayat.
                </p>
            </header>

            @if (empty($masters))
                <div class="card">
                    <x-empty-state
                        title="Belum ada master organisasi"
                        description="Master unit, jabatan, level, dan grade akan tampil di sini."
                        icon="building"
                    />
                </div>
            @else
                <div class="grid gap-4 md:grid-cols-2">
                    @foreach ($masters as $master)
                        <a href="{{ $master['href'] ?? '#' }}" class="card group flex flex-col gap-3 no-underline transition-colors hover:border-[var(--text-secondary)]">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <h2 class="text-[1rem] font-semibold text-[var(--text-primary)]">{{ $master['label'] ?? 'Master' }}</h2>
                                    <p class="mt-1 text-[0.8125rem] leading-relaxed text-[var(--text-secondary)]">
                                        {{ $master['description'] ?? 'Kelola data master tenant.' }}
                                    </p>
                                </div>
                                <span class="btn btn-ghost btn-sm" aria-hidden="true">
                                    <x-icon name="chevron-right" :size="16" />
                                </span>
                            </div>
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="badge badge-neutral">
                                    <x-icon name="queue" :size="14" />
                                    {{ $master['count'] ?? 0 }} aktif
                                </span>
                                @if (! empty($master['archived_count']))
                                    <span class="badge badge-neutral">
                                        <x-icon name="file" :size="14" />
                                        {{ $master['archived_count'] }} arsip
                                    </span>
                                @endif
                            </div>
                        </a>
                    @endforeach
                </div>
            @endif

            <div class="grid gap-4 md:grid-cols-2">
                <a href="{{ $structureHref }}" class="card group flex flex-col gap-2 no-underline transition-colors hover:border-[var(--text-secondary)]">
                    <span class="badge badge-accent self-start">
                        <x-icon name="building" :size="14" />
                        Struktur
                    </span>
                    <h2 class="text-[1rem] font-semibold">Pohon organisasi</h2>
                    <p class="text-[0.8125rem] text-[var(--text-secondary)]">Lihat hierarki unit hingga tiga level dan relasi induk-anak.</p>
                </a>

                <a href="{{ $statusesHref }}" class="card group flex flex-col gap-2 no-underline transition-colors hover:border-[var(--text-secondary)]">
                    <span class="badge badge-neutral self-start">
                        <x-icon name="shield" :size="14" />
                        Baca-saja
                    </span>
                    <h2 class="text-[1rem] font-semibold">Status karyawan</h2>
                    <p class="text-[0.8125rem] text-[var(--text-secondary)]">Enum status tetap dengan jumlah karyawan; tidak ada CRUD status.</p>
                </a>
            </div>
        @endif
    </div>
@endsection
