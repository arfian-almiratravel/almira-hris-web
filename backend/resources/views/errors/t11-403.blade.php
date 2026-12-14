@extends('layouts.app')

@section('content')
    @php
        $pageError = is_array($pageError ?? null) ? $pageError : [];
        $message = $pageError['message'] ?? 'Anda tidak memiliki izin untuk membuka halaman ini.';
        $correlation = $pageError['correlation'] ?? null;
        $retryHref = $pageError['retryHref'] ?? url('/');
        $home = url('/');
    @endphp

    <div class="mx-auto flex max-w-3xl flex-col gap-6" data-t11-error="403">
        <x-t11.page-header
            eyebrow="Kesalahan 403"
            title="Akses ditolak"
            subtitle="Permintaan tidak dijalankan dan tidak ada data resource yang ditampilkan."
            :breadcrumbs="[
                ['label' => 'Beranda', 'href' => $home],
                ['label' => 'Akses ditolak', 'href' => null],
            ]"
        />

        <x-t11.flash :flash="$flash ?? []" />

        <x-error-state
            title="Akses ditolak"
            :description="$message"
            :correlation="$correlation"
            :retry-href="$retryHref"
            retry-label="Kembali ke beranda"
        />
    </div>
@endsection
