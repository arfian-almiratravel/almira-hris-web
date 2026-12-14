@php
    $approval = $approval ?? [];
    $can = $can ?? [];
    $form = $form ?? [];
    $errors = $errors ?? [];
    $old = $old ?? [];
    $stale = $stale ?? null;
    $pageError = $pageError ?? null;

    $status = $approval['status'] ?? 'pending';
    $isPending = $status === 'pending';
    $state = $decisionState ?? '';
    $canAct = (bool) ($can['act'] ?? false);
    $canCancel = (bool) ($can['cancel'] ?? false);
    $reasonMax = (int) ($form['reason_max'] ?? 200);
    $reasonAttributes = ['maxlength' => $reasonMax];
    $approveFieldMap = ['reason' => 'approve_reason', 'expected_version' => 'approve_expected_version'];
    $rejectFieldMap = ['reason' => 'reject_reason', 'expected_version' => 'reject_expected_version'];
    $cancelFieldMap = ['reason' => 'cancel_reason', 'expected_version' => 'cancel_expected_version'];

    $statusLabels = [
        'pending' => 'menunggu keputusan',
        'approved' => 'disetujui',
        'rejected' => 'ditolak',
        'cancelled' => 'dibatalkan',
    ];

    $blocked = $stale !== null
        || in_array($state, ['already-decided', 'expired-delegation', 'self-approval', 'disabled'], true);

    $showApproveReject = $isPending && $canAct && ! $blocked;
    $showRecoveryCancel = $isPending && ! $canAct && $canCancel && $state === 'step-inactive';
    $showCancelForm = ($showApproveReject && $canCancel) || $showRecoveryCancel;

    $readOnlyTitle = 'Mode lihat';
    $readOnlyMessage = 'Aksi persetujuan tidak tersedia untuk peran/status ini. Server tetap menolak permintaan tanpa izin.';

    if (! $isPending) {
        $readOnlyTitle = 'Sudah diputuskan';
        $readOnlyMessage = 'Pengajuan sudah '.($statusLabels[$status] ?? 'diputuskan')
            .'. Riwayat bersifat baca-saja dan tidak ada aksi lebih lanjut.';
    } elseif ($state === 'disabled') {
        $readOnlyTitle = 'Aksi dinonaktifkan';
        $readOnlyMessage = 'Aksi persetujuan dinonaktifkan untuk peran/status ini. Server tetap menolak permintaan tanpa izin.';
    } elseif ($state === 'expired-delegation') {
        $readOnlyTitle = 'Delegasi berakhir';
        $readOnlyMessage = 'Delegasi sudah berakhir sehingga tidak ada form keputusan. Minta delegasi baru dari approver.';
    } elseif ($state === 'self-approval') {
        $readOnlyTitle = 'Self-approval ditolak';
        $readOnlyMessage = 'Anda adalah pemohon sekaligus approver. Server selalu menolak self-approval dan mencatat audit.';
    } elseif ($state === 'stale') {
        $readOnlyTitle = 'Data sudah berubah';
        $readOnlyMessage = 'Muat ulang halaman untuk mengambil versi terbaru sebelum memutuskan.';
    } elseif ($state === 'step-inactive' && ! $showRecoveryCancel) {
        $readOnlyTitle = 'Langkah tidak aktif';
        $readOnlyMessage = 'Langkah approval ini stalled. Hanya Admin/HR yang dapat membatalkan sebagai pemulihan.';
    } elseif (! $canAct && $state !== 'step-inactive') {
        $readOnlyTitle = 'Bukan approver aktif';
        $readOnlyMessage = 'Anda hanya dapat melihat pengajuan ini. Aksi persetujuan hanya untuk approver/delegate aktif.';
    }
@endphp

<section id="approval-decision" class="card" aria-labelledby="approval-decision-heading">
    <div class="flex flex-wrap items-start justify-between gap-2">
        <div>
            <h2 id="approval-decision-heading" class="text-[1rem] font-semibold">Keputusan</h2>
            <p class="mt-1 text-[0.8125rem] text-[var(--text-secondary)]">
                Keputusan bersifat atomik: instance, status pengajuan, ledger (bila ada), audit, dan outbox
                diproses dalam satu transaksi server.
            </p>
        </div>
        <span class="badge badge-neutral" title="Versi instance untuk penguncian optimistis">
            <x-icon name="shield" :size="14" />
            expected_version {{ $form['expected_version'] ?? '—' }}
        </span>
    </div>

    @if ($showApproveReject)
        <div class="mt-4 space-y-5">
            {{-- Approve ------------------------------------------------- --}}
            <form
                id="approve-form"
                method="post"
                action="{{ $form['approve_action'] ?? '#' }}"
                class="space-y-3"
                data-submit-guard
            >
                @csrf
                <input
                    id="approve_expected_version"
                    type="hidden"
                    name="expected_version"
                    value="{{ $old['approve']['expected_version'] ?? ($form['expected_version'] ?? '') }}"
                >
                <input
                    type="hidden"
                    name="idempotency_key"
                    value="{{ $form['approve_idempotency_key'] ?? ($form['idempotency_key'] ?? '') }}"
                >

                <h3 class="text-[0.9375rem] font-semibold">Setujui pengajuan</h3>

                <x-form-error-summary
                    id="approve-form-errors"
                    :errors="$errors['approve'] ?? []"
                    :field-id-map="$approveFieldMap"
                    title="Periksa formulir persetujuan"
                />

                <x-form-field
                    label="Catatan persetujuan (opsional)"
                    name="reason"
                    id="approve_reason"
                    type="textarea"
                    :value="$old['approve']['reason'] ?? ''"
                    :error="$errors['approve']['reason'] ?? null"
                    :rows="3"
                    :help="'Maksimal '.$reasonMax.' karakter. Catatan opsional untuk approve.'"
                    :input-attributes="$reasonAttributes"
                />

                <div class="flex flex-wrap items-center gap-2">
                    <button type="submit" class="btn btn-primary" data-busy-label="Menyetujui…">
                        <x-icon name="check" :size="16" />
                        Setujui pengajuan
                    </button>
                    <span class="text-[0.75rem] text-[var(--text-secondary)]">Periksa ringkasan sebelum menyetujui.</span>
                </div>
            </form>

            {{-- Reject -------------------------------------------------- --}}
            <form
                id="reject-form"
                method="post"
                action="{{ $form['reject_action'] ?? '#' }}"
                class="space-y-3 border-t border-[var(--border)] pt-4"
                data-submit-guard
            >
                @csrf
                <input
                    id="reject_expected_version"
                    type="hidden"
                    name="expected_version"
                    value="{{ $old['reject']['expected_version'] ?? ($form['expected_version'] ?? '') }}"
                >
                <input
                    type="hidden"
                    name="idempotency_key"
                    value="{{ $form['reject_idempotency_key'] ?? ($form['idempotency_key'] ?? '') }}"
                >

                <h3 class="text-[0.9375rem] font-semibold">Tolak pengajuan</h3>

                <x-form-error-summary
                    id="reject-form-errors"
                    :errors="$errors['reject'] ?? []"
                    :field-id-map="$rejectFieldMap"
                    title="Periksa formulir penolakan"
                />

                <x-form-field
                    label="Alasan penolakan"
                    name="reason"
                    id="reject_reason"
                    type="textarea"
                    :value="$old['reject']['reason'] ?? ''"
                    :error="$errors['reject']['reason'] ?? null"
                    :required="true"
                    :rows="3"
                    :help="'Wajib diisi 1–'.$reasonMax.' karakter. Alasan ditampilkan di riwayat pengajuan.'"
                    :input-attributes="$reasonAttributes"
                />

                <div class="flex flex-wrap items-center gap-2">
                    <button type="submit" class="btn btn-danger" data-busy-label="Menolak…">
                        <x-icon name="x-circle" :size="16" />
                        Tolak pengajuan
                    </button>
                    <span class="text-[0.75rem] text-[var(--text-secondary)]">Penolakan tidak mengubah ledger/saldo.</span>
                </div>
            </form>
        </div>
    @endif

    @if ($showCancelForm)
        <div class="mt-5 border-t border-[var(--border)] pt-4">
            <h3 id="approval-cancel-heading" class="text-[0.9375rem] font-semibold">Batalkan approval</h3>
            <p class="mt-1 text-[0.8125rem] text-[var(--text-secondary)]">
                @if ($showRecoveryCancel)
                    Instance stalled (approver/rule/step nonaktif). Admin/HR dapat membatalkan sebagai pemulihan;
                    keputusan dicatat di audit dan tidak mengubah ledger.
                @else
                    Hanya Admin/HR yang juga approver/delegate aktif yang dapat membatalkan approval pending.
                @endif
            </p>

            <form
                id="cancel-form"
                method="post"
                action="{{ $form['cancel_action'] ?? '#' }}"
                class="mt-3 space-y-3"
                data-submit-guard
            >
                @csrf
                <input
                    id="cancel_expected_version"
                    type="hidden"
                    name="expected_version"
                    value="{{ $old['cancel']['expected_version'] ?? ($form['expected_version'] ?? '') }}"
                >
                <input
                    type="hidden"
                    name="idempotency_key"
                    value="{{ $form['cancel_idempotency_key'] ?? ($form['idempotency_key'] ?? '') }}"
                >

                <x-form-error-summary
                    id="cancel-form-errors"
                    :errors="$errors['cancel'] ?? []"
                    :field-id-map="$cancelFieldMap"
                    title="Periksa formulir pembatalan"
                />

                <x-form-field
                    label="Alasan pembatalan"
                    name="reason"
                    id="cancel_reason"
                    type="textarea"
                    :value="$old['cancel']['reason'] ?? ''"
                    :error="$errors['cancel']['reason'] ?? null"
                    :required="true"
                    :rows="3"
                    :help="'Wajib diisi 1–'.$reasonMax.' karakter.'"
                    :input-attributes="$reasonAttributes"
                />

                <button type="submit" class="btn btn-danger-ghost" data-busy-label="Membatalkan…">
                    <x-icon name="trash" :size="16" />
                    Batalkan approval
                </button>
            </form>
        </div>
    @endif

    @if (! $showApproveReject && ! $showCancelForm)
        <div class="mt-4 rounded-[var(--radius-card-inner)] border border-[var(--border)] bg-[var(--surface-subtle)] px-4 py-3">
            <p class="text-[0.875rem] font-semibold text-[var(--text-primary)]">
                <x-icon name="shield" :size="15" class="inline align-[-2px]" />
                {{ $readOnlyTitle }}
            </p>
            <p class="mt-1 text-[0.8125rem] text-[var(--text-secondary)]">{{ $readOnlyMessage }}</p>
            @if ($pageError !== null && ! empty($pageError['retryHref']))
                <a href="{{ $pageError['retryHref'] }}" class="btn btn-secondary btn-sm mt-2">
                    <x-icon name="refresh" :size="16" />
                    Muat ulang data
                </a>
            @endif
        </div>
    @endif

    <p class="mt-4 text-[0.75rem] text-[var(--text-secondary)]">
        Formulir bekerja tanpa JavaScript. `data-submit-guard` hanya mencegah klik ganda; server tetap memeriksa
        idempotency, versi, delegasi, dan self-approval.
    </p>
</section>
