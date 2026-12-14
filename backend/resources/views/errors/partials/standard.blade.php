@php
    $pageError = is_array($pageError ?? null) ? $pageError : [];
    $message = $pageError['message'] ?? $fallbackMessage;
    $correlation = $pageError['correlation'] ?? null;
    $retryHref = $pageError['retryHref'] ?? null;
    $home = url('/');
@endphp

<div class="mx-auto flex max-w-3xl flex-col gap-6" data-error-page="{{ $code }}">
    <x-t11.page-header
        :eyebrow="$eyebrow"
        :title="$title"
        :subtitle="$subtitle"
        :breadcrumbs="[
            ['label' => 'Beranda', 'href' => $home],
            ['label' => $title, 'href' => null],
        ]"
    />

    <x-t11.flash :flash="$flash ?? []" />

    <x-error-state
        :title="$title"
        :description="$message"
        :correlation="$correlation"
        :retry-href="$retryHref"
        :retry-label="$retryLabel"
    />
</div>
