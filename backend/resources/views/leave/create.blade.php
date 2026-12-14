@extends('layouts.app')

@section('content')
    @php
        $isDenied = (bool) ($denied ?? false);
        $state = 'default';
        $hasPageError = is_array($pageError ?? null) && count($pageError) > 0;
        $balanceList = $balances ?? [];
        $backHref = $backHref ?? route('leave.index');
    @endphp

    <div
        class="mx-auto flex max-w-5xl flex-col gap-6"
        data-leave-create
    >
        <x-t11.page-header
            eyebrow="Cuti & izin"
            :title="$title ?? 'Ajukan cuti'"
            subtitle="Buat draft pengajuan cuti. Saldo, overlap, eligibility, dan approver diputuskan server saat submit."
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

        @if ($isDenied)
            @include('leave.partials.error', [
                'pageError' => $pageError ?? ['message' => 'Anda tidak memiliki izin untuk mengajukan cuti.'],
                'title' => 'Akses ditolak',
            ])
        @elseif ($hasPageError && ! in_array($state, ['insufficient-balance', 'overlap', 'invalid-attachment', 'scan-pending', 'scan-rejected', 'stale'], true))
            @include('leave.partials.error', [
                'pageError' => $pageError,
                'title' => 'Form cuti tidak dapat dimuat',
                'stale' => $stale ?? null,
            ])
        @elseif ($state === 'stale')
            @include('leave.partials.error', [
                'pageError' => $pageError ?? ['message' => 'Draft berubah di sesi lain. Muat ulang sebelum melanjutkan.'],
                'title' => 'Draft berubah',
                'stale' => $stale ?? null,
            ])
        @else
            @include('leave.partials.balances', [
                'balances' => $balanceList,
                'loading' => $state === 'loading',
                'title' => 'Saldo cuti',
            ])

            @if ($state === 'loading')
                <div class="card space-y-3" aria-busy="true" role="status">
                    <span class="skeleton" style="width: 30%"></span>
                    <span class="skeleton" style="width: 90%"></span>
                    <span class="skeleton" style="width: 70%"></span>
                    <p class="sr-only">Memuat form pengajuan cuti.</p>
                </div>
            @else
                @include('leave.partials.create-form', [
                    'policies' => $policies ?? [],
                    'employees' => $employees ?? [],
                    'employee' => $employee ?? [],
                    'form' => $form ?? [],
                    'attachments' => $attachments ?? [],
                    'version' => $version ?? null,
                    'approvalDelegation' => $approvalDelegation ?? null,
                    'errors' => $errors ?? [],
                    'old' => $old ?? [],
                    'can' => $can ?? [],
                    'balances' => $balanceList,
                    'notice' => $notice ?? null,
                    'backHref' => $backHref,
                    'state' => $state,
                ])
            @endif
        @endif
    </div>
@endsection

@push('scripts')
    <script>
        (() => {
            const input = document.querySelector('[data-reason-input]');
            const counter = document.querySelector('[data-reason-counter]');
            const output = counter ? counter.querySelector('[data-reason-count]') : null;

            if (!input || !counter || !output) {
                return;
            }

            const update = () => {
                output.textContent = String(input.value.length);
            };

            input.addEventListener('input', update);
            update();
        })();
    </script>
@endpush
