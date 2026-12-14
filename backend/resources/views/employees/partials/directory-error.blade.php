@props([
    'pageError' => null,
    'title' => 'Akses ditolak',
    'retryLabel' => 'Coba lagi',
])

@php
    $error = is_array($pageError) ? $pageError : [];
@endphp

@if (count($error) > 0)
    <div class="card" data-directory-error>
        <x-error-state
            :title="$error['title'] ?? $title"
            :description="$error['message'] ?? null"
            :correlation="$error['correlation'] ?? null"
            :retry-href="$error['retryHref'] ?? null"
            :retry-label="$retryLabel"
        />
    </div>
@endif
