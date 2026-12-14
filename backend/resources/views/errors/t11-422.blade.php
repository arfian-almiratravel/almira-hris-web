@extends('layouts.app')

@section('content')
    @php
        $pageError = is_array($pageError ?? null) ? $pageError : [];
        $message = $pageError['message'] ?? 'Parameter permintaan tidak valid. Periksa filter dan coba lagi.';
        $correlation = $pageError['correlation'] ?? null;
        $retryHref = $pageError['retryHref'] ?? url()->current();
        $home = url('/');
    @endphp

    <div class="mx-auto flex max-w-3xl flex-col gap-6" data-t11-error="422">
        <x-t11.page-header
            eyebrow="Kesalahan 422"
            title="Permintaan tidak valid"
            subtitle="Server menolak parameter query yang tidak dikenal atau di luar allowlist."
            :breadcrumbs="[
                ['label' => 'Beranda', 'href' => $home],
                ['label' => 'Permintaan tidak valid', 'href' => null],
            ]"
        />

        <x-t11.flash :flash="$flash ?? []" />

        <x-error-state
            title="Permintaan tidak valid"
            :description="$message"
            :correlation="$correlation"
            :retry-href="$retryHref"
            retry-label="Perbaiki filter"
        />
    </div>
@endsection
