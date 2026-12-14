@php
    $can = $can ?? [];
    $employee = $employee ?? [];
    $status = $employee['status'] ?? ['value' => 'neutral', 'label' => 'Tidak diketahui', 'tone' => 'neutral'];
    $statusTone = in_array($status['tone'] ?? 'neutral', ['success', 'danger', 'warning', 'neutral', 'accent'], true)
        ? $status['tone']
        : 'neutral';
    $employeeId = $employee['id'] ?? '';
    $date = function ($value) {
        return $value ? \Illuminate\Support\Carbon::parse($value)->format('d-m-Y') : null;
    };
    $joinDate = $date($employee['join_date'] ?? null);
    $endDate = $date($employee['end_date'] ?? null);
    $updatedAt = ! empty($employee['updated_at'])
        ? \Illuminate\Support\Carbon::parse($employee['updated_at'])->format('d-m-Y H:i')
        : null;
@endphp

<header class="card" aria-labelledby="employee-detail-heading">
    <div class="flex flex-col gap-4 md:flex-row md:items-start md:justify-between">
        <div class="min-w-0">
            <p class="eyebrow">Detail karyawan</p>
            <div class="mt-1 flex flex-wrap items-center gap-2">
                <h1 id="employee-detail-heading" class="text-[1.5rem] font-semibold leading-tight tracking-tight md:text-[1.625rem]">
                    {{ $employee['full_name'] ?? 'Karyawan' }}
                </h1>
                <x-status-badge :status="$statusTone" :label="$status['label'] ?? 'Tidak diketahui'" />
                @if (! empty($employee['version']))
                    <span class="badge badge-neutral" title="Versi data untuk penguncian optimistis">
                        <x-icon name="shield" :size="14" />
                        Versi {{ $employee['version'] }}
                    </span>
                @endif
            </div>
            <p class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-[0.8125rem] text-[var(--text-secondary)]">
                <span class="font-semibold text-[var(--text-primary)]">{{ $employee['employee_number'] ?? '—' }}</span>
                @if ($joinDate)
                    <span aria-hidden="true">·</span>
                    <span>Bergabung {{ $joinDate }}</span>
                @endif
                @if ($endDate)
                    <span aria-hidden="true">·</span>
                    <span>Berakhir {{ $endDate }}</span>
                @endif
            </p>
            @if ($updatedAt)
                <p class="mt-1 text-[0.75rem] text-[var(--text-muted)]">Terakhir diperbarui {{ $updatedAt }} (waktu tenant)</p>
            @endif
        </div>

        <div class="flex flex-wrap items-start gap-2">
            @if ($can['update'] ?? false)
                <a href="{{ url('/employees/' . $employeeId . '/edit') }}" class="btn btn-secondary btn-sm">
                    <x-icon name="file" :size="16" />
                    Edit data
                </a>
            @endif
            @if ($can['assign'] ?? false)
                <a href="#assignment-card" class="btn btn-ghost btn-sm">
                    <x-icon name="queue" :size="16" />
                    Assignment
                </a>
            @endif
            @if ($can['invite'] ?? false)
                <a href="#invite-card" class="btn btn-ghost btn-sm">
                    <x-icon name="user" :size="16" />
                    Undangan
                </a>
            @endif
            @if ($can['archive'] ?? false)
                <a href="#archive-card" class="btn btn-danger-ghost btn-sm">
                    <x-icon name="alert" :size="16" />
                    Arsipkan
                </a>
            @endif
            @if (! ($can['update'] ?? false) && ! ($can['archive'] ?? false))
                <span class="badge badge-neutral" title="Aksi dibatasi oleh peran/status">
                    <x-icon name="shield" :size="14" />
                    Mode lihat
                </span>
            @endif
        </div>
    </div>
</header>
