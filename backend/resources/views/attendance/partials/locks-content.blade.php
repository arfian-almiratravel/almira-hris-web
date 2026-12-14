@php
    $title = $title ?? 'Periode lock';
    $breadcrumbs = $breadcrumbs ?? [];
    $flash = array_merge(['status' => [], 'error' => null, 'warning' => null], $flash ?? []);
    $table = $table ?? ['columns' => [], 'rows' => [], 'pagination' => null, 'loading' => false, 'error' => null, 'empty' => null];
    $lockedPeriods = $lockedPeriods ?? [];
    $can = array_merge(['manage_lock' => false], $can ?? []);
    $lockForm = array_merge(['action' => url('/attendance/period-locks'), 'period' => '', 'confirm' => false], $lockForm ?? []);
    $errors = (array) ($errors ?? []);
    $denied = (bool) ($denied ?? false);
    $pageError = $pageError ?? null;
    $timezone = $timezone ?? 'Asia/Jakarta';

    $hasPageError = is_array($pageError) && count($pageError) > 0;
    $blockingError = $hasPageError && (($pageError['title'] ?? '') !== 'Data telah berubah');
    $formDisabled = ! ($can['manage_lock'] ?? false);
    $errorCount = collect($errors)->flatten()->count();

    $fieldIdMap = [
        'period' => 'period',
        'confirm' => 'period-lock-confirm',
        'reason' => 'reason',
    ];
@endphp

<div
    class="mx-auto flex max-w-6xl flex-col gap-6"
    data-attendance
    data-attendance-locks
>
    @include('attendance.partials.styles')

    <x-t11.page-header
        eyebrow="Kehadiran · Administrasi"
        :title="$title"
        subtitle="Periode lock bulanan menolak koreksi absensi di server (409), termasuk POST langsung. Unlock wajib menyertakan alasan dan diaudit."
        :breadcrumbs="$breadcrumbs"
        :meta="'Zona waktu: '.$timezone"
    >
        <x-slot:actions>
            <a href="{{ $links['index'] ?? url('/attendance') }}" class="btn btn-outline">
                <x-icon name="chevron-left" :size="16" />
                Daftar absensi
            </a>
        </x-slot:actions>
    </x-t11.page-header>

    <x-t11.flash :flash="$flash" />

    @if ($hasPageError)
        @include('attendance.partials.page-error', [
            'pageError' => $pageError,
            'denied' => $denied,
            'title' => 'Gagal memuat data',
        ])
    @endif

    @if (! $blockingError)
        @if ($errorCount > 0)
            <x-form-error-summary
                id="period-lock-errors"
                :errors="$errors"
                :field-id-map="$fieldIdMap"
                :focus-on-mount="true"
                title="Periksa kembali pengaturan periode"
            />
        @endif

        <form
            id="period-lock-form"
            method="POST"
            action="{{ $lockForm['action'] }}"
            class="card flex flex-col gap-4"
            aria-labelledby="period-lock-heading"
            data-period-lock-form
            data-submit-guard
        >
            @csrf

            <div>
                <h2 id="period-lock-heading" class="text-[1rem] font-semibold">Kunci periode</h2>
                <p class="mt-1 text-[0.8125rem] text-[var(--text-secondary)]">
                    Satu baris per bulan. Lock duplikat ditolak 409; re-lock setelah unlock memakai baris yang sama dengan audit baru.
                </p>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <x-form-field
                    name="period"
                    label="Periode (bulan)"
                    type="month"
                    :value="$lockForm['period']"
                    :error="$errors['period'] ?? null"
                    help="Contoh 2026-12. period_start tanggal 1 dan period_end akhir bulan."
                    required
                    :disabled="$formDisabled"
                />

                <div class="field">
                    <span class="field-label">Konfirmasi</span>
                    <label for="period-lock-confirm" class="flex min-h-[44px] items-start gap-2 text-[0.8125rem]">
                        <input
                            id="period-lock-confirm"
                            name="confirm"
                            type="checkbox"
                            value="1"
                            class="mt-1 h-4 w-4 flex-shrink-0"
                            @checked($lockForm['confirm'])
                            required
                            @disabled($formDisabled)
                            @if (! empty($errors['confirm'])) aria-invalid="true" aria-describedby="period-lock-confirm-error" @endif
                        >
                        <span>Saya memahami koreksi ke periode ini akan ditolak setelah dikunci.</span>
                    </label>
                    @if (! empty($errors['confirm']))
                        <p id="period-lock-confirm-error" class="field-error mt-1">
                            <x-icon name="alert" :size="14" />
                            <span>{{ implode(' ', (array) $errors['confirm']) }}</span>
                        </p>
                    @endif
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <button type="submit" class="btn btn-primary" @if ($formDisabled) disabled aria-disabled="true" @endif>
                    <x-icon name="shield" :size="16" />
                    Kunci periode
                </button>
                <p class="field-help">Aksi mengembalikan 302 + flash "Periode dikunci."</p>
            </div>
        </form>

        <x-t11.data-table
            :table="$table"
            class="attendance-table"
            label="Daftar periode lock"
            caption="Periode lock dengan status, aktor dan waktu lock/unlock, alasan buka, serta jumlah koreksi."
        />

        @if (count($lockedPeriods) > 0)
            <section class="card" aria-labelledby="period-unlock-heading">
                <h2 id="period-unlock-heading" class="text-[0.9375rem] font-semibold">Buka kunci periode</h2>
                <p class="mt-1 text-[0.8125rem] text-[var(--text-secondary)]">
                    Alasan wajib (maksimal 200 karakter). Unlock kedua idempoten: 302/flash tanpa perubahan.
                </p>

                <div class="mt-4 flex flex-col gap-4">
                    @foreach ($lockedPeriods as $period)
                        <form
                            id="unlock-{{ $period['id'] }}"
                            method="POST"
                            action="{{ $period['unlockAction'] ?? url('/attendance/period-locks/'.$period['id'].'/unlock') }}"
                            class="card-inner flex flex-col gap-3"
                            aria-labelledby="unlock-{{ $period['id'] }}-heading"
                            data-period-unlock-form
                            data-submit-guard
                        >
                            @csrf

                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <h3 id="unlock-{{ $period['id'] }}-heading" class="text-[0.875rem] font-semibold">
                                    {{ $period['period_label'] }}
                                </h3>
                                <x-status-badge status="warning" label="Terkunci" />
                            </div>

                            <x-form-field
                                name="reason"
                                :id="'unlock-'.$period['id'].'-reason'"
                                label="Alasan membuka kunci"
                                type="textarea"
                                :value="old('reason')"
                                :rows="3"
                                :input-attributes="['maxlength' => 200]"
                                help="Wajib, maksimal 200 karakter. Tersimpan di audit."
                                required
                                :disabled="$formDisabled"
                            />

                            <label for="unlock-{{ $period['id'] }}-confirm" class="flex min-h-[44px] items-start gap-2 text-[0.8125rem]">
                                <input
                                    id="unlock-{{ $period['id'] }}-confirm"
                                    name="confirm"
                                    type="checkbox"
                                    value="1"
                                    class="mt-1 h-4 w-4 flex-shrink-0"
                                    required
                                    @disabled($formDisabled)
                                >
                                <span>Saya memahami koreksi ke periode ini akan diizinkan lagi setelah dibuka.</span>
                            </label>

                            <div>
                                <button type="submit" class="btn btn-secondary" @if ($formDisabled) disabled aria-disabled="true" @endif>
                                    <x-icon name="refresh" :size="16" />
                                    Buka kunci
                                </button>
                            </div>
                        </form>
                    @endforeach
                </div>
            </section>
        @endif
    @endif
</div>
