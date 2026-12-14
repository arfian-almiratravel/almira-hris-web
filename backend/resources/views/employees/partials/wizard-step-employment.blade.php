@php
    $refMap = function (string $key) use ($orgRefs): array {
        return collect($orgRefs[$key] ?? [])
            ->mapWithKeys(fn (array $ref) => [(string) $ref['id'] => (string) $ref['label']])
            ->all();
    };

    $statusMap = collect($statusOptions)
        ->mapWithKeys(fn (array $option) => [(string) $option['value'] => (string) $option['label']])
        ->all();

    $fieldError = fn (string $field) => $errors[$field] ?? null;
@endphp

<section class="space-y-4" aria-labelledby="wizard-employment-heading">
    <div>
        <h3 id="wizard-employment-heading" class="text-[1rem] font-semibold">Data kepegawaian</h3>
        <p class="mt-1 text-[0.8125rem] text-[var(--text-secondary)]">
            Nomor karyawan unik per tenant. Assignment awal dibuat bersama karyawan saat review disimpan.
        </p>
    </div>

    <div class="grid gap-4 md:grid-cols-2">
        <x-form-field
            label="Nomor karyawan"
            name="employee_number"
            :value="$old['employee_number'] ?? null"
            :error="$fieldError('employee_number')"
            :required="true"
            autocomplete="off"
            placeholder="Contoh: EMP-1042"
            help="Huruf besar, angka, titik, garis bawah, atau tanda hubung."
        />

        <x-form-field
            label="Tanggal bergabung"
            name="join_date"
            type="date"
            :value="$old['join_date'] ?? null"
            :error="$fieldError('join_date')"
            :required="true"
            help="Tanggal kerja pertama menurut timezone organisasi."
        />

        <x-form-field
            label="Status karyawan"
            name="status"
            type="select"
            :value="$old['status'] ?? 'active'"
            :error="$fieldError('status')"
            :options="$statusMap"
            :required="true"
            placeholder="Pilih status"
        />

        <x-form-field
            label="Tanggal efektif assignment"
            name="effective_from"
            type="date"
            :value="$old['effective_from'] ?? ($old['join_date'] ?? null)"
            :error="$fieldError('effective_from')"
            :required="true"
            help="Harus setelah atau sama dengan tanggal bergabung."
        />

        <x-form-field
            label="Unit organisasi"
            name="org_unit_id"
            type="select"
            :value="$old['org_unit_id'] ?? null"
            :error="$fieldError('org_unit_id')"
            :options="$refMap('org_units')"
            :required="true"
            placeholder="Pilih unit"
        />

        <x-form-field
            label="Jabatan"
            name="job_position_id"
            type="select"
            :value="$old['job_position_id'] ?? null"
            :error="$fieldError('job_position_id')"
            :options="$refMap('job_positions')"
            :required="true"
            placeholder="Pilih jabatan"
        />

        <x-form-field
            label="Job level"
            name="job_level_id"
            type="select"
            :value="$old['job_level_id'] ?? null"
            :error="$fieldError('job_level_id')"
            :options="$refMap('job_levels')"
            placeholder="Tidak diisi"
        />

        <x-form-field
            label="Grade"
            name="grade_id"
            type="select"
            :value="$old['grade_id'] ?? null"
            :error="$fieldError('grade_id')"
            :options="$refMap('grades')"
            placeholder="Tidak diisi"
        />

        <x-form-field
            label="Atasan langsung"
            name="manager_employee_id"
            type="select"
            :value="$old['manager_employee_id'] ?? null"
            :error="$fieldError('manager_employee_id')"
            :options="$refMap('managers')"
            placeholder="Tanpa atasan langsung"
            help="Opsional. Atasan harus aktif dan tidak boleh membentuk siklus."
        />

        <x-form-field
            label="Assignment berakhir"
            name="effective_to"
            type="date"
            :value="$old['effective_to'] ?? null"
            :error="$fieldError('effective_to')"
            help="Opsional. Harus setelah tanggal efektif."
        />
    </div>

    <p class="field-help flex items-start gap-1">
        <x-icon name="info" :size="14" />
        <span>Riwayat assignment sebelumnya tidak diubah dari wizard ini; perubahan berikutnya lewat transfer.</span>
    </p>
</section>
