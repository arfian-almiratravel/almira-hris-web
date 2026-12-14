@props([
    'jobs' => [],
    'title' => 'Status pekerjaan',
    'id' => null,
])

@php
    $rootId = $id ?? 'job-status-' . substr(sha1(uniqid('', true)), 0, 8);
    $statusMeta = [
        'queued' => ['status' => 'neutral', 'label' => 'Antre', 'icon' => 'clock'],
        'running' => ['status' => 'accent', 'label' => 'Berjalan', 'icon' => 'loader'],
        'success' => ['status' => 'success', 'label' => 'Berhasil', 'icon' => 'check-circle'],
        'failure' => ['status' => 'danger', 'label' => 'Gagal', 'icon' => 'x-circle'],
    ];
@endphp

<section {{ $attributes->merge(['class' => 'card', 'id' => $rootId]) }} aria-labelledby="{{ $rootId }}-heading">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 id="{{ $rootId }}-heading" class="text-[1rem] font-semibold">{{ $title }}</h2>
        <span class="badge badge-neutral">
            <x-icon name="queue" :size="14" />
            Antrean database
        </span>
    </div>

    @if (count($jobs) === 0)
        <p class="mt-3 text-[0.8125rem] text-[var(--text-secondary)]">Tidak ada pekerjaan terbaru.</p>
    @else
        <ul class="mt-3 flex flex-col gap-2" aria-label="Daftar pekerjaan">
            @foreach ($jobs as $job)
                @php
                    $state = $job['status'] ?? 'queued';
                    $meta = $statusMeta[$state] ?? $statusMeta['queued'];
                @endphp
                <li class="job-row">
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="text-[0.8125rem] font-semibold text-[var(--text-primary)]">
                                {{ $job['name'] ?? 'Pekerjaan' }}
                            </span>
                            <x-status-badge :status="$meta['status']" :label="$meta['label']" />
                            @if ($state === 'running')
                                <span class="inline-flex items-center gap-1 text-[0.75rem] text-[var(--accent)]">
                                    <span class="spinner" aria-hidden="true"></span>
                                    <span>Berjalan…</span>
                                </span>
                            @endif
                        </div>
                        <p class="attachment-meta mt-0.5">
                            @if (! empty($job['time'])) <span class="tabular">{{ $job['time'] }}</span> · @endif
                            ID korelasi: <span class="code">{{ $job['correlation'] ?? '—' }}</span>
                        </p>
                        @if (! empty($job['detail']))
                            <p class="attachment-meta mt-0.5">{{ $job['detail'] }}</p>
                        @endif
                    </div>

                    <div class="flex items-center gap-2">
                        @if ($state === 'failure' && ! empty($job['canRetry']))
                            <button
                                type="button"
                                class="btn btn-outline btn-sm"
                                data-demo-action="Coba ulang pekerjaan {{ $job['name'] ?? '' }}"
                            >
                                <x-icon name="refresh" :size="15" />
                                Coba ulang
                            </button>
                        @elseif ($state === 'failure')
                            <span class="field-help">Tanpa izin coba ulang</span>
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</section>
