@extends('layouts.app')

@section('content')
    @php
        $pageError = is_array($pageError ?? null) ? $pageError : [];
        $stale = is_array($stale ?? null) ? $stale : [];
        $message = $pageError['message'] ?? 'Data sudah diperbarui oleh pengguna lain. Muat ulang sebelum mencoba lagi.';
        $correlation = $pageError['correlation'] ?? null;
        $retryHref = $pageError['retryHref'] ?? ($stale['reloadHref'] ?? url()->current());
        $home = url('/');
    @endphp

    <div class="mx-auto flex max-w-3xl flex-col gap-6" data-t11-error="409">
        <x-t11.page-header
            eyebrow="Kesalahan 409"
            title="Data telah berubah"
            subtitle="Perubahan tidak ditimpa. Muat ulang data terbaru sebelum mengulang aksi."
            :breadcrumbs="[
                ['label' => 'Beranda', 'href' => $home],
                ['label' => 'Konflik data', 'href' => null],
            ]"
        />

        <x-t11.flash :flash="$flash ?? []" />

        <x-error-state
            title="Konflik data"
            :description="$message"
            :correlation="$correlation"
            :retry-href="$retryHref"
            retry-label="Muat ulang data"
        />

        @if (count($stale) > 0)
            <div class="card" data-t11-stale>
                <h2 class="text-[1rem] font-semibold">Versi data terbaru</h2>
                <dl class="mt-3 grid gap-3 text-[0.8125rem] sm:grid-cols-2">
                    <div>
                        <dt class="text-[var(--text-secondary)]">Versi saat ini</dt>
                        <dd class="tabular font-semibold">{{ $stale['currentVersion'] ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-[var(--text-secondary)]">Diperbarui</dt>
                        <dd>{{ $stale['updatedAt'] ?? '—' }}</dd>
                    </div>
                </dl>
                <div class="mt-4">
                    <a href="{{ $stale['reloadHref'] ?? $retryHref }}" class="btn btn-primary">
                        <x-icon name="refresh" :size="16" />
                        Muat ulang data
                    </a>
                </div>
            </div>
        @endif
    </div>
@endsection
