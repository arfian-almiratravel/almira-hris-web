@props([
    'policies' => [],
    'employees' => [],
    'employee' => [],
    'form' => [],
    'attachments' => [],
    'version' => null,
    'approvalDelegation' => null,
    'errors' => [],
    'old' => [],
    'can' => [],
    'balances' => [],
    'notice' => null,
    'backHref' => null,
    'state' => 'default',
])

@php
    $form = array_merge([
        'action_store' => url('/time-off'),
        'action_update' => url('/time-off'),
        'action_submit' => null,
        'idempotency_key' => '',
        'max_reason' => 200,
        'max_files' => 5,
        'max_file_size' => '10 MB',
        'accept' => '.jpg,.jpeg,.png,.pdf,.csv,.xlsx',
    ], is_array($form) ? $form : []);

    $errors = is_array($errors) ? $errors : [];
    $old = is_array($old) ? $old : [];
    $can = is_array($can) ? $can : [];
    $employee = is_array($employee) ? $employee : [];
    $employees = is_array($employees) ? $employees : [];
    $policies = is_array($policies) ? $policies : [];
    $attachments = is_array($attachments) ? $attachments : [];
    $approvalDelegation = is_array($approvalDelegation) ? $approvalDelegation : null;
    $notice = is_array($notice) ? $notice : null;
    $backHref = $backHref ?? url('/time-off');

    $isEdit = $version !== null;
    $formAction = $isEdit ? $form['action_update'] : $form['action_store'];
    $method = $isEdit ? 'PATCH' : 'POST';
    $maxReason = (int) ($form['max_reason'] ?? 200);
    $fieldError = static fn (string $key) => $errors[$key] ?? null;
    $firstError = static function (string $key) use ($errors) {
        $value = $errors[$key] ?? null;
        if (is_array($value)) {
            return $value[0] ?? null;
        }

        return $value;
    };
    $oldValue = static fn (string $key, $default = null) => $old[$key] ?? $default;

    $employeeOptions = [];
    foreach ($employees as $option) {
        if (isset($option['id'])) {
            $employeeOptions[$option['id']] = $option['label'] ?? $option['name'] ?? $option['id'];
        }
    }

    $policyOptions = [];
    foreach ($policies as $policy) {
        if (isset($policy['id'])) {
            $label = $policy['label'] ?? $policy['name'] ?? $policy['id'];
            if (! empty($policy['unit'])) {
                $label .= ' · ' . $policy['unit'];
            }
            $policyOptions[$policy['id']] = $label;
        }
    }

    $durationOptions = [
        'full_day' => 'Sehari penuh',
        'half_day' => 'Setengah hari',
        'hour' => 'Per jam',
    ];

    $requestTypeOptions = [
        'leave' => 'Cuti',
        'sick' => 'Sakit',
        'other' => 'Lainnya',
    ];

    $halfDayOptions = ['AM' => 'Pagi (AM)', 'PM' => 'Siang (PM)'];

    $attachmentFiles = [];
    foreach ($attachments as $attachment) {
        $bytes = (int) ($attachment['size_bytes'] ?? 0);
        $size = $bytes > 0 ? rtrim(rtrim(number_format($bytes / 1048576, 1, ',', '.'), '0'), ',') . ' MB' : '—';

        $attachmentFiles[] = [
            'name' => $attachment['original_name'] ?? $attachment['name'] ?? 'Berkas',
            'size' => $size,
            'type' => $attachment['mime_type'] ?? null,
            'state' => $attachment['scan_status'] ?? $attachment['state'] ?? 'pending',
            'error' => $attachment['error'] ?? null,
        ];
    }

    $hasBalanceError = ! empty($errors['balance']) || ! empty($errors['available_to_request']);
    $hasOverlapError = ! empty($errors['overlap']) || ! empty($errors['start_date_overlap']);
    $reasonValue = $oldValue('reason', '');
    $reasonLength = is_string($reasonValue) ? mb_strlen($reasonValue) : 0;
    $selectedEmployeeId = $oldValue('employee_id', $employee['id'] ?? null);
    $useEmployeeSelect = count($employeeOptions) > 1;

    $errorFieldMap = [
        'employee_id' => 'employee_id',
        'leave_policy_id' => 'leave_policy_id',
        'start_date' => 'start_date',
        'end_date' => 'end_date',
        'duration_type' => 'duration_type',
        'half_day_period' => 'half_day_period',
        'start_time' => 'start_time',
        'end_time' => 'end_time',
        'request_type' => 'request_type',
        'reason' => 'reason',
        'attachments' => 'attachments',
    ];
@endphp

<div class="flex flex-col gap-6" data-leave-form data-leave-state="{{ $state }}">
    @if ($hasBalanceError || $hasOverlapError || $notice)
        <div class="alert alert-warning" role="alert" data-leave-form-notice>
            <x-icon name="alert" :size="18" />
            <div class="min-w-0">
                @if ($hasBalanceError)
                    <p class="font-semibold">Saldo cuti tidak mencukupi.</p>
                    <p class="mt-1">Kurangi durasi atau pilih kebijakan lain. <a href="#leave-balance-heading" class="underline underline-offset-2">Lihat saldo cuti</a>.</p>
                @elseif ($hasOverlapError)
                    <p class="font-semibold">Tanggal bertumpuk dengan pengajuan aktif.</p>
                    <p class="mt-1">Pilih tanggal lain atau selesaikan pengajuan yang masih aktif terlebih dahulu.</p>
                @else
                    <p class="font-semibold">{{ $notice['title'] ?? 'Perhatian' }}</p>
                    <p class="mt-1">{{ $notice['message'] ?? '' }}</p>
                    @if (! empty($notice['href']))
                        <a href="{{ $notice['href'] }}" class="underline underline-offset-2">{{ $notice['linkLabel'] ?? 'Buka detail' }}</a>
                    @endif
                @endif
            </div>
        </div>
    @endif

    <x-form-error-summary :errors="$errors" :field-id-map="$errorFieldMap" id="leave-form-errors" :focus-on-mount="count($errors) > 0" />

    <form
        id="leave-request-form"
        method="post"
        action="{{ $formAction }}"
        enctype="multipart/form-data"
        class="space-y-4"
        data-submit-guard
    >
        @csrf
        @if (strtoupper($method) !== 'POST')
            @method($method)
        @endif

        <input type="hidden" name="action" value="draft">
        <input type="hidden" name="idempotency_key" value="{{ $form['idempotency_key'] }}">
        @if ($version !== null)
            <input type="hidden" name="draft_id" value="{{ $form['draft_id'] ?? '' }}">
            <input type="hidden" name="expected_version" value="{{ $version }}">
        @endif

        <div class="card space-y-4">
            <div>
                <h2 class="text-[1rem] font-semibold">Data pengajuan</h2>
                <p class="mt-1 text-[0.8125rem] text-[var(--text-secondary)]">
                    Simpan sebagai draft terlebih dahulu. Pengajuan dikirim melalui aksi terpisah agar validasi, saldo, dan approval diputuskan server.
                </p>
            </div>

            <div class="grid gap-4 md:grid-cols-2">
                @if ($useEmployeeSelect)
                    <x-form-field
                        label="Karyawan"
                        name="employee_id"
                        type="select"
                        :value="$selectedEmployeeId"
                        :options="$employeeOptions"
                        :error="$fieldError('employee_id')"
                        required
                        help="HR/Admin dapat mengajukan atas nama karyawan; aksi ini tercatat di audit."
                    />
                @else
                    <div class="field">
                        <p class="field-label">Karyawan</p>
                        <div class="card-inner px-3 py-2">
                            <p class="text-[0.875rem] font-semibold">{{ $employee['name'] ?? 'Karyawan' }}</p>
                            <p class="text-[0.75rem] text-[var(--text-secondary)]">{{ $employee['employee_number'] ?? '—' }}</p>
                        </div>
                        <input type="hidden" name="employee_id" value="{{ $selectedEmployeeId ?? '' }}">
                        @if ($firstError('employee_id'))
                            <p class="field-error"><x-icon name="alert" :size="14" /><span>{{ $firstError('employee_id') }}</span></p>
                        @endif
                    </div>
                @endif

                <x-form-field
                    label="Kebijakan cuti"
                    name="leave_policy_id"
                    type="select"
                    :value="$oldValue('leave_policy_id')"
                    :options="$policyOptions"
                    placeholder="Pilih kebijakan"
                    :error="$fieldError('leave_policy_id')"
                    required
                    help="Kebijakan menentukan unit, periode, dan batas saldo."
                />

                <x-form-field
                    label="Tanggal mulai"
                    name="start_date"
                    type="date"
                    :value="$oldValue('start_date')"
                    :error="$fieldError('start_date')"
                    required
                />

                <x-form-field
                    label="Tanggal selesai"
                    name="end_date"
                    type="date"
                    :value="$oldValue('end_date')"
                    :error="$fieldError('end_date')"
                    required
                    help="Tanggal selesai harus setelah atau sama dengan tanggal mulai."
                />

                <x-form-field
                    label="Tipe durasi"
                    name="duration_type"
                    type="select"
                    :value="$oldValue('duration_type', 'full_day')"
                    :options="$durationOptions"
                    :error="$fieldError('duration_type')"
                    required
                />

                <x-form-field
                    label="Sesi setengah hari"
                    name="half_day_period"
                    type="select"
                    :value="$oldValue('half_day_period')"
                    :options="$halfDayOptions"
                    placeholder="Hanya untuk setengah hari"
                    :error="$fieldError('half_day_period')"
                    help="Diisi hanya bila tipe durasi setengah hari dan diizinkan kebijakan."
                />

                <x-form-field
                    label="Jam mulai"
                    name="start_time"
                    type="time"
                    :value="$oldValue('start_time')"
                    :error="$fieldError('start_time')"
                    help="Untuk durasi per jam atau setengah hari."
                />

                <x-form-field
                    label="Jam selesai"
                    name="end_time"
                    type="time"
                    :value="$oldValue('end_time')"
                    :error="$fieldError('end_time')"
                    help="Jam selesai harus setelah jam mulai."
                />

                <x-form-field
                    label="Jenis pengajuan"
                    name="request_type"
                    type="select"
                    :value="$oldValue('request_type', 'leave')"
                    :options="$requestTypeOptions"
                    :error="$fieldError('request_type')"
                    required
                />
            </div>

            <div>
                <x-form-field
                    label="Alasan"
                    name="reason"
                    type="textarea"
                    :value="$reasonValue"
                    :error="$fieldError('reason')"
                    :rows="4"
                    :input-attributes="['maxlength' => $maxReason, 'data-reason-input' => true]"
                    :help="'Boleh dilengkapi sebelum kirim; wajib saat submit. Maksimal ' . $maxReason . ' karakter.'"
                />
                <p class="field-help" data-reason-counter data-max="{{ $maxReason }}" aria-live="polite">
                    <span data-reason-count>{{ $reasonLength }}</span>/{{ $maxReason }} karakter
                </p>
            </div>

            <x-attachment-picker
                :files="$attachmentFiles"
                :max-files="$form['max_files']"
                :max-size="$form['max_file_size']"
                :accept="$form['accept']"
                :disabled="($state === 'disabled') || ! ($can['draft'] ?? true)"
                data-attachment-picker="true"
            />

            @if ($approvalDelegation)
                <div class="card-inner p-4" data-approval-delegation>
                    <p class="text-[0.8125rem] font-semibold text-[var(--text-primary)]">Info delegasi approver</p>
                    <p class="mt-1 text-[0.75rem] text-[var(--text-secondary)]">
                        {{ $approvalDelegation['note'] ?? 'Approver Anda sedang didelegasikan. Info ini hanya untuk membaca; pemohon tidak memilih approver.' }}
                    </p>
                    <dl class="mt-2 grid gap-2 text-[0.75rem] sm:grid-cols-2">
                        <div>
                            <dt class="text-[var(--text-secondary)]">Delegate</dt>
                            <dd class="font-medium">{{ $approvalDelegation['name'] ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-[var(--text-secondary)]">Periode delegasi</dt>
                            <dd class="font-medium">{{ $approvalDelegation['period'] ?? '—' }}</dd>
                        </div>
                    </dl>
                </div>
            @endif
        </div>

        <div class="flex flex-wrap items-center justify-end gap-2">
            <a href="{{ $backHref }}" class="btn btn-secondary">
                <x-icon name="chevron-left" :size="16" />
                Kembali
            </a>

            <button
                type="submit"
                class="btn btn-primary"
                data-busy-label="Menyimpan…"
                @if (($state === 'disabled') || ! ($can['draft'] ?? true)) disabled aria-disabled="true" @endif
            >
                <x-icon name="file" :size="16" />
                Simpan draft
            </button>
        </div>
    </form>

    @if ($isEdit && ! empty($form['action_submit']) && ($can['submit'] ?? false))
        <form
            id="leave-submit-form"
            method="post"
            action="{{ $form['action_submit'] }}"
            class="card flex flex-wrap items-center justify-between gap-3"
            data-submit-guard
        >
            @csrf
            <input type="hidden" name="expected_version" value="{{ $version }}">
            <input type="hidden" name="idempotency_key" value="{{ $form['idempotency_key'] }}">

            <div class="min-w-0">
                <p class="text-[0.875rem] font-semibold">Kirim pengajuan</p>
                <p class="mt-0.5 text-[0.75rem] text-[var(--text-secondary)]">
                    Draft disimpan dengan versi {{ $version }}. Submit membuat approval dan tidak dapat diedit setelahnya.
                </p>
            </div>

            <button type="submit" class="btn btn-primary" data-busy-label="Mengirim…" @if ($state === 'disabled') disabled aria-disabled="true" @endif>
                <x-icon name="check" :size="16" />
                Kirim pengajuan
            </button>
        </form>
    @elseif (! $isEdit)
        <div class="card-inner p-4" data-submit-note>
            <p class="text-[0.8125rem] text-[var(--text-secondary)]">
                <x-icon name="info" :size="14" class="inline align-[-2px]" />
                Pengajuan dikirim dari halaman detail draft setelah draft tersimpan. Semua lampiran harus lolos pemindaian sebelum submit.
            </p>
        </div>
    @endif
</div>
