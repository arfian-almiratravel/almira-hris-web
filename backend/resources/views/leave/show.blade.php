@extends('layouts.app')

@section('content')
    @php
        $isDenied = (bool) ($denied ?? false);
        $state = 'default';
        $hasPageError = is_array($pageError ?? null) && count($pageError) > 0;
        $request = $request ?? null;
        $policy = $policy ?? [];
        $balance = $balance ?? null;
        $timeline = $timeline ?? [];
        $attachments = $attachments ?? [];
        $can = $can ?? [];
        $form = $form ?? [];
        $reversal = $reversal ?? null;
        $notice = $notice ?? null;
        $backHref = $backHref ?? route('leave.index');
        $editHref = $form['edit_action'] ?? ($request ? route('leave.edit', $request['id'] ?? '') : null);
        $submitAction = $form['action_submit'] ?? ($request ? route('leave.submit', $request['id'] ?? '') : null);
        $expectedVersion = $form['expected_version'] ?? ($request['version'] ?? null);
        $idempotencyKey = $form['idempotency_key'] ?? '';
        $isDraft = ($request['status'] ?? null) === 'draft';
        $staleState = is_array($stale ?? null) && count($stale) > 0;
    @endphp

    <div
        class="mx-auto flex max-w-6xl flex-col gap-6"
        data-leave-show
        data-request-status="{{ $request['status'] ?? '' }}"
    >
        <x-t11.page-header
            eyebrow="Cuti & izin"
            :title="$title ?? 'Detail pengajuan cuti'"
            subtitle="Status, timeline persetujuan, lampiran, dan aksi pembatalan sesuai izin server."
            :breadcrumbs="$breadcrumbs ?? []"
        >
            <x-slot:actions>
                <a href="{{ $backHref }}" class="btn btn-secondary">
                    <x-icon name="chevron-left" :size="16" />
                    Kembali
                </a>
            </x-slot:actions>
        </x-t11.page-header>

        <x-t11.flash :flash="$flash ?? []" />

        @if (is_array($errors ?? null) && count($errors) > 0)
            <x-form-error-summary :errors="$errors" id="leave-show-errors" :focus-on-mount="true" />
        @endif

        @if ($isDenied)
            @include('leave.partials.error', [
                'pageError' => $pageError ?? ['message' => 'Anda tidak memiliki izin untuk melihat pengajuan cuti ini.'],
                'title' => 'Akses ditolak',
            ])
        @elseif ($staleState)
            @include('leave.partials.error', [
                'pageError' => $pageError ?? ['message' => 'Pengajuan berubah di sesi lain. Muat ulang sebelum mencoba lagi.'],
                'title' => 'Data telah berubah',
                'stale' => $stale ?? null,
            ])
        @elseif ($state === 'loading')
            <div class="grid gap-6 lg:grid-cols-3" aria-busy="true" role="status">
                <div class="flex flex-col gap-6 lg:col-span-2">
                    <div class="card space-y-3">
                        <span class="skeleton" style="width: 35%"></span>
                        <span class="skeleton" style="width: 85%"></span>
                        <span class="skeleton" style="width: 70%"></span>
                    </div>
                    <div class="card space-y-3">
                        <span class="skeleton" style="width: 40%"></span>
                        <span class="skeleton" style="width: 75%"></span>
                    </div>
                </div>
                <div class="card space-y-3">
                    <span class="skeleton" style="width: 55%"></span>
                    <span class="skeleton" style="width: 80%"></span>
                </div>
                <p class="sr-only">Memuat detail pengajuan cuti.</p>
            </div>
        @elseif ($request === null)
            @include('leave.partials.error', [
                'pageError' => $pageError ?? ['message' => 'Pengajuan cuti tidak ditemukan atau bukan bagian dari tenant aktif.'],
                'title' => 'Pengajuan tidak ditemukan',
            ])
        @else
            @if ($hasPageError)
                @include('leave.partials.error', [
                    'pageError' => $pageError,
                    'title' => 'Perhatian',
                    'retryLabel' => 'Kembali',
                ])
            @endif

            @if (is_array($notice))
                <div class="alert alert-warning" role="alert" data-leave-show-notice>
                    <x-icon name="alert" :size="18" />
                    <div class="min-w-0">
                        <p class="font-semibold">{{ $notice['title'] ?? 'Perhatian' }}</p>
                        <p class="mt-1">{{ $notice['message'] ?? '' }}</p>
                    </div>
                </div>
            @endif

            <div class="grid gap-6 lg:grid-cols-3">
                <div class="flex flex-col gap-6 lg:col-span-2">
                    @include('leave.partials.detail-summary', [
                        'request' => $request,
                        'policy' => $policy,
                        'can' => $can,
                    ])

                    @include('leave.partials.approval-timeline', [
                        'timeline' => $timeline,
                        'title' => 'Riwayat persetujuan',
                    ])

                    @include('leave.partials.detail-attachments', [
                        'attachments' => $attachments,
                        'canDownload' => (bool) ($can['download_attachment'] ?? false),
                    ])
                </div>

                <div class="flex flex-col gap-6">
                    @include('leave.partials.detail-balance', [
                        'balance' => $balance,
                        'policy' => $policy,
                    ])

                    <section class="card" aria-labelledby="leave-actions-heading" data-leave-actions>
                        <h2 id="leave-actions-heading" class="text-[1rem] font-semibold">Aksi</h2>

                        @if ($isDraft)
                            <p class="mt-1 text-[0.8125rem] text-[var(--text-secondary)]">
                                Draft dapat diedit atau dikirim. Submit membuat approval dan mengunci isi pengajuan.
                            </p>

                            <div class="mt-3 flex flex-col gap-2">
                                @if (($can['edit_draft'] ?? false) && $editHref)
                                    <a href="{{ $editHref }}" class="btn btn-secondary btn-block">
                                        <x-icon name="file" :size="16" />
                                        Edit draft
                                    </a>
                                @endif

                                @if (($can['submit'] ?? false) && $submitAction)
                                    <form id="leave-detail-submit-form" method="post" action="{{ $submitAction }}" class="space-y-2" data-submit-guard>
                                        @csrf
                                        <input type="hidden" name="expected_version" value="{{ $expectedVersion }}">
                                        <input type="hidden" name="idempotency_key" value="{{ $idempotencyKey }}">
                                        <button type="submit" class="btn btn-primary btn-block" data-busy-label="Mengirim…">
                                            <x-icon name="check" :size="16" />
                                            Kirim pengajuan
                                        </button>
                                    </form>
                                @endif
                            </div>
                        @elseif (($can['cancel'] ?? false))
                            <p class="mt-1 text-[0.8125rem] text-[var(--text-secondary)]">
                                Gunakan formulir pembatalan di bawah. Status saat ini: {{ $request['status'] ?? '—' }}.
                            </p>
                        @else
                            <p class="mt-1 text-[0.8125rem] text-[var(--text-secondary)]">
                                Tidak ada aksi yang tersedia untuk status dan peran ini.
                            </p>
                        @endif
                    </section>

                    @include('leave.partials.detail-cancel', [
                        'request' => $request,
                        'form' => $form,
                        'errors' => $errors ?? [],
                        'old' => $old ?? [],
                        'can' => $can,
                        'state' => $state,
                    ])

                    @include('leave.partials.detail-reversal', [
                        'reversal' => $reversal,
                    ])
                </div>
            </div>
        @endif
    </div>
@endsection
