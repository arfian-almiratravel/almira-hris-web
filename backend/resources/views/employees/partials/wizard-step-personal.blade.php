@php
    $optionMap = function (string $key) use ($optionSets): array {
        return collect($optionSets[$key] ?? [])
            ->mapWithKeys(fn (array $option) => [(string) $option['value'] => (string) $option['label']])
            ->all();
    };

    $fieldError = fn (string $field) => $errors[$field] ?? null;
@endphp

<section class="space-y-4" aria-labelledby="wizard-personal-heading">
    <div>
        <h3 id="wizard-personal-heading" class="text-[1rem] font-semibold">Data pribadi</h3>
        <p class="mt-1 text-[0.8125rem] text-[var(--text-secondary)]">
            Nama dan tanggal lahir wajib diisi. Data bertanda opsional dapat dilengkapi kemudian oleh HR.
        </p>
    </div>

    <div class="grid gap-4 md:grid-cols-2">
        <x-form-field
            label="Nama lengkap"
            name="full_name"
            :value="$old['full_name'] ?? null"
            :error="$fieldError('full_name')"
            :required="true"
            autocomplete="name"
            placeholder="Sesuai dokumen resmi"
        />

        <x-form-field
            label="Tanggal lahir"
            name="birth_date"
            type="date"
            :value="$old['birth_date'] ?? null"
            :error="$fieldError('birth_date')"
            :required="true"
            help="Tidak boleh di masa depan. Tanggal mengikuti timezone organisasi."
        />

        <x-form-field
            label="Tempat lahir"
            name="birth_place"
            :value="$old['birth_place'] ?? null"
            :error="$fieldError('birth_place')"
            placeholder="Kota/kabupaten"
        />

        <x-form-field
            label="Jenis kelamin"
            name="gender"
            type="select"
            :value="$old['gender'] ?? null"
            :error="$fieldError('gender')"
            :options="$optionMap('gender')"
            placeholder="Tidak diisi"
        />

        <x-form-field
            label="Status perkawinan"
            name="marital_status"
            type="select"
            :value="$old['marital_status'] ?? null"
            :error="$fieldError('marital_status')"
            :options="$optionMap('marital_status')"
            placeholder="Tidak diisi"
            help="Opsional — kategori final menunggu keputusan HR."
        />

        <x-form-field
            label="Agama"
            name="religion"
            type="select"
            :value="$old['religion'] ?? null"
            :error="$fieldError('religion')"
            :options="$optionMap('religion')"
            placeholder="Tidak diisi"
            help="Opsional — kategori final menunggu keputusan HR."
        />

        <x-form-field
            label="NIK"
            name="nik"
            :value="$old['nik'] ?? null"
            :error="$fieldError('nik')"
            :input-attributes="['inputmode' => 'numeric']"
            help="Hanya terlihat oleh Admin/HR. Tidak ditampilkan di direktori."
        />

        <x-form-field
            label="NPWP"
            name="npwp"
            :value="$old['npwp'] ?? null"
            :error="$fieldError('npwp')"
            :input-attributes="['inputmode' => 'numeric']"
            help="Hanya terlihat oleh Admin/HR."
        />

        <x-form-field
            label="Nomor telepon"
            name="phone"
            type="tel"
            :value="$old['phone'] ?? null"
            :error="$fieldError('phone')"
            autocomplete="tel"
            placeholder="+62 …"
        />

        <x-form-field
            label="Email pribadi"
            name="personal_email"
            type="email"
            :value="$old['personal_email'] ?? null"
            :error="$fieldError('personal_email')"
            autocomplete="email"
            help="Kontak pribadi, bukan email untuk login."
        />

        <div class="md:col-span-2">
            <x-form-field
                label="Alamat"
                name="address"
                type="textarea"
                :value="$old['address'] ?? null"
                :error="$fieldError('address')"
                :rows="3"
                autocomplete="street-address"
            />
        </div>
    </div>

    <fieldset class="card-inner p-4">
        <legend class="px-1 text-[0.875rem] font-semibold">Kontak darurat</legend>
        <p class="mt-1 text-[0.8125rem] text-[var(--text-secondary)]">
            Isi keduanya atau biarkan kosong. Jika salah satu diisi, pasangannya wajib diisi.
        </p>

        <div class="mt-3 grid gap-4 md:grid-cols-2">
            <x-form-field
                label="Nama kontak darurat"
                name="emergency_contact_name"
                :value="$old['emergency_contact_name'] ?? null"
                :error="$fieldError('emergency_contact_name')"
                autocomplete="off"
            />

            <x-form-field
                label="Telepon kontak darurat"
                name="emergency_contact_phone"
                type="tel"
                :value="$old['emergency_contact_phone'] ?? null"
                :error="$fieldError('emergency_contact_phone')"
                autocomplete="off"
                placeholder="+62 …"
            />
        </div>
    </fieldset>
</section>
