@php
    $mode = $activity['mode'] ?? 'hidden';
    $items = $activity['items'] ?? [];
    $empty = $activity['empty'] ?? 'Belum ada aktivitas.';
    $heading = $mode === 'audit' ? 'Aktivitas terbaru' : 'Notifikasi terbaru';
@endphp

@if ($mode !== 'hidden')
    <section class="card" aria-labelledby="dashboard-activity-heading" data-dashboard-activity data-dashboard-activity-mode="{{ $mode }}">
        <div class="flex items-center justify-between gap-2">
            <h2 id="dashboard-activity-heading" class="text-[1rem] font-semibold">{{ $heading }}</h2>
            @if ($mode === 'notifications')
                <a href="{{ route('notifications.index') }}" class="text-[0.8125rem] font-semibold text-[var(--accent)]">
                    Lihat semua
                </a>
            @endif
        </div>

        @if (count($items) === 0)
            <p class="mt-3 text-[0.8125rem] text-[var(--text-secondary)]" role="status">{{ $empty }}</p>
        @else
            <ul class="mt-3 flex flex-col divide-y divide-[var(--border)]">
                @foreach ($items as $item)
                    <li class="flex items-start gap-2 py-2.5">
                        <x-status-badge
                            :status="$item['badge']['tone'] ?? 'neutral'"
                            :label="$item['badge']['label'] ?? null"
                        />
                        <div class="min-w-0">
                            <p class="text-[0.875rem] font-medium">{{ $item['title'] }}</p>
                            @if (! empty($item['meta']))
                                <p class="mt-0.5 text-[0.75rem] text-[var(--text-secondary)]">{{ $item['meta'] }}</p>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
@endif
