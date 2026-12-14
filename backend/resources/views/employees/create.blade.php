@extends('layouts.app')

@php
    $steps = $steps ?? [
        ['number' => 1, 'label' => 'Data pribadi', 'description' => 'Identitas & kontak'],
        ['number' => 2, 'label' => 'Kepegawaian', 'description' => 'Nomor, tanggal, unit'],
        ['number' => 3, 'label' => 'Akun & undangan', 'description' => 'Email login & undangan'],
        ['number' => 4, 'label' => 'Review & simpan', 'description' => 'Ringkasan sebelum commit'],
    ];

    $step = (int) ($step ?? 1);
    $step = max(1, min(4, $step));

    $draft = $draft ?? [
        'id' => null,
        'step' => $step,
        'data' => [],
        'completed_steps' => [],
        'review_ready' => false,
        'updated_at' => null,
    ];

    $old = array_merge((array) ($draft['data'] ?? []), (array) ($old ?? []));

    $errors = $errors instanceof \Illuminate\Support\ViewErrorBag
        ? $errors->getBag('default')->getMessages()
        : (array) ($errors ?? []);

    $orgRefs = array_merge([
        'org_units' => [],
        'job_positions' => [],
        'job_levels' => [],
        'grades' => [],
        'managers' => [],
    ], (array) ($orgRefs ?? []));

    $optionSets = array_merge([
        'gender' => [],
        'marital_status' => [],
        'religion' => [],
    ], (array) ($optionSets ?? []));

    $statusOptions = $statusOptions ?? [
        ['value' => 'active', 'label' => 'Aktif', 'tone' => 'success'],
        ['value' => 'inactive', 'label' => 'Nonaktif', 'tone' => 'neutral'],
    ];

    $inviteOptions = array_merge([
        'default' => false,
        'role' => 'Employee',
        'expires_in_hours' => 72,
    ], (array) ($inviteOptions ?? []));

    $actions = array_merge([
        'back' => null,
        'save' => '#',
        'review' => null,
        'submit' => null,
        'cancel' => '#',
    ], (array) ($actions ?? []));

    $can = array_merge(['submit' => true, 'cancel' => true], (array) ($can ?? []));

    $review = $review ?? null;
    $commitToken = $commitToken ?? null;
    $submittingDisabled = ! ($can['submit'] ?? false);
    $reviewReady = (bool) ($draft['review_ready'] ?? false);

    $flash = array_merge(['status' => [], 'error' => null, 'warning' => null], (array) ($flash ?? []));

    $fieldIdMap = [
        'full_name' => 'full_name',
        'birth_date' => 'birth_date',
        'birth_place' => 'birth_place',
        'gender' => 'gender',
        'marital_status' => 'marital_status',
        'religion' => 'religion',
        'nik' => 'nik',
        'npwp' => 'npwp',
        'phone' => 'phone',
        'personal_email' => 'personal_email',
        'address' => 'address',
        'emergency_contact_name' => 'emergency_contact_name',
        'emergency_contact_phone' => 'emergency_contact_phone',
        'employee_number' => 'employee_number',
        'join_date' => 'join_date',
        'status' => 'status',
        'org_unit_id' => 'org_unit_id',
        'job_position_id' => 'job_position_id',
        'job_level_id' => 'job_level_id',
        'grade_id' => 'grade_id',
        'manager_employee_id' => 'manager_employee_id',
        'effective_from' => 'effective_from',
        'effective_to' => 'effective_to',
        'login_email' => 'login_email',
        'invite_now' => 'invite_now',
        'confirm' => 'confirm',
        'commit_token' => 'commit_token',
    ];

    // A server redirect should land on the first step with an error. If the
    // error refers to another step, point the summary at the summary itself
    // instead of a missing field id.
    $stepFieldNames = match ($step) {
        2 => [
            'employee_number', 'join_date', 'status', 'org_unit_id', 'job_position_id',
            'job_level_id', 'grade_id', 'manager_employee_id', 'effective_from', 'effective_to',
        ],
        3 => ['login_email', 'invite_now', 'role'],
        4 => ['confirm', 'commit_token'],
        default => [
            'full_name', 'birth_date', 'birth_place', 'gender', 'marital_status', 'religion',
            'nik', 'npwp', 'phone', 'personal_email', 'address',
            'emergency_contact_name', 'emergency_contact_phone',
        ],
    };

    foreach (array_keys($errors) as $errorField) {
        if (! in_array($errorField, $stepFieldNames, true)) {
            $fieldIdMap[$errorField] = 'employee-wizard-errors';
        }
    }

    $stepPartial = match ($step) {
        2 => 'employees.partials.wizard-step-employment',
        3 => 'employees.partials.wizard-step-invite',
        4 => 'employees.partials.wizard-step-review',
        default => 'employees.partials.wizard-step-personal',
    };
@endphp

@section('content')
    <div class="mx-auto flex w-full max-w-5xl flex-col gap-4" data-employee-wizard>
        <x-t11.page-header
            eyebrow="Karyawan · Baru"
            title="Tambah karyawan"
            subtitle="Lengkapi empat langkah berikut. Draft disimpan di sesi server dan tidak menjadi record karyawan sampai Anda memilih Simpan karyawan pada langkah review."
            :breadcrumbs="$breadcrumbs ?? []"
        />

        @if (! empty($pageError))
            <div class="alert alert-danger" role="alert">
                <x-icon name="alert" :size="18" />
                <div class="min-w-0">
                    <p class="font-semibold">{{ $pageError['message'] ?? 'Terjadi kendala.' }}</p>
                    @if (! empty($pageError['correlation']))
                        <p class="mt-1 text-[0.75rem]">Kode korelasi: <span class="code">{{ $pageError['correlation'] }}</span></p>
                    @endif
                    @if (! empty($pageError['retryHref']))
                        <p class="mt-1">
                            <a class="underline underline-offset-2" href="{{ $pageError['retryHref'] }}">Muat ulang data</a>
                        </p>
                    @endif
                </div>
            </div>
        @endif

        @if (! empty($stale))
            <div class="alert alert-warning" role="alert">
                <x-icon name="alert" :size="18" />
                <div class="min-w-0">
                    <p class="font-semibold">Draft sudah berubah.</p>
                    <p class="mt-1 text-[0.8125rem]">
                        Versi saat ini <span class="tabular">{{ $stale['currentVersion'] ?? '—' }}</span>,
                        diperbarui <span class="tabular">{{ $stale['updatedAt'] ?? '—' }}</span>.
                        Data tidak ditimpa.
                    </p>
                    @if (! empty($stale['reloadHref']))
                        <p class="mt-1">
                            <a class="underline underline-offset-2" href="{{ $stale['reloadHref'] }}">Muat versi terbaru</a>
                        </p>
                    @endif
                </div>
            </div>
        @endif

        <x-t11.flash :flash="$flash" />

        @if (count($errors) > 0)
            <x-form-error-summary
                id="employee-wizard-errors"
                :errors="$errors"
                :field-id-map="$fieldIdMap"
                :focus-on-mount="true"
                title="Periksa kembali isian Anda"
            />
        @endif

        @component('employees.partials.wizard-progress', ['steps' => $steps, 'current' => $step, 'title' => 'Tambah karyawan', 'draftNote' => 'Draft disimpan di sesi server setelah setiap langkah disimpan.'])
            <form
                id="employee-wizard-form"
                method="POST"
                action="{{ $step >= 4 ? ($actions['submit'] ?? '#') : ($actions['save'] ?? '#') }}"
                data-submit-guard
                data-wizard-step="{{ $step }}"
                aria-label="Formulir tambah karyawan langkah {{ $step }}"
            >
                @csrf

                @if ($step >= 4 && $commitToken)
                    <input type="hidden" name="commit_token" value="{{ $commitToken }}">
                @endif

                @include($stepPartial, [
                    'step' => $step,
                    'old' => $old,
                    'errors' => $errors,
                    'orgRefs' => $orgRefs,
                    'optionSets' => $optionSets,
                    'statusOptions' => $statusOptions,
                    'inviteOptions' => $inviteOptions,
                    'review' => $review,
                    'can' => $can,
                ])

                @include('employees.partials.wizard-actions', [
                    'step' => $step,
                    'actions' => $actions,
                    'can' => $can,
                    'reviewReady' => $reviewReady,
                    'submittingDisabled' => $submittingDisabled,
                ])
            </form>

            @if ($can['cancel'] ?? false)
                <form
                    id="wizard-cancel-form"
                    method="POST"
                    action="{{ $actions['cancel'] ?? '#' }}"
                    data-submit-guard
                    class="card-inner mt-4 p-4"
                    aria-label="Batalkan draft tambah karyawan"
                >
                    @csrf
                    @method('DELETE')

                    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                        <div class="min-w-0">
                            <p class="font-semibold">Batalkan draft</p>
                            <p class="mt-1 text-[0.8125rem] text-[var(--text-secondary)]">
                                Draft di sesi server akan dihapus. Tidak ada karyawan yang dibuat.
                            </p>
                        </div>

                        <label
                            for="cancel_confirm"
                            class="flex min-h-[44px] items-start gap-2 text-[0.8125rem]"
                        >
                            <input
                                id="cancel_confirm"
                                name="confirm"
                                type="checkbox"
                                value="1"
                                class="mt-1 h-4 w-4 flex-shrink-0"
                                required
                                @if (! empty($errors['confirm'])) aria-invalid="true" aria-describedby="cancel_confirm-error" @endif
                            >
                            <span>Saya yakin ingin membatalkan draft.</span>
                        </label>
                    </div>

                    @if (! empty($errors['confirm']))
                        <p id="cancel_confirm-error" class="field-error mt-2">
                            <x-icon name="alert" :size="14" />
                            <span>{{ implode(' ', (array) $errors['confirm']) }}</span>
                        </p>
                    @endif
                </form>
            @endif
        @endcomponent
    </div>
@endsection
