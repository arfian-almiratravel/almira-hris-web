@props([
    'pageError' => null,
    'title' => 'Akses ditolak',
    'retryLabel' => 'Coba lagi',
    'stale' => null,
])

@php
    $error = is_array($pageError) ? $pageError : [];
    $stale = is_array($stale) ? $stale : [];
@endphp

@if (count($error) > 0)
    <div class="card" data-leave-error>
        <x-error-state
            :title="$error['title'] ?? $title"
            :description="$error['message'] ?? null"
            :correlation="$error['correlation'] ?? null"
            :retry-href="$error['retryHref'] ?? null"
            :retry-label="$retryLabel"
        />

        @if (count($stale) > 0)
            <div class="mt-4 rounded-[var(--radius-card-inner)] border-l-4 border-[var(--warning)] bg-[var(--warning-soft)] px-4 py-3" data-leave-stale>
                <p class="text-[0.875rem] font-semibold text-[var(--text-primary)]">
                    Versi saat ini: <span class="tabular">{{ $stale['currentVersion'] ?? '—' }}</span>
                </p>
                <p class="mt-1 text-[0.8125rem] text-[var(--text-secondary)]">
                    Diperbarui {{ $stale['updatedAt'] ?? '—' }}. Data tidak ditimpa; muat ulang sebelum mencoba lagi.
                </p>
                @if (! empty($stale['reloadHref']))
                    <a href="{{ $stale['reloadHref'] }}" class="btn btn-secondary btn-sm mt-2">
                        <x-icon name="refresh" :size="16" />
                        Muat ulang data
                    </a>
                @endif
            </div>
        @endif
    </div>
@endif
