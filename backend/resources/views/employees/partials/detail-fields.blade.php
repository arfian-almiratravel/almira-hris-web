@php
    $employee = $employee ?? [];
    $status = $employee['status'] ?? ['value' => 'neutral', 'label' => 'Tidak diketahui', 'tone' => 'neutral'];
    $date = function ($value) {
        return $value ? \Illuminate\Support\Carbon::parse($value)->format('d-m-Y') : null;
    };

    $fields = [
        ['label' => 'Nomor karyawan', 'value' => $employee['employee_number'] ?? null, 'mono' => true],
        ['label' => 'Tanggal bergabung', 'value' => $date($employee['join_date'] ?? null)],
        ['label' => 'Tanggal berakhir', 'value' => $date($employee['end_date'] ?? null)],
        ['label' => 'Unit organisasi', 'value' => $employee['org_unit']['name'] ?? null],
        ['label' => 'Jabatan', 'value' => $employee['job_position']['name'] ?? null],
        ['label' => 'Job level', 'value' => $employee['job_level']['name'] ?? null],
        ['label' => 'Grade', 'value' => $employee['grade']['name'] ?? null],
        ['label' => 'Atasan langsung', 'value' => $employee['manager']['name'] ?? null],
    ];
@endphp

<section class="card" aria-labelledby="employment-heading">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div>
            <h2 id="employment-heading" class="text-[1rem] font-semibold">Data kepegawaian</h2>
            <p class="mt-1 text-[0.8125rem] text-[var(--text-secondary)]">
                Data kerja saat ini. Perubahan riwayat hanya melalui transfer assignment.
            </p>
        </div>
        <x-status-badge
            :status="$status['tone'] ?? 'neutral'"
            :label="$status['label'] ?? 'Tidak diketahui'"
        />
    </div>

    <dl class="mt-4 grid gap-4 sm:grid-cols-2">
        @foreach ($fields as $field)
            <div class="min-w-0">
                <dt class="text-[0.75rem] font-semibold uppercase tracking-wide text-[var(--text-muted)]">
                    {{ $field['label'] }}
                </dt>
                <dd class="mt-0.5 break-words text-[0.875rem] text-[var(--text-primary)] {{ ($field['mono'] ?? false) ? 'tabular' : '' }}">
                    @if ($field['value'] === null || $field['value'] === '')
                        <span class="text-[var(--text-muted)]" aria-label="Tidak ada data">—</span>
                    @else
                        {{ $field['value'] }}
                    @endif
                </dd>
            </div>
        @endforeach
    </dl>
</section>
