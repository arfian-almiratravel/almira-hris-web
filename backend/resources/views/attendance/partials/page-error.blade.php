@props([
    'pageError' => null,
    'title' => 'Terjadi kesalahan',
    'denied' => false,
])

@php
    $error = is_array($pageError) ? $pageError : [];
@endphp

@if (count($error) > 0)
    <div class="card" @if ($denied) data-attendance-denied @endif>
        <x-error-state
            :title="$error['title'] ?? ($denied ? 'Akses ditolak' : $title)"
            :description="$error['message'] ?? null"
            :correlation="$error['correlation'] ?? null"
            :retry-href="$error['retryHref'] ?? null"
        />
    </div>
@endif
