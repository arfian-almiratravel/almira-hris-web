@php
    $timeline = $timeline ?? [];
    $decisionMap = [
        'pending' => ['tone' => 'warning', 'label' => 'Menunggu', 'icon' => 'clock'],
        'approved' => ['tone' => 'success', 'label' => 'Disetujui', 'icon' => 'check'],
        'rejected' => ['tone' => 'danger', 'label' => 'Ditolak', 'icon' => 'x-circle'],
        'cancelled' => ['tone' => 'neutral', 'label' => 'Dibatalkan', 'icon' => 'x-circle'],
    ];
@endphp

{{--
    Feature-scoped adapter around the T09 ApprovalTimeline visual language.
    The shared T09 component has no `cancelled` decision, so this adapter keeps
    the same `.timeline` markup/classes but supplies the frozen T12 label and
    tone map. It does not claim `aria-current` on the list; the current step is
    announced with visible text instead (contract §2.3.3).
--}}
<section class="card" aria-labelledby="approval-timeline-heading">
    <h2 id="approval-timeline-heading" class="text-[1rem] font-semibold">Riwayat persetujuan</h2>

    @if (count($timeline) === 0)
        <p class="mt-3 text-[0.8125rem] text-[var(--text-secondary)]">Belum ada langkah persetujuan.</p>
    @else
        <ol class="timeline mt-4" aria-label="Langkah persetujuan">
            @foreach ($timeline as $step)
                @php
                    $decision = $step['decision'] ?? 'pending';
                    $meta = $decisionMap[$decision] ?? $decisionMap['pending'];
                    $actor = $step['actor'] ?? [];
                    $actedFor = $step['acted_for'] ?? null;
                    $actorLabel = $actor['name'] ?? 'Sistem';
                    if (is_array($actedFor) && ! empty($actedFor['name'])) {
                        $actorLabel .= ' atas nama '.$actedFor['name'];
                    }
                    $time = $step['decided_at'] ?? null;
                @endphp
                <li class="timeline-item">
                    <span class="timeline-marker" data-state="{{ $decision }}" aria-hidden="true">
                        <x-icon :name="$meta['icon']" :size="13" />
                    </span>
                    <div class="timeline-body">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="timeline-actor">{{ $actorLabel }}</span>
                            @if (! empty($step['role']))
                                <span class="timeline-meta">{{ $step['role'] }}</span>
                            @endif
                            <x-status-badge :status="$meta['tone']" :label="$meta['label']" />
                            @if (! empty($step['current']))
                                <span class="badge badge-warning">
                                    <x-icon name="clock" :size="14" />
                                    Langkah saat ini
                                </span>
                            @endif
                        </div>
                        <p class="timeline-meta mt-0.5">
                            Keputusan langkah {{ $step['sequence'] ?? 1 }}
                            · <span class="tabular">{{ $time ?? '—' }}</span>
                        </p>
                        @if (! empty($step['reason']))
                            <p class="timeline-reason">
                                <span class="font-semibold">Alasan:</span> {{ $step['reason'] }}
                            </p>
                        @endif
                    </div>
                </li>
            @endforeach
        </ol>
    @endif

    <p class="field-help mt-4 flex items-start gap-1">
        <x-icon name="shield" :size="14" />
        <span>Detail ini hanya terlihat oleh pemohon dan approver/delegate terkait.</span>
    </p>
</section>
