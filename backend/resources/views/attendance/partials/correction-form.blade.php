@php
    $mode = $mode ?? 'create';
    $isEdit = $mode === 'edit';
    $title = $title ?? ($isEdit ? 'Ubah draft koreksi' : 'Ajukan koreksi absensi');
    $breadcrumbs = $breadcrumbs ?? [];
    $flash = array_merge(['status' => [], 'error' => null, 'warning' => null], $flash ?? []);
    $employee = $employee ?? null;
    $employees = $employees ?? [];
    $events = $events ?? [];
    $locked = (bool) ($locked ?? false);
    $can = array_merge(['submit' => false], $can ?? []);
    $errors = (array) ($errors ?? []);
    $old = (array) ($old ?? []);
    $denied = (bool) ($denied ?? false);
    $loading = (bool) ($loading ?? false);
    $pageError = $pageError ?? null;
    $timezone = $timezone ?? 'Asia/Jakarta';
    $links = $links ?? [];
    $clientEventId = $clientEventId ?? '';
    $expectedVersion = $expectedVersion ?? null;
    $formAction = $formAction ?? url('/attendance/corrections');
    $cancelHref = $cancelHref ?? ($links['correction'] ?? url('/attendance/corrections/create'));
    $correctionTypeOptions = $correctionTypeOptions ?? ['add' => 'Tambah jam', 'edit' => 'Ubah jam', 'void' => 'Batalkan event'];
    $workDate = $workDate ?? ($old['work_date'] ?? null);

    $hasPageError = is_array($pageError) && count($pageError) > 0;
    $blockingError = $hasPageError && ! in_array($pageError['title'] ?? '', ['Data telah berubah'], true);
    $disabled = $denied || ! $can['submit'] || $locked;

    $employeeOptions = [];
    foreach ($employees as $optionEmployee) {
        $employeeOptions[$optionEmployee['id']] = $optionEmployee['name'].' · '.$optionEmployee['number'];
    }

    $eventOptions = [];
    foreach ($events as $event) {
        $eventOptions[$event['id']] = $event['label'];
    }

    $fieldIdMap = [
        'employee_id' => 'employee_id',
        'attendance_event_id' => 'attendance_event_id',
        'correction_type' => 'correction_type',
        'work_date' => 'work_date',
        'new_clock_in_at' => 'new_clock_in_at',
        'new_clock_out_at' => 'new_clock_out_at',
        'reason' => 'reason',
    ];

    $errorCount = collect($errors)->flatten()->count();
    $selectedEvent = $old['attendance_event_id'] ?? null;
    $selectedType = $old['correction_type'] ?? ($isEdit ? 'edit' : 'edit');
@endphp

<div
    class="mx-auto flex max-w-5xl flex-col gap-6"
    data-attendance
    data-attendance-correction
    data-correction-screen="{{ $mode }}"
>
    @include('attendance.partials.styles')

    <x-t11.page-header
        :eyebrow="$isEdit ? 'Kehadiran · Draft' : 'Kehadiran · Koreksi'"
        :title="$title"
        subtitle="Koreksi diajukan ke approval T12; T13 tidak menyetujui sendiri. Event asli tetap immutable dan koreksi yang disetujui membuat event baru."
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

    @if ($loading)
        <div class="card" aria-busy="true">
            <span class="skeleton block h-5 w-44"></span>
            <span class="skeleton mt-3 block h-4 w-full"></span>
            <span class="skeleton mt-2 block h-4 w-3/4"></span>
            <p class="sr-only" role="status" aria-live="polite">Memuat formulir koreksi.</p>
        </div>
    @elseif (! $blockingError)
        @if ($locked)
            <div class="alert alert-warning" role="alert" data-correction-locked>
                <x-icon name="shield" :size="18" />
                <div class="min-w-0">
                    <p class="font-semibold">Periode terkunci — koreksi tidak dapat diajukan</p>
                    <p class="mt-1 text-[0.8125rem]">
                        Server menolak koreksi ke periode lock dengan status 409, termasuk POST langsung.
                        Hanya Admin/HR yang dapat membuka kunci dengan alasan; setelah terbuka, formulir ini dapat dipakai lagi.
                    </p>
                </div>
            </div>
        @endif

        @if (! $denied)
            @if ($errorCount > 0)
                <x-form-error-summary
                    id="correction-form-errors"
                    :errors="$errors"
                    :field-id-map="$fieldIdMap"
                    :focus-on-mount="true"
                    title="Periksa kembali isian koreksi"
                />
            @endif

            <form
                id="correction-form"
                method="POST"
                action="{{ $formAction }}"
                class="card flex flex-col gap-4"
                aria-labelledby="correction-form-heading"
                data-correction-form
                data-submit-guard
            >
                @csrf
                @if ($isEdit)
                    @method('PATCH')
                @endif
                <input type="hidden" name="client_event_id" value="{{ $clientEventId }}">
                @if ($expectedVersion !== null)
                    <input type="hidden" name="expected_version" value="{{ $expectedVersion }}">
                @endif

                <div>
                    <h2 id="correction-form-heading" class="text-[1rem] font-semibold">
                        {{ $isEdit ? 'Perbaiki draft koreksi' : 'Detail koreksi' }}
                    </h2>
                    <p class="mt-1 text-[0.8125rem] text-[var(--text-secondary)]">
                        Alasan wajib diisi. Approver ditentukan server (manager aktif → HR → Admin); tidak ada self-approval.
                        @if ($isEdit)
                            Draft memakai optimistic lock <span class="tabular">expected_version {{ $expectedVersion ?? '—' }}</span>.
                        @endif
                    </p>
                </div>

                @if (count($employeeOptions) > 0)
                    <x-form-field
                        name="employee_id"
                        label="Karyawan (on-behalf)"
                        type="select"
                        :value="$old['employee_id'] ?? ($employee['id'] ?? null)"
                        :options="$employeeOptions"
                        :error="$errors['employee_id'] ?? null"
                        help="HR/Admin dapat mengajukan atas nama karyawan tenant; aksi diaudit."
                        required
                        :disabled="$disabled"
                    />
                @elseif ($employee)
                    <p class="field-help">
                        Koreksi untuk <span class="font-medium text-[var(--text-primary)]">{{ $employee['name'] }}</span>
                        (<span class="tabular">{{ $employee['employee_number'] }}</span>). Karyawan hanya dapat mengoreksi event miliknya.
                    </p>
                @endif

                <x-form-field
                    name="attendance_event_id"
                    label="Event asal (opsional)"
                    type="select"
                    :value="$selectedEvent"
                    :options="$eventOptions"
                    placeholder="Tanpa event asal (koreksi tambahan)"
                    :error="$errors['attendance_event_id'] ?? null"
                    help="Wajib untuk tipe edit/void; koreksi tambahan boleh tanpa event asal."
                    :disabled="$disabled"
                />

                <div class="grid gap-4 sm:grid-cols-2">
                    <x-form-field
                        name="correction_type"
                        label="Jenis koreksi"
                        type="select"
                        :value="$selectedType"
                        :options="$correctionTypeOptions"
                        :error="$errors['correction_type'] ?? null"
                        required
                        :disabled="$disabled"
                    />

                    <x-form-field
                        name="work_date"
                        label="Tanggal kerja"
                        type="date"
                        :value="$workDate"
                        :error="$errors['work_date'] ?? null"
                        help="Mengikuti shift start pada zona waktu tenant; periode terkunci ditolak."
                        required
                        :disabled="$disabled"
                    />
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <x-form-field
                        name="new_clock_in_at"
                        label="Clock in baru"
                        type="datetime-local"
                        :value="$old['new_clock_in_at'] ?? null"
                        :error="$errors['new_clock_in_at'] ?? null"
                        help="Waktu lokal tenant; wajib untuk koreksi clock in."
                        :disabled="$disabled"
                    />
                    <x-form-field
                        name="new_clock_out_at"
                        label="Clock out baru"
                        type="datetime-local"
                        :value="$old['new_clock_out_at'] ?? null"
                        :error="$errors['new_clock_out_at'] ?? null"
                        help="Mendukung shift overnight; server mengonversi ke UTC."
                        :disabled="$disabled"
                    />
                </div>

                <x-form-field
                    name="reason"
                    label="Alasan koreksi"
                    type="textarea"
                    :value="$old['reason'] ?? ''"
                    :error="$errors['reason'] ?? null"
                    help="Wajib, 1–200 karakter. Alasan tampil di detail koreksi dan approval, bukan di daftar publik."
                    :rows="4"
                    :input-attributes="['maxlength' => 200]"
                    required
                    :disabled="$disabled"
                />

                <div class="flex flex-wrap items-center gap-2">
                    <button
                        type="submit"
                        class="btn btn-primary"
                        @if ($disabled) disabled aria-disabled="true" @endif
                    >
                        <x-icon name="check-circle" :size="16" />
                        {{ $isEdit ? 'Simpan draft' : 'Ajukan koreksi' }}
                    </button>
                    <a href="{{ $cancelHref }}" class="btn btn-outline">Batal</a>
                </div>

                <p class="field-help">
                    Retry dengan <span class="code">client_event_id</span> yang sama idempoten. Submit membuat koreksi
                    <span class="font-medium">submitted</span> dan approval T12 secara atomik; tanpa approver sah → 409.
                </p>
            </form>

            @if (count($events) > 0)
                <section class="card" aria-labelledby="correction-events-heading">
                    <h2 id="correction-events-heading" class="text-[0.9375rem] font-semibold">Event kandidat</h2>
                    <p class="mt-1 text-[0.75rem] text-[var(--text-secondary)]">
                        Hanya event milik karyawan pada tenant dan periode yang sama. Event asli tidak berubah.
                    </p>
                    <ul class="mt-3 divide-y divide-[var(--border)]">
                        @foreach ($events as $event)
                            <li class="flex flex-wrap items-center justify-between gap-2 py-2.5">
                                <span class="min-w-0">
                                    <span class="block text-[0.8125rem] font-medium">{{ $event['label'] }}</span>
                                    <span class="block text-[0.75rem] text-[var(--text-secondary)]">
                                        {{ $event['event_type'] === 'clock_out' ? 'Clock out' : 'Clock in' }} · {{ $event['source'] }} · <span class="tabular">{{ $event['work_date'] }}</span>
                                    </span>
                                </span>
                                <span class="badge badge-neutral">
                                    <x-icon name="clock" :size="14" />
                                    {{ $event['occurred_at'] }}
                                </span>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
        @endif
    @endif
</div>
