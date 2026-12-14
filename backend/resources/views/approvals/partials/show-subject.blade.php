@php
    $subject = $subject ?? [];
    $can = $can ?? [];
    $employee = $subject['employee'] ?? [];
    $period = $subject['period'] ?? null;
    $quantity = $subject['quantity'] ?? null;
    $unit = $subject['unit'] ?? null;
    $typeLabel = ($subject['type'] ?? '') === 'attendance_correction' ? 'Koreksi absensi' : 'Cuti';
    $periodLabel = '—';
    if (is_array($period)) {
        $periodLabel = ($period['start_date'] ?? '—').' – '.($period['end_date'] ?? '—');
    }
@endphp

<section class="card" aria-labelledby="approval-subject-heading">
    <div class="flex flex-wrap items-start justify-between gap-2">
        <div>
            <h2 id="approval-subject-heading" class="text-[1rem] font-semibold">Ringkasan pengajuan</h2>
            <p class="mt-1 text-[0.8125rem] text-[var(--text-secondary)]">
                Ringkasan aman tanpa data pribadi sensitif atau isi berkas.
            </p>
        </div>
        @include('approvals.partials.status-badge', ['status' => $subject['status'] ?? 'pending'])
    </div>

    <dl class="mt-4 grid gap-4 sm:grid-cols-2">
        <div class="min-w-0">
            <dt class="text-[0.75rem] font-semibold uppercase tracking-wide text-[var(--text-muted)]">Tipe</dt>
            <dd class="mt-0.5 text-[0.875rem] text-[var(--text-primary)]">{{ $typeLabel }}</dd>
        </div>
        <div class="min-w-0">
            <dt class="text-[0.75rem] font-semibold uppercase tracking-wide text-[var(--text-muted)]">Karyawan</dt>
            <dd class="mt-0.5 text-[0.875rem] text-[var(--text-primary)]">
                {{ $employee['name'] ?? '—' }}
                <span class="text-[0.75rem] text-[var(--text-secondary)]">· {{ $employee['employee_number'] ?? '—' }}</span>
            </dd>
        </div>
        <div class="min-w-0">
            <dt class="text-[0.75rem] font-semibold uppercase tracking-wide text-[var(--text-muted)]">Periode</dt>
            <dd class="mt-0.5 text-[0.875rem] text-[var(--text-primary)]">{{ $periodLabel }}</dd>
        </div>
        <div class="min-w-0">
            <dt class="text-[0.75rem] font-semibold uppercase tracking-wide text-[var(--text-muted)]">Jumlah</dt>
            <dd class="mt-0.5 text-[0.875rem] text-[var(--text-primary)] tabular">
                @if ($quantity !== null)
                    {{ $quantity }} {{ $unit === 'day' ? 'hari' : ($unit ?? '') }}
                @else
                    <span class="text-[var(--text-muted)]">—</span>
                @endif
            </dd>
        </div>
    </dl>

    <div class="mt-4 rounded-[var(--radius-card-inner)] border border-[var(--border)] bg-[var(--surface-subtle)] px-4 py-3">
        <p class="text-[0.75rem] font-semibold uppercase tracking-wide text-[var(--text-muted)]">Ringkasan</p>
        <p class="mt-1 text-[0.875rem] text-[var(--text-primary)]">{{ $subject['summary'] ?? '—' }}</p>
    </div>

    <div class="mt-4 flex flex-wrap items-center gap-3">
        @if (($can['view_subject'] ?? false) && ! empty($subject['detail_url']))
            <a href="{{ $subject['detail_url'] }}" class="btn btn-secondary btn-sm">
                <x-icon name="file" :size="16" />
                Lihat pengajuan
            </a>
        @else
            <span class="badge badge-neutral">
                <x-icon name="shield" :size="14" />
                Detail pengajuan tidak tersedia untuk peran ini
            </span>
        @endif
        <span class="text-[0.75rem] text-[var(--text-secondary)]">
            Tautan detail mengikuti izin Policy fitur asal.
        </span>
    </div>
</section>
