@php
    $summary = $summary ?? [];
    $metrics = $metrics ?? [];
    $loading = (bool) ($loading ?? false);
    $id = $id ?? 't15-report-summary';
    $title = $title ?? 'Ringkasan';
    $periodLabel = $summary['period_label'] ?? null;
    $meta = $meta ?? null;
@endphp

<section aria-labelledby="{{ $id }}-heading" data-t15-summary>
    <div class="flex flex-wrap items-end justify-between gap-2">
        <h2 id="{{ $id }}-heading" class="text-[0.9375rem] font-semibold">{{ $title }}</h2>
        <p class="text-[0.75rem] text-[var(--text-secondary)]">
            @if ($periodLabel)
                <span>{{ $periodLabel }}</span>
            @endif
            @if ($meta)
                <span aria-hidden="true"> · </span>
                <span>{{ $meta }}</span>
            @endif
        </p>
    </div>

    <div class="t15-kpi-grid mt-3" @if ($loading) aria-busy="true" @endif>
        @foreach ($metrics as $metric)
            <div class="card p-4" data-kpi="{{ $metric['key'] }}">
                <p class="text-[0.75rem] font-medium text-[var(--text-secondary)]">{{ $metric['label'] }}</p>
                @if ($loading)
                    <span class="skeleton mt-2 block h-6 w-12" aria-hidden="true"></span>
                @else
                    <p
                        class="t15-kpi-value mt-1 text-[1.5rem] text-[var(--text-primary)] tabular"
                        data-kpi-value="{{ $summary[$metric['key']] ?? 0 }}"
                    >
                        {{ $summary[$metric['key']] ?? 0 }}
                    </p>
                @endif
                @if (! empty($metric['unit']))
                    <p class="mt-0.5 text-[0.6875rem] text-[var(--text-muted)]">{{ $metric['unit'] }}</p>
                @endif
            </div>
        @endforeach
    </div>

    @if ($loading)
        <p class="sr-only" role="status" aria-live="polite">Memuat ringkasan laporan.</p>
    @endif

    <p class="mt-2 text-[0.75rem] text-[var(--text-secondary)]" data-t15-summary-source>
        Angka ringkasan berasal dari server. UI hanya menampilkan nilai; tidak menghitung ulang saldo atau kehadiran.
    </p>
</section>
