@php
    $master = $master ?? ['key' => '', 'label' => 'Master', 'can_manage' => false];
    $record = $record ?? null;
    $old = $old ?? [];
    $errors = $errors ?? [];
    $types = $types ?? [];
    $parentOptions = $parentOptions ?? [];
    $can = $can ?? [];
    $isEdit = is_array($record);
    $canManage = (bool) ($can['manage'] ?? ($master['can_manage'] ?? false));
    $archiveBlocked = $archiveBlocked ?? false;
    $formAction = $formAction ?? url('/organization/' . ($master['key'] ?? ''));
    $cancelHref = $cancelHref ?? url('/organization/' . ($master['key'] ?? ''));
    $masterKey = $master['key'] ?? '';

    $typeOptions = [];
    foreach ($types as $type) {
        if (isset($type['value'], $type['label'])) {
            $typeOptions[$type['value']] = $type['label'];
        }
    }

    $parentOptionMap = [];
    foreach ($parentOptions as $parent) {
        if (isset($parent['id'], $parent['label'])) {
            $parentOptionMap[$parent['id']] = $parent['label'] . (! empty($parent['type']) ? ' · ' . $parent['type'] : '');
        }
    }

    $recordType = is_array($record['type'] ?? null) ? ($record['type']['value'] ?? '') : ($record['type'] ?? '');
    $recordParent = is_array($record['parent'] ?? null) ? ($record['parent']['id'] ?? '') : ($record['parent'] ?? '');

    $values = [
        'code' => $old['code'] ?? ($record['code'] ?? ''),
        'name' => $old['name'] ?? ($record['name'] ?? ''),
        'type' => $old['type'] ?? $recordType,
        'parent_id' => $old['parent_id'] ?? $recordParent,
        'rank' => $old['rank'] ?? ($record['rank'] ?? ''),
        'effective_from' => $old['effective_from'] ?? ($record['effective_from'] ?? ''),
        'effective_to' => $old['effective_to'] ?? ($record['effective_to'] ?? ''),
    ];

    $fieldIdMap = [
        'code' => 'master_code',
        'name' => 'master_name',
        'type' => 'master_type',
        'parent_id' => 'master_parent_id',
        'rank' => 'master_rank',
        'effective_from' => 'master_effective_from',
        'effective_to' => 'master_effective_to',
    ];

    $usageCount = (int) ($record['usage_count'] ?? 0);
@endphp

<section class="card" aria-labelledby="master-form-heading">
    <div class="flex flex-wrap items-start justify-between gap-2">
        <div>
            <h2 id="master-form-heading" class="text-[1rem] font-semibold">
                {{ $isEdit ? 'Edit' : 'Tambah' }} {{ $master['label'] ?? 'master' }}
            </h2>
            <p class="mt-1 text-[0.8125rem] text-[var(--text-secondary)]">
                Kode unik per tenant. Validasi dan otorisasi diputuskan server; formulir tetap dapat dikirim tanpa JavaScript.
            </p>
        </div>
        @if ($isEdit)
            <span class="badge badge-neutral">
                <x-icon name="file" :size="14" />
                ID {{ $record['id'] ?? '—' }}
            </span>
        @endif
    </div>

    @if (! $canManage)
        <p class="mt-4 rounded-[var(--radius-card-inner)] border border-[var(--border)] bg-[var(--surface-subtle)] px-4 py-3 text-[0.8125rem] text-[var(--text-secondary)]">
            <x-icon name="shield" :size="15" class="inline align-[-2px]" />
            Formulir master hanya untuk Admin/HR. Halaman ini bersifat baca-saja.
        </p>
    @else
        <form
            id="master-form"
            method="post"
            action="{{ $formAction }}"
            class="mt-4 space-y-4"
            data-submit-guard
        >
            @csrf
            @if ($isEdit)
                @method('PATCH')
            @endif

            <x-form-error-summary
                id="master-form-errors"
                :errors="$errors"
                :field-id-map="$fieldIdMap"
                title="Periksa formulir master"
            />

            <div class="grid gap-4 sm:grid-cols-2">
                <x-form-field
                    label="Kode"
                    name="code"
                    id="master_code"
                    type="text"
                    :value="$values['code']"
                    :error="$errors['code'] ?? null"
                    :required="true"
                    help="Huruf kapital, angka, titik, garis bawah, atau strip. Maksimal 30."
                    :input-attributes="['maxlength' => 30, 'autocapitalize' => 'characters', 'autocomplete' => 'off']"
                />
                <x-form-field
                    label="Nama"
                    name="name"
                    id="master_name"
                    type="text"
                    :value="$values['name']"
                    :error="$errors['name'] ?? null"
                    :required="true"
                    :help="in_array($masterKey, ['job-levels', 'grades'], true) ? 'Maksimal 100 karakter.' : 'Maksimal 150 karakter.'"
                    :input-attributes="['maxlength' => in_array($masterKey, ['job-levels', 'grades'], true) ? 100 : 150]"
                />
            </div>

            @if ($masterKey === 'org-units')
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-form-field
                        label="Tipe unit"
                        name="type"
                        id="master_type"
                        type="select"
                        :value="$values['type']"
                        :options="$typeOptions"
                        :error="$errors['type'] ?? null"
                        :required="true"
                        placeholder="— Pilih tipe —"
                    />
                    <x-form-field
                        label="Induk (parent)"
                        name="parent_id"
                        id="master_parent_id"
                        type="select"
                        :value="$values['parent_id']"
                        :options="$parentOptionMap"
                        :error="$errors['parent_id'] ?? null"
                        placeholder="— Tanpa induk —"
                        help="Satu tenant; tidak boleh diri sendiri atau membentuk siklus."
                    />
                    <x-form-field
                        label="Efektif mulai"
                        name="effective_from"
                        id="master_effective_from"
                        type="date"
                        :value="$values['effective_from']"
                        :error="$errors['effective_from'] ?? null"
                        :required="true"
                    />
                    <x-form-field
                        label="Efektif sampai"
                        name="effective_to"
                        id="master_effective_to"
                        type="date"
                        :value="$values['effective_to']"
                        :error="$errors['effective_to'] ?? null"
                        help="Opsional; harus setelah tanggal mulai."
                    />
                </div>
            @endif

            @if ($masterKey === 'job-levels')
                <x-form-field
                    label="Peringkat (rank)"
                    name="rank"
                    id="master_rank"
                    type="number"
                    :value="$values['rank']"
                    :error="$errors['rank'] ?? null"
                    help="Integer 0–999. Rank bukan otorisasi."
                    :input-attributes="['min' => 0, 'max' => 999, 'step' => 1]"
                />
            @endif

            <div class="flex flex-wrap items-center gap-2 pt-1">
                <button type="submit" class="btn btn-primary" data-busy-label="Menyimpan master…">
                    <x-icon name="check" :size="16" />
                    Simpan master
                </button>
                <a href="{{ $cancelHref }}" class="btn btn-ghost">Batal</a>
            </div>
        </form>
    @endif

    @if ($isEdit && $canManage)
        <div class="mt-6 border-t border-[var(--border)] pt-5">
            <h3 class="text-[0.9375rem] font-semibold">Arsipkan master</h3>
            <p class="mt-1 text-[0.8125rem] text-[var(--text-secondary)]">
                Tidak ada penghapusan permanen. Arsip ditolak jika master masih dipakai assignment aktif, memiliki child aktif, atau menjadi parent.
            </p>

            @if ($archiveBlocked)
                <div class="mt-3">
                    <x-error-state
                        title="Arsip diblokir"
                        description="Master masih direferensikan oleh {{ $usageCount }} assignment aktif. Pindahkan referensi terlebih dahulu sebelum mengarsipkan."
                    />
                </div>
            @else
                <form
                    id="master-archive-form"
                    method="post"
                    action="{{ $formAction }}/archive"
                    class="mt-3 space-y-3"
                    data-submit-guard
                >
                    @csrf

                    <x-form-field
                        label="Alasan arsip"
                        name="archive_reason"
                        id="master_archive_reason"
                        type="textarea"
                        :value="''"
                        :error="$errors['archive_reason'] ?? null"
                        :required="true"
                        :rows="3"
                        help="Maksimal 200 karakter. Tercatat pada audit."
                        :input-attributes="['maxlength' => 200]"
                    />

                    <div class="field">
                        <label for="master_archive_confirm" class="flex items-start gap-2 text-[0.875rem] text-[var(--text-primary)]">
                            <input
                                id="master_archive_confirm"
                                name="archive_confirm"
                                type="checkbox"
                                value="1"
                                class="mt-0.5 h-5 w-5 flex-shrink-0 rounded-[6px] border border-[var(--border)]"
                                required
                                @if (! empty($errors['archive_confirm'])) aria-describedby="master_archive_confirm-error" aria-invalid="true" @endif
                            >
                            <span>Saya memahami master ini akan diarsipkan dan tidak dapat dipilih pada assignment baru.</span>
                        </label>
                        @if (! empty($errors['archive_confirm']))
                            <div class="space-y-1" id="master_archive_confirm-error">
                                @foreach ((array) $errors['archive_confirm'] as $message)
                                    <p class="field-error">
                                        <x-icon name="alert" :size="14" />
                                        <span>{{ $message }}</span>
                                    </p>
                                @endforeach
                            </div>
                        @endif
                    </div>

                    <button type="submit" class="btn btn-danger" data-busy-label="Mengarsipkan…">
                        <x-icon name="alert" :size="16" />
                        Arsipkan master
                    </button>
                </form>
            @endif
        </div>
    @endif
</section>
