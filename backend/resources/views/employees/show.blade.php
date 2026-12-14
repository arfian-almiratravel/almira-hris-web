@extends('layouts.app')

@section('content')
    @php
        $denied = (bool) ($denied ?? false);
        $employee = $employee ?? null;
        $can = $can ?? [];
        $breadcrumbs = $breadcrumbs ?? [];
        $flash = array_merge(['status' => [], 'error' => null, 'warning' => null], $flash ?? []);
        $flashStatuses = is_array($flash['status'] ?? null) ? $flash['status'] : array_filter([$flash['status'] ?? null]);
        $pageError = $pageError ?? null;
        $stale = $stale ?? null;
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
                    :description="$pageError['message'] ?? 'Anda tidak memiliki izin untuk membuka halaman ini.'"
                    :correlation="$pageError['correlation'] ?? null"
                    :retry-href="$pageError['retryHref'] ?? null"
                    retry-label="Kembali ke directory"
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

            @if (! empty($flash['error']) && $employee !== null)
                <div class="alert alert-danger" role="alert">
                    <x-icon name="x-circle" :size="18" />
                    <span>{{ $flash['error'] }}</span>
                </div>
            @endif

            @if ($pageError !== null && $employee === null)
                <div class="card">
                    <x-error-state
                        title="Tidak dapat menampilkan detail"
                        :description="$pageError['message'] ?? 'Terjadi kesalahan saat memuat data.'"
                        :correlation="$pageError['correlation'] ?? null"
                        :retry-href="$pageError['retryHref'] ?? null"
                    />

                    @if ($stale !== null)
                        <div class="mt-4 rounded-[var(--radius-card-inner)] border-l-4 border-[var(--warning)] bg-[var(--warning-soft)] px-4 py-3">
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
                </div>
            @elseif ($employee === null)
                <div class="card">
                    <x-empty-state
                        title="Karyawan tidak ditemukan"
                        description="Data karyawan tidak tersedia atau bukan bagian dari tenant aktif. Hubungi Admin/HR bila ini keliru."
                        icon="user"
                    />
                </div>
            @else
                @if ($pageError !== null)
                    <x-error-state
                        title="Perhatian"
                        :description="$pageError['message'] ?? 'Tindakan tidak dapat dilanjutkan.'"
                        :correlation="$pageError['correlation'] ?? null"
                        :retry-href="$pageError['retryHref'] ?? null"
                    />
                @endif

                @include('employees.partials.detail-header')

                <div class="grid gap-6 lg:grid-cols-3">
                    <div class="flex flex-col gap-6 lg:col-span-2">
                        @include('employees.partials.detail-fields')
                        @include('employees.partials.detail-assignments')
                    </div>
                    <div class="flex flex-col gap-6">
                        @include('employees.partials.detail-private')
                    </div>
                </div>

                @include('employees.partials.detail-forms')
            @endif
        @endif
    </div>
@endsection
