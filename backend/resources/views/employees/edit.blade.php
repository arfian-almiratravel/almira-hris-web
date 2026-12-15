@extends('layouts.app')

@section('content')
    @php
        $employee = is_array($employee ?? null) ? $employee : [];
        $private = is_array($employee['private'] ?? null) ? $employee['private'] : [];
        $account = is_array($account ?? null) ? $account : null;
        $currentAssignment = is_array($currentAssignment ?? null) ? $currentAssignment : null;
        $optionSets = is_array($optionSets ?? []) ? $optionSets : [];
        $statusOptions = is_array($statusOptions ?? []) ? $statusOptions : [];
        $can = is_array($can ?? []) ? $can : [];
        $viewPrivate = (bool) ($view_private ?? false);
        $canSubmit = ! empty($can['update']);
        $old = is_array($old ?? []) ? $old : [];
        $errors = is_array($errors ?? []) ? $errors : [];
        $forms = is_array($forms ?? []) ? $forms : [];
        $editForm = is_array($forms['edit'] ?? null) ? $forms['edit'] : [];
        $version = (int) ($version ?? ($employee['version'] ?? 1));
        $formAction = $editForm['action'] ?? route('employees.update', $employee['id'] ?? '');
        $cancelHref = $editForm['cancelHref'] ?? route('employees.show', $employee['id'] ?? '');
        $statusChangeReasonRequired = (bool) ($statusChangeReasonRequired ?? false);

        $oldValue = static fn (string $key, mixed $default = null): mixed => array_key_exists($key, $old) ? $old[$key] : $default;

        $optionMap = static function (string $key) use ($optionSets): array {
            $map = [];

            foreach ($optionSets[$key] ?? [] as $option) {
                if (isset($option['value'])) {
                    $map[(string) $option['value']] = (string) ($option['label'] ?? $option['value']);
                }
            }

            return $map;
        };

        $statusMap = [];

        foreach ($statusOptions as $option) {
            if (isset($option['value'])) {
                $statusMap[(string) $option['value']] = (string) ($option['label'] ?? $option['value']);
            }
        }

        $status = is_array($employee['status'] ?? null) ? $employee['status'] : ['value' => 'active', 'label' => 'Aktif', 'tone' => 'neutral'];
        $emergency = is_array($private['emergency_contact'] ?? null) ? $private['emergency_contact'] : [];

        $values = [
            'full_name' => $oldValue('full_name', $employee['full_name'] ?? ''),
            'birth_date' => $oldValue('birth_date', $private['birth_date'] ?? ''),
            'birth_place' => $oldValue('birth_place', $private['birth_place'] ?? ''),
            'gender' => $oldValue('gender', $private['gender']['value'] ?? ''),
            'marital_status' => $oldValue('marital_status', $private['marital_status']['value'] ?? ''),
            'religion' => $oldValue('religion', $private['religion']['value'] ?? ''),
            'nik' => $oldValue('nik', $private['nik']['value'] ?? ''),
            'npwp' => $oldValue('npwp', $private['npwp']['value'] ?? ''),
            'phone' => $oldValue('phone', $private['phone'] ?? ''),
            'personal_email' => $oldValue('personal_email', $private['email'] ?? ''),
            'address' => $oldValue('address', $private['address'] ?? ''),
            'emergency_contact_name' => $oldValue('emergency_contact_name', $emergency['name'] ?? ''),
            'emergency_contact_phone' => $oldValue('emergency_contact_phone', $emergency['phone'] ?? ''),
            'employee_number' => $oldValue('employee_number', $employee['employee_number'] ?? ''),
            'join_date' => $oldValue('join_date', $employee['join_date'] ?? ''),
            'status' => $oldValue('status', $status['value'] ?? 'active'),
        ];

        $reasonValue = $oldValue('reason', '');
        $fieldError = static fn (string $field) => $errors[$field] ?? null;

        $errorFieldMap = [
            'full_name' => 'employee_full_name',
            'birth_date' => 'employee_birth_date',
            'birth_place' => 'employee_birth_place',
            'gender' => 'employee_gender',
            'marital_status' => 'employee_marital_status',
            'religion' => 'employee_religion',
            'nik' => 'employee_nik',
            'npwp' => 'employee_npwp',
            'phone' => 'employee_phone',
            'personal_email' => 'employee_personal_email',
            'address' => 'employee_address',
            'emergency_contact_name' => 'employee_emergency_contact_name',
            'emergency_contact_phone' => 'employee_emergency_contact_phone',
            'employee_number' => 'employee_number',
            'join_date' => 'employee_join_date',
            'status' => 'employee_status',
            'end_date' => 'employee_end_date',
            'version' => 'employee_version_note',
            'reason' => 'employee_reason',
        ];

        $assignmentFields = [
            ['label' => 'Unit organisasi', 'value' => $currentAssignment['org_unit']['name'] ?? null],
            ['label' => 'Jabatan', 'value' => $currentAssignment['job_position']['name'] ?? null],
            ['label' => 'Job level', 'value' => $currentAssignment['job_level']['name'] ?? null],
            ['label' => 'Grade', 'value' => $currentAssignment['grade']['name'] ?? null],
            ['label' => 'Atasan langsung', 'value' => $currentAssignment['manager']['name'] ?? null],
        ];
    @endphp

    <div class="mx-auto flex max-w-5xl flex-col gap-6">
        <x-t11.page-header
            eyebrow="Karyawan"
            :title="$title ?? 'Edit karyawan'"
            subtitle="Perbarui data pribadi dan kepegawaian. Perubahan assignment/transfer hanya melalui formulir transfer di halaman detail."
            :breadcrumbs="$breadcrumbs ?? []"
        >
            <x-slot:actions>
                <a href="{{ $cancelHref }}" class="btn btn-secondary">
                    <x-icon name="chevron-left" :size="16" />
                    Kembali
                </a>
            </x-slot:actions>
        </x-t11.page-header>

        <x-t11.flash :flash="$flash ?? []" />

        <div class="alert alert-info" role="note">
            <x-icon name="shield" :size="18" />
            <div class="min-w-0">
                <p class="font-semibold">Edit data inti, bukan riwayat assignment.</p>
                <p class="mt-1 text-[0.8125rem]">
                    Unit, jabatan, level, grade, dan atasan saat ini ditampilkan baca-saja. Gunakan aksi transfer pada halaman
                    detail karyawan agar riwayat tetap utuh. Perubahan akun login dikelola lewat menu akun (T06).
                </p>
            </div>
        </div>

        <x-form-error-summary
            id="employee-edit-errors"
            :errors="$errors"
            :field-id-map="$errorFieldMap"
            title="Periksa formulir karyawan"
            :focus-on-mount="count($errors) > 0"
        />

        <form
            id="employee-edit-form"
            method="post"
            action="{{ $formAction }}"
            class="flex flex-col gap-6"
            data-submit-guard
        >
            @csrf
            @method('PATCH')

            <input type="hidden" name="version" value="{{ $version }}">

            <section class="card space-y-4" aria-labelledby="employee-personal-heading">
                <div>
                    <h2 id="employee-personal-heading" class="text-[1rem] font-semibold">Data pribadi</h2>
                    <p class="mt-1 text-[0.8125rem] text-[var(--text-secondary)]">
                        Nama dan tanggal lahir wajib diisi. Data bertanda opsional dapat dilengkapi kemudian.
                    </p>
                </div>

                <div class="grid gap-4 md:grid-cols-2">
                    <x-form-field
                        label="Nama lengkap"
                        name="full_name"
                        id="employee_full_name"
                        :value="$values['full_name']"
                        :error="$fieldError('full_name')"
                        :required="true"
                        autocomplete="name"
                        placeholder="Sesuai dokumen resmi"
                    />

                    @if (! $viewPrivate)
                        <div class="md:col-span-2">
                            <div class="alert alert-warning" role="status">
                                <x-icon name="shield" :size="18" />
                                <div class="min-w-0">
                                    <p class="font-semibold">Data pribadi tidak ditampilkan.</p>
                                    <p class="mt-1 text-[0.8125rem]">
                                        Peran Anda dapat mengelola data kepegawaian tetapi tidak memiliki izin melihat atau
                                        mengubah data pribadi. Formulir edit dinonaktifkan agar nilai privat tidak tertimpa.
                                    </p>
                                </div>
                            </div>
                        </div>
                    @endif

                    @if ($viewPrivate)
                    <x-form-field
                        label="Tanggal lahir"
                        name="birth_date"
                        id="employee_birth_date"
                        type="date"
                        :value="$values['birth_date']"
                        :error="$fieldError('birth_date')"
                        :required="true"
                        help="Tidak boleh di masa depan. Mengikuti timezone organisasi."
                    />

                    <x-form-field
                        label="Tempat lahir"
                        name="birth_place"
                        id="employee_birth_place"
                        :value="$values['birth_place']"
                        :error="$fieldError('birth_place')"
                        placeholder="Kota/kabupaten"
                    />

                    <x-form-field
                        label="Jenis kelamin"
                        name="gender"
                        id="employee_gender"
                        type="select"
                        :value="$values['gender']"
                        :error="$fieldError('gender')"
                        :options="$optionMap('gender')"
                        placeholder="Tidak diisi"
                    />

                    <x-form-field
                        label="Status perkawinan"
                        name="marital_status"
                        id="employee_marital_status"
                        type="select"
                        :value="$values['marital_status']"
                        :error="$fieldError('marital_status')"
                        :options="$optionMap('marital_status')"
                        placeholder="Tidak diisi"
                        help="Opsional — kategori final menunggu keputusan HR."
                    />

                    <x-form-field
                        label="Agama"
                        name="religion"
                        id="employee_religion"
                        type="select"
                        :value="$values['religion']"
                        :error="$fieldError('religion')"
                        :options="$optionMap('religion')"
                        placeholder="Tidak diisi"
                        help="Opsional — kategori final menunggu keputusan HR."
                    />

                    <x-form-field
                        label="NIK"
                        name="nik"
                        id="employee_nik"
                        :value="$values['nik']"
                        :error="$fieldError('nik')"
                        :input-attributes="['inputmode' => 'numeric', 'maxlength' => 32]"
                        help="Hanya terlihat oleh Admin/HR. Tidak ditampilkan di direktori."
                    />

                    <x-form-field
                        label="NPWP"
                        name="npwp"
                        id="employee_npwp"
                        :value="$values['npwp']"
                        :error="$fieldError('npwp')"
                        :input-attributes="['inputmode' => 'numeric', 'maxlength' => 32]"
                        help="Hanya terlihat oleh Admin/HR."
                    />

                    <x-form-field
                        label="Nomor telepon"
                        name="phone"
                        id="employee_phone"
                        type="tel"
                        :value="$values['phone']"
                        :error="$fieldError('phone')"
                        autocomplete="tel"
                        placeholder="+62 …"
                    />

                    <x-form-field
                        label="Email pribadi"
                        name="personal_email"
                        id="employee_personal_email"
                        type="email"
                        :value="$values['personal_email']"
                        :error="$fieldError('personal_email')"
                        autocomplete="email"
                        help="Kontak pribadi, bukan email untuk login."
                    />

                    <div class="md:col-span-2">
                        <x-form-field
                            label="Alamat"
                            name="address"
                            id="employee_address"
                            type="textarea"
                            :value="$values['address']"
                            :error="$fieldError('address')"
                            :rows="3"
                            autocomplete="street-address"
                        />
                    </div>
                    @endif
                </div>

                @if ($viewPrivate)
                <fieldset class="card-inner p-4">
                    <legend class="px-1 text-[0.875rem] font-semibold">Kontak darurat</legend>
                    <p class="mt-1 text-[0.8125rem] text-[var(--text-secondary)]">
                        Isi keduanya atau biarkan kosong. Jika salah satu diisi, pasangannya wajib diisi.
                    </p>

                    <div class="mt-3 grid gap-4 md:grid-cols-2">
                        <x-form-field
                            label="Nama kontak darurat"
                            name="emergency_contact_name"
                            id="employee_emergency_contact_name"
                            :value="$values['emergency_contact_name']"
                            :error="$fieldError('emergency_contact_name')"
                            autocomplete="off"
                        />

                        <x-form-field
                            label="Telepon kontak darurat"
                            name="emergency_contact_phone"
                            id="employee_emergency_contact_phone"
                            type="tel"
                            :value="$values['emergency_contact_phone']"
                            :error="$fieldError('emergency_contact_phone')"
                            autocomplete="off"
                            placeholder="+62 …"
                        />
                    </div>
                </fieldset>
                @endif
            </section>

            <section class="card space-y-4" aria-labelledby="employee-employment-heading">
                <div>
                    <h2 id="employee-employment-heading" class="text-[1rem] font-semibold">Data kepegawaian</h2>
                    <p class="mt-1 text-[0.8125rem] text-[var(--text-secondary)]">
                        Nomor karyawan unik per tenant. Status terminated hanya melalui proses arsip.
                    </p>
                </div>

                <div class="grid gap-4 md:grid-cols-2">
                    <x-form-field
                        label="Nomor karyawan"
                        name="employee_number"
                        id="employee_number"
                        :value="$values['employee_number']"
                        :error="$fieldError('employee_number')"
                        :required="true"
                        :input-attributes="['maxlength' => 50, 'autocapitalize' => 'characters', 'autocomplete' => 'off']"
                        help="Huruf kapital, angka, titik, garis bawah, atau strip."
                    />

                    <x-form-field
                        label="Tanggal bergabung"
                        name="join_date"
                        id="employee_join_date"
                        type="date"
                        :value="$values['join_date']"
                        :error="$fieldError('join_date')"
                        :required="true"
                    />

                    <x-form-field
                        label="Status karyawan"
                        name="status"
                        id="employee_status"
                        type="select"
                        :value="$values['status']"
                        :error="$fieldError('status')"
                        :options="$statusMap"
                        :required="true"
                        help="Terminated hanya lewat arsip; bukan dari formulir ini."
                    />

                    <div class="field">
                        <p class="field-label">Tanggal berakhir</p>
                        <div class="card-inner px-3 py-2" id="employee_end_date" tabindex="-1">
                            <p class="text-[0.875rem] text-[var(--text-primary)]">
                                {{ $employee['end_date'] ? \Illuminate\Support\Carbon::parse($employee['end_date'])->format('d-m-Y') : '—' }}
                            </p>
                            <p class="text-[0.75rem] text-[var(--text-secondary)]">
                                Diisi otomatis saat arsip; hanya untuk karyawan terminated.
                            </p>
                        </div>
                        @if (! empty($errors['end_date']))
                            <div class="space-y-1" id="employee_end_date-error">
                                @foreach ((array) $errors['end_date'] as $message)
                                    <p class="field-error">
                                        <x-icon name="alert" :size="14" />
                                        <span>{{ $message }}</span>
                                    </p>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </div>

                <x-form-field
                    label="Alasan perubahan"
                    name="reason"
                    id="employee_reason"
                    type="textarea"
                    :value="$reasonValue"
                    :error="$fieldError('reason')"
                    :required="false"
                    :rows="2"
                    :input-attributes="['maxlength' => 200]"
                    :help="$statusChangeReasonRequired
                        ? 'Wajib diisi jika status berubah. Maksimal 200 karakter dan tercatat pada audit.'
                        : 'Opsional. Maksimal 200 karakter dan tercatat pada audit.'"
                />

                <div id="employee_version_note" class="rounded-[var(--radius-card-inner)] border border-[var(--border)] bg-[var(--surface-subtle)] px-4 py-3" tabindex="-1">
                    <p class="text-[0.8125rem] font-semibold text-[var(--text-primary)]">
                        Versi data: <span class="tabular">{{ $version }}</span>
                    </p>
                    <p class="mt-1 text-[0.75rem] text-[var(--text-secondary)]">
                        Formulir membawa versi ini untuk mencegah penimpaan. Jika data berubah di sesi lain, simpan akan
                        ditolak (409) dan Anda diminta memuat ulang.
                    </p>
                </div>
            </section>

            <section class="card space-y-3" aria-labelledby="employee-assignment-heading">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div>
                        <h2 id="employee-assignment-heading" class="text-[1rem] font-semibold">Assignment saat ini</h2>
                        <p class="mt-1 text-[0.8125rem] text-[var(--text-secondary)]">
                            Baca-saja. Perubahan memakai formulir transfer agar riwayat efektif tetap terjaga.
                        </p>
                    </div>
                    @if (! empty($can['assign']) && ! empty($employee['id']))
                        <a href="{{ route('employees.show', $employee['id']) }}#assignment" class="btn btn-secondary btn-sm">
                            <x-icon name="chevron-right" :size="15" />
                            Buat transfer
                        </a>
                    @endif
                </div>

                @if ($currentAssignment === null)
                    <x-empty-state
                        title="Belum ada assignment aktif"
                        description="Karyawan ini belum memiliki assignment efektif. Lengkapi lewat transfer; formulir ini tidak mengubah assignment."
                        icon="building"
                    />
                @else
                    <dl class="grid gap-4 sm:grid-cols-2">
                        @foreach ($assignmentFields as $field)
                            <div class="min-w-0">
                                <dt class="text-[0.75rem] font-semibold uppercase tracking-wide text-[var(--text-muted)]">
                                    {{ $field['label'] }}
                                </dt>
                                <dd class="mt-0.5 break-words text-[0.875rem] text-[var(--text-primary)]">
                                    {{ $field['value'] ?? '—' }}
                                </dd>
                            </div>
                        @endforeach
                        <div class="min-w-0">
                            <dt class="text-[0.75rem] font-semibold uppercase tracking-wide text-[var(--text-muted)]">
                                Berlaku sejak
                            </dt>
                            <dd class="mt-0.5 break-words text-[0.875rem] text-[var(--text-primary)]">
                                {{ $currentAssignment['effective_from'] ? \Illuminate\Support\Carbon::parse($currentAssignment['effective_from'])->format('d-m-Y') : '—' }}
                            </dd>
                        </div>
                    </dl>
                @endif
            </section>

            <section class="card space-y-3" aria-labelledby="employee-account-heading">
                <h2 id="employee-account-heading" class="text-[1rem] font-semibold">Akun & akses</h2>

                @if ($account === null)
                    <p class="text-[0.8125rem] text-[var(--text-secondary)]">
                        Karyawan ini belum memiliki akun login. Undangan/akun dikelola dari halaman detail.
                    </p>
                @else
                    <dl class="grid gap-4 sm:grid-cols-2">
                        <div class="min-w-0">
                            <dt class="text-[0.75rem] font-semibold uppercase tracking-wide text-[var(--text-muted)]">Email login</dt>
                            <dd class="mt-0.5 break-words text-[0.875rem] text-[var(--text-primary)]">{{ $account['login_email'] ?? '—' }}</dd>
                        </div>
                        <div class="min-w-0">
                            <dt class="text-[0.75rem] font-semibold uppercase tracking-wide text-[var(--text-muted)]">Status akun</dt>
                            <dd class="mt-0.5">
                                <x-status-badge
                                    :status="$account['status']['tone'] ?? 'neutral'"
                                    :label="$account['status']['label'] ?? 'Menunggu'"
                                />
                            </dd>
                        </div>
                    </dl>
                    <p class="text-[0.75rem] text-[var(--text-secondary)]">
                        Email login tidak diubah di halaman ini. Perubahan akun, undangan ulang, atau penonaktifan dikelola lewat menu akun (T06).
                    </p>
                @endif
            </section>

            <div class="flex flex-wrap items-center gap-2">
                <button
                    type="submit"
                    class="btn btn-primary"
                    data-busy-label="Menyimpan perubahan…"
                    @disabled(! $canSubmit)
                    @if (! $canSubmit) title="Anda tidak memiliki izin menyimpan perubahan." @endif
                >
                    <x-icon name="check" :size="16" />
                    Simpan perubahan
                </button>
                <a href="{{ $cancelHref }}" class="btn btn-ghost">Kembali</a>
            </div>
        </form>
    </div>
@endsection
