@props([
    'request' => [],
    'policy' => [],
    'can' => [],
])

@php
    $request = is_array($request) ? $request : [];
    $policy = is_array($policy) ? $policy : [];
    $can = is_array($can) ? $can : [];
    $employee = $request['employee'] ?? [];
    $canViewReason = (bool) ($can['view_reason'] ?? true);

    $statusMap = [
        'draft' => ['tone' => 'neutral', 'label' => 'Draf'],
        'submitted' => ['tone' => 'warning', 'label' => 'Terkirim'],
        'awaiting_approval' => ['tone' => 'warning', 'label' => 'Menunggu persetujuan'],
        'approved' => ['tone' => 'success', 'label' => 'Disetujui'],
        'rejected' => ['tone' => 'danger', 'label' => 'Ditolak'],
        'cancelled' => ['tone' => 'neutral', 'label' => 'Dibatalkan'],
        'reversed' => ['tone' => 'warning', 'label' => 'Dibalik'],
    ];
    $status = $request['status'] ?? 'draft';
    $statusMeta = $statusMap[$status] ?? ['tone' => 'neutral', 'label' => ucfirst($status)];

    $durationLabels = [
        'full_day' => 'Sehari penuh',
        'half_day' => 'Setengah hari',
        'hour' => 'Per jam',
    ];
    $requestTypeLabels = [
        'leave' => 'Cuti',
        'sick' => 'Sakit',
        'other' => 'Lainnya',
    ];
    $formatDate = static function ($value): string {
        if (! $value) {
            return '—';
        }
        $timestamp = strtotime((string) $value);

        return $timestamp ? date('d-m-Y', $timestamp) : (string) $value;
    };
    $duration = $durationLabels[$request['duration_type'] ?? ''] ?? ($request['duration_type'] ?? '—');
    if (! empty($request['half_day_period'])) {
        $duration .= ' · ' . $request['half_day_period'];
    }
    if (! empty($request['start_time'])) {
        $duration .= ' · ' . $request['start_time'];
        if (! empty($request['end_time'])) {
            $duration .= '–' . $request['end_time'];
        }
    }
@endphp

<section class="card" aria-labelledby="leave-request-summary-heading" data-leave-summary>
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
            <h2 id="leave-request-summary-heading" class="text-[1rem] font-semibold">Ringkasan pengajuan</h2>
            <p class="mt-1 text-[0.8125rem] text-[var(--text-secondary)]">
                Data snapshot request; perubahan kebijakan setelah submit tidak mengubah pengajuan ini.
            </p>
        </div>
        <x-status-badge :status="$statusMeta['tone']" :label="$statusMeta['label']" />
    </div>

    <dl class="mt-4 grid gap-4 text-[0.8125rem] sm:grid-cols-2">
        <div>
            <dt class="text-[var(--text-secondary)]">Karyawan</dt>
            <dd class="mt-0.5 font-semibold">{{ $employee['name'] ?? '—' }}</dd>
            <dd class="text-[0.75rem] text-[var(--text-secondary)]">{{ $employee['employee_number'] ?? '—' }}</dd>
        </div>
        <div>
            <dt class="text-[var(--text-secondary)]">Kebijakan</dt>
            <dd class="mt-0.5 font-semibold">{{ $request['policy_name'] ?? ($policy['name'] ?? '—') }}</dd>
            <dd class="text-[0.75rem] text-[var(--text-secondary)]">
                {{ $policy['code'] ?? '—' }} · unit {{ $request['unit'] ?? ($policy['unit'] ?? 'day') }}
            </dd>
        </div>
        <div>
            <dt class="text-[var(--text-secondary)]">Periode cuti</dt>
            <dd class="mt-0.5 font-semibold tabular">{{ $formatDate($request['start_date'] ?? null) }}–{{ $formatDate($request['end_date'] ?? null) }}</dd>
        </div>
        <div>
            <dt class="text-[var(--text-secondary)]">Durasi</dt>
            <dd class="mt-0.5 font-semibold">{{ $duration }}</dd>
            <dd class="text-[0.75rem] text-[var(--text-secondary)]">
                <span class="tabular">{{ $request['quantity'] ?? '—' }}</span> {{ $request['unit'] ?? 'day' }}
            </dd>
        </div>
        <div>
            <dt class="text-[var(--text-secondary)]">Jenis pengajuan</dt>
            <dd class="mt-0.5 font-semibold">{{ $requestTypeLabels[$request['request_type'] ?? ''] ?? ($request['request_type'] ?? '—') }}</dd>
        </div>
        <div>
            <dt class="text-[var(--text-secondary)]">Versi</dt>
            <dd class="mt-0.5 font-semibold tabular" data-request-version>{{ $request['version'] ?? '—' }}</dd>
        </div>
        <div>
            <dt class="text-[var(--text-secondary)]">Dikirim</dt>
            <dd class="mt-0.5">{{ $request['submitted_at'] ?? '—' }}</dd>
        </div>
        <div>
            <dt class="text-[var(--text-secondary)]">Diputuskan</dt>
            <dd class="mt-0.5">{{ $request['decided_at'] ?? '—' }}</dd>
        </div>
        @if (! empty($request['cancelled_at']) || ! empty($request['cancellation_reason']))
            <div class="sm:col-span-2">
                <dt class="text-[var(--text-secondary)]">Pembatalan</dt>
                <dd class="mt-0.5">{{ $request['cancelled_at'] ?? '—' }}</dd>
                @if (! empty($request['cancellation_reason']))
                    <dd class="mt-1 rounded-[var(--radius-card-inner)] bg-[var(--surface-subtle)] px-3 py-2 text-[0.75rem] text-[var(--text-secondary)]">
                        {{ $request['cancellation_reason'] }}
                    </dd>
                @endif
            </div>
        @endif
    </dl>

    @if ($canViewReason)
        <div class="mt-4 border-t border-[var(--border)] pt-4">
            <h3 class="text-[0.8125rem] font-semibold">Alasan</h3>
            <p class="mt-1 whitespace-pre-line text-[0.8125rem] leading-relaxed text-[var(--text-secondary)]">{{ $request['reason'] ?? '—' }}</p>
        </div>
    @endif
</section>
