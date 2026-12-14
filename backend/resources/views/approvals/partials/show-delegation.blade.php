@php
    $delegation = $delegation ?? null;
    $delegationStatusMap = [
        'active' => ['tone' => 'success', 'label' => 'Aktif'],
        'expired' => ['tone' => 'danger', 'label' => 'Berakhir'],
        'revoked' => ['tone' => 'neutral', 'label' => 'Dicabut'],
    ];
@endphp

@if (is_array($delegation))
    @php
        $meta = $delegationStatusMap[$delegation['status'] ?? ''] ?? ['tone' => 'neutral', 'label' => 'Tidak diketahui'];
    @endphp
    <section class="card" aria-labelledby="approval-delegation-heading">
        <div class="flex flex-wrap items-start justify-between gap-2">
            <div>
                <h2 id="approval-delegation-heading" class="text-[1rem] font-semibold">Delegasi</h2>
                <p class="mt-1 text-[0.8125rem] text-[var(--text-secondary)]">
                    Keputusan delegate dicatat atas nama approver asal.
                </p>
            </div>
            <x-status-badge :status="$meta['tone']" :label="$meta['label']" />
        </div>

        <dl class="mt-4 grid gap-3">
            <div class="min-w-0">
                <dt class="text-[0.75rem] font-semibold uppercase tracking-wide text-[var(--text-muted)]">Delegate</dt>
                <dd class="mt-0.5 text-[0.875rem] text-[var(--text-primary)]">{{ $delegation['actor'] ?? '—' }}</dd>
            </div>
            <div class="min-w-0">
                <dt class="text-[0.75rem] font-semibold uppercase tracking-wide text-[var(--text-muted)]">Bertindak atas nama</dt>
                <dd class="mt-0.5 text-[0.875rem] text-[var(--text-primary)]">{{ $delegation['acted_for'] ?? '—' }}</dd>
            </div>
            <div class="min-w-0">
                <dt class="text-[0.75rem] font-semibold uppercase tracking-wide text-[var(--text-muted)]">Jendela delegasi</dt>
                <dd class="mt-0.5 text-[0.875rem] text-[var(--text-primary)]">
                    {{ $delegation['starts_at'] ?? '—' }} – {{ $delegation['ends_at'] ?? '—' }}
                </dd>
            </div>
        </dl>
    </section>
@endif
