@php
    $approval = $approval ?? [];
    $subject = $subject ?? [];
    $feature = $approval['feature'] ?? 'leave';
    $featureLabel = $feature === 'attendance_correction' ? 'Koreksi absensi' : 'Cuti';
    $resolvedFromMap = [
        'manager' => 'Atasan langsung',
        'hr' => 'HR (fallback)',
        'admin' => 'Admin (fallback)',
    ];
    $resolvedFrom = $resolvedFromMap[$approval['resolved_from'] ?? ''] ?? '—';
    $requester = $approval['requester'] ?? [];
    $resolvedApprover = $approval['resolved_approver'] ?? [];
@endphp

<header class="card" aria-labelledby="approval-detail-heading">
    <div class="flex flex-col gap-4 md:flex-row md:items-start md:justify-between">
        <div class="min-w-0">
            <p class="eyebrow">Detail approval</p>
            <div class="mt-1 flex flex-wrap items-center gap-2">
                <h1 id="approval-detail-heading" class="text-[1.5rem] font-semibold leading-tight tracking-tight md:text-[1.625rem]">
                    {{ $subject['label'] ?? 'Pengajuan' }}
                </h1>
                @include('approvals.partials.status-badge', ['status' => $approval['status'] ?? 'pending'])
                <span class="badge badge-neutral" title="Versi instance untuk penguncian optimistis">
                    <x-icon name="shield" :size="14" />
                    Versi {{ $approval['version'] ?? '—' }}
                </span>
                @if (! empty($approval['is_self_approval']))
                    <span class="badge badge-danger">
                        <x-icon name="alert" :size="14" />
                        Self-approval ditolak
                    </span>
                @endif
            </div>
            <p class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-[0.8125rem] text-[var(--text-secondary)]">
                <span class="font-semibold text-[var(--text-primary)]">{{ $requester['name'] ?? '—' }}</span>
                <span aria-hidden="true">·</span>
                <span>{{ $requester['employee_number'] ?? '—' }}</span>
                <span aria-hidden="true">·</span>
                <span>{{ $featureLabel }}</span>
            </p>
            <p class="mt-1 text-[0.75rem] text-[var(--text-muted)]">
                Diajukan {{ $approval['submitted_at'] ?? '—' }} · Langkah {{ $approval['step_sequence'] ?? 1 }} ·
                Approver: {{ $resolvedApprover['name'] ?? '—' }} ({{ $resolvedFrom }})
            </p>
        </div>

        <div class="flex flex-wrap items-start gap-2">
            <a href="{{ $listUrl ?? url('/approvals') }}" class="btn btn-secondary btn-sm">
                <x-icon name="chevron-left" :size="16" />
                Kembali ke daftar
            </a>
        </div>
    </div>
</header>
