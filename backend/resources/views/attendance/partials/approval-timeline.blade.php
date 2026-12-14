@props([
    'steps' => [],
    'title' => 'Riwayat approval',
    'scopeNote' => 'Detail ini hanya terlihat oleh pemohon, atasan terkait, dan HR/Admin.',
    'id' => 'attendance-timeline',
])

@php
    $timeline = is_array($steps) ? $steps : [];

    // Feature-scoped T13 map. The shared T09 ApprovalTimeline has no
    // `cancelled` decision, so T13 keeps the same visual language here without
    // changing the shared component.
    $decisionMeta = [
        'approved' => ['status' => 'success', 'label' => 'Disetujui', 'icon' => 'check'],
        'rejected' => ['status' => 'danger', 'label' => 'Ditolak', 'icon' => 'x-circle'],
        'pending' => ['status' => 'warning', 'label' => 'Menunggu', 'icon' => 'clock'],
        'cancelled' => ['status' => 'neutral', 'label' => 'Dibatalkan', 'icon' => 'x-circle'],
        'waiting' => ['status' => 'neutral', 'label' => 'Belum dimulai', 'icon' => 'dot'],
    ];

    $actorLabel = static function ($actor): string {
        if (is_array($actor)) {
            return (string) ($actor['name'] ?? $actor['actor'] ?? 'Sistem');
        }

        return $actor ? (string) $actor : 'Sistem';
    };

    $delegatedLabel = static function ($step) use ($actorLabel): ?string {
        $delegated = $step['delegatedFrom'] ?? $step['acted_for'] ?? null;

        if (is_array($delegated)) {
            return (string) ($delegated['name'] ?? $delegated['actor'] ?? '');
        }

        return $delegated ? (string) $delegated : null;
    };
@endphp

<section
    class="card"
    id="{{ $id }}"
    aria-labelledby="{{ $id }}-heading"
    data-attendance-timeline
>
    <h2 id="{{ $id }}-heading" class="text-[1rem] font-semibold">{{ $title }}</h2>

    @if (count($timeline) === 0)
        <p class="mt-3 text-[0.8125rem] text-[var(--text-secondary)]">Belum ada langkah persetujuan.</p>
    @else
        <ol class="timeline mt-4" aria-label="Langkah persetujuan koreksi absensi">
            @foreach ($timeline as $step)
                @php
                    $decision = $step['decision'] ?? 'waiting';
                    $meta = $decisionMeta[$decision] ?? $decisionMeta['waiting'];
                    $actor = $actorLabel($step['actor'] ?? null);
                    $delegated = $delegatedLabel($step);
                    $time = $step['decided_at'] ?? ($step['time'] ?? null);
                @endphp
                <li class="timeline-item" @if (! empty($step['current'])) data-current="true" @endif>
                    <span class="timeline-marker" data-state="{{ $decision }}" aria-hidden="true">
                        <x-icon :name="$meta['icon']" :size="13" />
                    </span>
                    <div class="timeline-body">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="timeline-actor">
                                {{ $actor }}@if ($delegated) <span class="font-normal">atas nama {{ $delegated }}</span>@endif
                            </span>
                            @if (! empty($step['role']))
                                <span class="timeline-meta">{{ $step['role'] }}</span>
                            @endif
                            <x-status-badge :status="$meta['status']" :label="$meta['label']" />
                            @if (! empty($step['current']))
                                <span class="badge badge-warning">
                                    <x-icon name="clock" :size="14" />
                                    Langkah saat ini
                                </span>
                            @endif
                        </div>
                        <p class="timeline-meta mt-0.5">
                            {{ $step['title'] ?? 'Langkah persetujuan' }}
                            @if ($time) · <span class="tabular">{{ $time }}</span> @else · <span aria-label="belum ada waktu">—</span> @endif
                        </p>
                        @if ($delegated)
                            <p class="timeline-meta mt-0.5 flex items-center gap-1">
                                <x-icon name="user" :size="13" />
                                Tindakan delegasi untuk {{ $delegated }}.
                            </p>
                        @endif
                        @if (! empty($step['reason']))
                            <p class="timeline-reason">{{ $step['reason'] }}</p>
                        @endif
                    </div>
                </li>
            @endforeach
        </ol>
    @endif

    @if ($scopeNote)
        <p class="field-help mt-4 flex items-start gap-1">
            <x-icon name="shield" :size="14" />
            <span>{{ $scopeNote }}</span>
        </p>
    @endif
</section>
