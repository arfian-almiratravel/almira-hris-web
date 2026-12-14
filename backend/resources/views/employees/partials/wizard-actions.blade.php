@php
    $backHref = $actions['back'] ?? null;
    $reviewHref = $actions['review'] ?? null;
    $canCancel = (bool) ($can['cancel'] ?? false);
    $submitDisabled = (bool) ($submittingDisabled ?? false);
    $reviewReady = (bool) ($reviewReady ?? false);
@endphp

<div class="mt-6 flex flex-col gap-3 border-t border-[var(--border)] pt-4 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between">
    <div class="flex flex-wrap gap-2">
        @if ($backHref)
            <a href="{{ $backHref }}" class="btn btn-secondary">
                <x-icon name="chevron-left" :size="16" />
                Kembali
            </a>
        @endif

        @if ($canCancel)
            <button
                type="submit"
                form="wizard-cancel-form"
                class="btn btn-danger-ghost"
                data-busy-label="Membatalkan…"
            >
                <x-icon name="trash" :size="16" />
                Batalkan draft
            </button>
        @endif
    </div>

    <div class="flex flex-col-reverse gap-2 sm:flex-row sm:flex-wrap sm:justify-end">
        @if ($step < 4)
            @if ($step === 3 && $reviewHref && $reviewReady)
                <a href="{{ $reviewHref }}" class="btn btn-outline">
                    <x-icon name="file" :size="16" />
                    Tinjau ringkasan
                </a>
            @elseif ($step === 3 && $reviewHref)
                <span class="btn btn-outline" aria-disabled="true" title="Lengkapi langkah 1–3 terlebih dahulu">
                    <x-icon name="file" :size="16" />
                    Tinjau ringkasan
                </span>
            @endif

            <button
                type="submit"
                class="btn btn-primary"
                data-busy-label="Menyimpan…"
                @disabled($submitDisabled)
            >
                <x-icon name="check" :size="16" />
                Simpan &amp; lanjut
            </button>
        @else
            <button
                type="submit"
                class="btn btn-primary"
                data-busy-label="Menyimpan karyawan…"
                @disabled($submitDisabled)
            >
                <x-icon name="check" :size="16" />
                Simpan karyawan
            </button>
        @endif
    </div>
</div>
