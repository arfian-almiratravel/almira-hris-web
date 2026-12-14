@props([
    'steps' => [],
    'title' => 'Riwayat persetujuan',
    'scopeNote' => 'Detail ini hanya terlihat oleh pemohon dan approver terkait.',
    'id' => null,
])

@php
    $rootId = $id ?? 'approval-timeline-' . substr(sha1(uniqid('', true)), 0, 8);
    $decisionMeta = [
        'approved' => ['status' => 'success', 'label' => 'Disetujui', 'icon' => 'check'],
        'rejected' => ['status' => 'danger', 'label' => 'Ditolak', 'icon' => 'close'],
        'pending' => ['status' => 'warning', 'label' => 'Menunggu', 'icon' => 'clock'],
        'waiting' => ['status' => 'neutral', 'label' => 'Belum dimulai', 'icon' => 'dot'],
    ];
@endphp

<section {{ $attributes->merge(['class' => 'card', 'id' => $rootId]) }} aria-labelledby="{{ $rootId }}-heading">
    <h2 id="{{ $rootId }}-heading" class="text-[1rem] font-semibold">{{ $title }}</h2>

    @if (count($steps) === 0)
        <p class="mt-3 text-[0.8125rem] text-[var(--text-secondary)]">Belum ada langkah persetujuan.</p>
    @else
        <ol class="timeline mt-4" aria-label="Langkah persetujuan">
            @foreach ($steps as $step)
                @php
                    $decision = $step['decision'] ?? 'waiting';
                    $meta = $decisionMeta[$decision] ?? $decisionMeta['waiting'];
                @endphp
                <li class="timeline-item">
                    <span class="timeline-marker" data-state="{{ $decision }}" aria-hidden="true">
                        <x-icon :name="$meta['icon']" :size="13" />
                    </span>
                    <div class="timeline-body">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="timeline-actor">{{ $step['actor'] ?? 'Sistem' }}</span>
                            @if (! empty($step['role']))
                                <span class="timeline-meta">{{ $step['role'] }}</span>
                            @endif
                            <x-status-badge :status="$meta['status']" :label="$meta['label']" />
                        </div>
                        <p class="timeline-meta mt-0.5">
                            {{ $step['title'] ?? 'Langkah persetujuan' }}
                            @if (! empty($step['time'])) · <span class="tabular">{{ $step['time'] }}</span> @endif
                        </p>
                        @if (! empty($step['delegatedFrom']))
                            <p class="timeline-meta mt-0.5 flex items-center gap-1">
                                <x-icon name="user" :size="13" />
                                Atas nama {{ $step['delegatedFrom'] }} (delegasi)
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
