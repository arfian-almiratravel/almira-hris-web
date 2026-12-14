@php
    $employee = $employee ?? null;
    $hasPrivate = is_array($employee) && array_key_exists('private', $employee);
    $private = $hasPrivate ? ($employee['private'] ?? []) : [];
    $date = function ($value) {
        return $value ? \Illuminate\Support\Carbon::parse($value)->format('d-m-Y') : null;
    };
    $text = function ($value) {
        return ($value === null || $value === '') ? null : $value;
    };

    $nik = $private['nik'] ?? null;
    $npwp = $private['npwp'] ?? null;
    $hasMasked = ($nik['masked'] ?? false) || ($npwp['masked'] ?? false);

    $rows = [
        ['label' => 'Tanggal lahir', 'value' => $date($private['birth_date'] ?? null)],
        ['label' => 'Tempat lahir', 'value' => $text($private['birth_place'] ?? null)],
        ['label' => 'Jenis kelamin', 'value' => $text($private['gender']['label'] ?? null)],
        ['label' => 'Status perkawinan', 'value' => $text($private['marital_status']['label'] ?? null)],
        ['label' => 'Agama', 'value' => $text($private['religion']['label'] ?? null)],
        ['label' => 'Telepon', 'value' => $text($private['phone'] ?? null)],
        ['label' => 'Email pribadi', 'value' => $text($private['email'] ?? null)],
    ];
@endphp

@if ($hasPrivate)
    <section class="card" aria-labelledby="private-heading">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 id="private-heading" class="text-[1rem] font-semibold">Data pribadi</h2>
                <p class="mt-1 text-[0.8125rem] text-[var(--text-secondary)]">
                    Field privat. Tidak semua peran berhak melihat bagian ini.
                </p>
            </div>
            @if ($hasMasked)
                <span class="badge badge-neutral">
                    <x-icon name="shield" :size="14" />
                    NIK/NPWP disamarkan
                </span>
            @else
                <span class="badge badge-neutral">
                    <x-icon name="shield" :size="14" />
                    Akses penuh
                </span>
            @endif
        </div>

        <dl class="mt-4 grid gap-4 sm:grid-cols-2">
            @foreach ($rows as $row)
                <div class="min-w-0">
                    <dt class="text-[0.75rem] font-semibold uppercase tracking-wide text-[var(--text-muted)]">
                        {{ $row['label'] }}
                    </dt>
                    <dd class="mt-0.5 break-words text-[0.875rem] text-[var(--text-primary)]">
                        @if ($row['value'] === null)
                            <span class="text-[var(--text-muted)]" aria-label="Tidak ada data">—</span>
                        @else
                            {{ $row['value'] }}
                        @endif
                    </dd>
                </div>
            @endforeach

            <div class="min-w-0">
                <dt class="text-[0.75rem] font-semibold uppercase tracking-wide text-[var(--text-muted)]">NIK</dt>
                <dd class="mt-0.5 flex flex-wrap items-center gap-2 text-[0.875rem] text-[var(--text-primary)]">
                    @if ($nik && ($nik['value'] ?? null) !== null)
                        <span class="tabular">{{ $nik['value'] }}</span>
                        @if ($nik['masked'] ?? false)
                            <span class="badge badge-warning">
                                <x-icon name="shield" :size="13" />
                                Hanya 4 digit terakhir
                            </span>
                        @endif
                    @else
                        <span class="text-[var(--text-muted)]" aria-label="Tidak ada data">—</span>
                    @endif
                </dd>
            </div>

            <div class="min-w-0">
                <dt class="text-[0.75rem] font-semibold uppercase tracking-wide text-[var(--text-muted)]">NPWP</dt>
                <dd class="mt-0.5 flex flex-wrap items-center gap-2 text-[0.875rem] text-[var(--text-primary)]">
                    @if ($npwp && ($npwp['value'] ?? null) !== null)
                        <span class="tabular">{{ $npwp['value'] }}</span>
                        @if ($npwp['masked'] ?? false)
                            <span class="badge badge-warning">
                                <x-icon name="shield" :size="13" />
                                Hanya 4 digit terakhir
                            </span>
                        @endif
                    @else
                        <span class="text-[var(--text-muted)]" aria-label="Tidak ada data">—</span>
                    @endif
                </dd>
            </div>

            <div class="min-w-0 sm:col-span-2">
                <dt class="text-[0.75rem] font-semibold uppercase tracking-wide text-[var(--text-muted)]">Alamat</dt>
                <dd class="mt-0.5 whitespace-pre-line break-words text-[0.875rem] text-[var(--text-primary)]">
                    @if (($private['address'] ?? null) !== null && ($private['address'] ?? '') !== '')
                        {{ $private['address'] }}
                    @else
                        <span class="text-[var(--text-muted)]" aria-label="Tidak ada data">—</span>
                    @endif
                </dd>
            </div>

            <div class="min-w-0 sm:col-span-2">
                <dt class="text-[0.75rem] font-semibold uppercase tracking-wide text-[var(--text-muted)]">Kontak darurat</dt>
                <dd class="mt-0.5 break-words text-[0.875rem] text-[var(--text-primary)]">
                    @php
                        $emergencyName = $private['emergency_contact']['name'] ?? null;
                        $emergencyPhone = $private['emergency_contact']['phone'] ?? null;
                    @endphp
                    @if ($emergencyName || $emergencyPhone)
                        <span class="font-medium">{{ $emergencyName ?: 'Tanpa nama' }}</span>
                        @if ($emergencyPhone)
                            <span aria-hidden="true">·</span>
                            <span class="tabular">{{ $emergencyPhone }}</span>
                        @endif
                    @else
                        <span class="text-[var(--text-muted)]" aria-label="Tidak ada data">—</span>
                    @endif
                </dd>
            </div>
        </dl>
    </section>
@endif
