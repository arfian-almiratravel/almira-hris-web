@php
    $pageError = $pageError ?? null;
    $denied = (bool) ($denied ?? false);
    $title = $title ?? ($denied ? 'Akses ditolak' : 'Data tidak dapat dimuat');
    $message = is_array($pageError)
        ? ($pageError['message'] ?? 'Data tidak dapat dimuat.')
        : ($pageError ?: 'Data tidak dapat dimuat.');
    $correlation = is_array($pageError) ? ($pageError['correlation'] ?? null) : null;
    $retryHref = is_array($pageError) ? ($pageError['retryHref'] ?? null) : null;
@endphp

<div class="card" data-t15-page-error data-denied="{{ $denied ? 'true' : 'false' }}">
    <x-error-state
        :title="$title"
        :description="$message"
        :correlation="$correlation"
        :retry-href="$retryHref"
        retry-label="Coba lagi"
    />
</div>
