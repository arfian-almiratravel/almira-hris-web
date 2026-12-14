@props([
    'timeline' => [],
    'title' => 'Riwayat persetujuan',
    'scopeNote' => 'Timeline hanya terlihat oleh pemohon, approver terkait, dan HR/Admin sesuai izin.',
    'id' => 'leave-timeline',
])

@php
    $decisionMeta = [
        'approved' => ['status' => 'success', 'label' => 'Disetujui', 'icon' => 'check'],
        'rejected' => ['status' => 'danger', 'label' => 'Ditolak', 'icon' => 'close'],
        'pending' => ['status' => 'warning', 'label' => 'Menunggu', 'icon' => 'clock'],
        'cancelled' => ['status' => 'neutral', 'label' => 'Dibatalkan', 'icon' => 'dot'],
        'waiting' => ['status' => 'neutral', 'label' => 'Belum dimulai', 'icon' => 'dot'],
    ];

    $timeline = is_array($timeline) ? $timeline : [];

    $actorName = static function ($actor): string {
        if (is_array($actor)) {
            return (string) ($actor['name'] ?? $actor['actor'] ?? 'Sistem');
        }

        return $actor ? (string) $actor : 'Sistem';
    };
@endphp

<section class="card" id="{{ $id }}" aria-labelledby="{{ $id }}-heading" data-leave-timeline>
    <h2 id="{{ $id }}-heading" class="text-[1rem] font-semibold">{{ $title }}</h2>

    @if (count($timeline) === 0)
        <p class="mt-3 text-[0.8125rem] text-[var(--text-secondary)]">Belum ada langkah persetujuan.</p>
    @else
        <ol class="timeline mt-4" aria-label="Langkah persetujuan cuti">
            @foreach ($timeline as $step)
                @php
                    $decision = $step['decision'] ?? 'waiting';
                    $meta = $decisionMeta[$decision] ?? $decisionMeta['waiting'];
                    $actor = $actorName($step['actor'] ?? null);
                    $actedFor = $step['acted_for'] ?? null;
                    $actedForName = is_array($actedFor) ? ($actedFor['name'] ?? null) : ($actedFor ? (string) $actedFor : null);
                    $time = $step['decided_at'] ?? ($step['time'] ?? null);
                @endphp
                <li class="timeline-item" @if (! empty($step['current'])) data-current="true" @endif>
                    <span class="timeline-marker" data-state="{{ $decision }}" aria-hidden="true">
                        <x-icon :name="$meta['icon']" :size="13" />
                    </span>
                    <div class="timeline-body">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="timeline-actor">
                                {{ $actor }}@if ($actedForName) <span class="font-normal">atas nama {{ $actedForName }}</span>@endif
                            </span>
                            @if (! empty($step['role']))
                                <span class="timeline-meta">{{ $step['role'] }}</span>
                            @endif
                            <x-status-badge :status="$meta['status']" :label="$meta['label']" />
                        </div>
                        <p class="timeline-meta mt-0.5">
                            {{ $step['title'] ?? 'Langkah persetujuan' }}
                            @if ($time) · <span class="tabular">{{ $time }}</span> @else · <span aria-label="belum ada waktu">—</span> @endif
                        </p>
                        @if ($actedForName)
                            <p class="timeline-meta mt-0.5 flex items-center gap-1">
                                <x-icon name="user" :size="13" />
                                Tindakan delegasi untuk {{ $actedForName }}.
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
