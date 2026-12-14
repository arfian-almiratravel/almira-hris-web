@props([
    'request' => [],
    'form' => [],
    'errors' => [],
    'old' => [],
    'can' => [],
    'state' => 'default',
])

@php
    $request = is_array($request) ? $request : [];
    $form = is_array($form) ? $form : [];
    $errors = is_array($errors) ? $errors : [];
    $old = is_array($old) ? $old : [];
    $can = is_array($can) ? $can : [];

    $status = $request['status'] ?? 'draft';
    $canCancel = (bool) ($can['cancel'] ?? false) && ! in_array($status, ['cancelled', 'reversed', 'rejected'], true);
    $cancelAction = $form['cancel_action'] ?? url('/time-off/' . ($request['id'] ?? '') . '/cancel');
    $expectedVersion = $form['expected_version'] ?? ($request['version'] ?? null);
    $idempotencyKey = $form['idempotency_key'] ?? '';
    $reasonMax = (int) ($form['reason_max'] ?? 200);
    $reasonError = $errors['reason'] ?? null;
    $confirmError = $errors['confirm'] ?? null;
    $reasonValue = $old['reason'] ?? '';
@endphp

<section class="card" aria-labelledby="leave-cancel-heading" data-leave-cancel>
    <h2 id="leave-cancel-heading" class="text-[1rem] font-semibold">Batalkan pengajuan</h2>

    @if ($status === 'cancelled' || $status === 'reversed')
        <p class="mt-3 text-[0.8125rem] text-[var(--text-secondary)]">
            Pengajuan sudah {{ $status === 'reversed' ? 'dibalik' : 'dibatalkan' }}. Tidak ada aksi pembatalan lain yang tersedia.
        </p>
    @elseif ($status === 'rejected')
        <p class="mt-3 text-[0.8125rem] text-[var(--text-secondary)]">
            Pengajuan ditolak; pembatalan tidak berlaku untuk status ini.
        </p>
    @elseif (! $canCancel)
        <p class="mt-3 text-[0.8125rem] text-[var(--text-secondary)]">
            Pembatalan tidak tersedia untuk peran atau status ini. Hubungi HR bila perlu tindakan lebih lanjut.
        </p>
    @else
        <p class="mt-1 text-[0.8125rem] text-[var(--text-secondary)]">
            Pembatalan mengikuti transisi legal. Jika pengajuan sudah disetujui, saldo dikembalikan melalui entri reversal, bukan menghapus debit.
        </p>

        <form
            id="leave-cancel-form"
            method="post"
            action="{{ $cancelAction }}"
            class="mt-4 space-y-4"
            data-submit-guard
            data-leave-cancel-form
        >
            @csrf
            <input type="hidden" name="expected_version" value="{{ $expectedVersion }}">
            <input type="hidden" name="idempotency_key" value="{{ $idempotencyKey }}">

            <x-form-field
                label="Alasan pembatalan"
                name="reason"
                id="cancel-reason"
                type="textarea"
                :value="$reasonValue"
                :error="$reasonError"
                :rows="3"
                required
                :input-attributes="['maxlength' => $reasonMax]"
                :help="'Wajib diisi, maksimal ' . $reasonMax . ' karakter.'"
            />

            <div class="field">
                <label class="flex items-start gap-2 text-[0.8125rem]" for="cancel-confirm">
                    <input
                        id="cancel-confirm"
                        name="confirm"
                        type="checkbox"
                        value="1"
                        class="mt-0.5 h-4 w-4"
                        required
                        @checked((bool) ($old['confirm'] ?? false))
                    >
                    <span>Saya memahami pembatalan ini akan tercatat di audit dan tidak dapat dibatalkan kembali.</span>
                </label>
                @if ($confirmError)
                    <p class="field-error">
                        <x-icon name="alert" :size="14" />
                        <span>{{ is_array($confirmError) ? ($confirmError[0] ?? '') : $confirmError }}</span>
                    </p>
                @endif
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-[var(--border)] pt-4">
                <p class="text-[0.75rem] text-[var(--text-secondary)]">
                    Versi data: <span class="tabular font-semibold">{{ $expectedVersion ?? '—' }}</span>
                </p>
                <button type="submit" class="btn btn-danger" data-busy-label="Membatalkan…">
                    <x-icon name="x-circle" :size="16" />
                    Batalkan pengajuan
                </button>
            </div>
        </form>
    @endif
</section>
