@extends('layouts.app')

@section('content')
    @php
        $pageError = is_array($pageError ?? null) ? $pageError : [];
        $message = $pageError['message'] ?? 'Halaman atau data yang Anda cari tidak ditemukan.';
        $correlation = $pageError['correlation'] ?? null;
        $retryHref = $pageError['retryHref'] ?? url('/');
        $home = url('/');
    @endphp

    <div class="mx-auto flex max-w-3xl flex-col gap-6" data-t11-error="404">
        <x-t11.page-header
            eyebrow="Kesalahan 404"
            title="Halaman tidak ditemukan"
            subtitle="Periksa kembali tautan atau kembali ke halaman yang tersedia."
            :breadcrumbs="[
                ['label' => 'Beranda', 'href' => $home],
                ['label' => 'Tidak ditemukan', 'href' => null],
            ]"
        />

        <x-t11.flash :flash="$flash ?? []" />

        <x-error-state
            title="Halaman tidak ditemukan"
            :description="$message"
            :correlation="$correlation"
            :retry-href="$retryHref"
            retry-label="Kembali ke beranda"
        />
    </div>
@endsection
