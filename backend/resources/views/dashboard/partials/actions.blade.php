@php
    $items = $actions['items'] ?? [];
    $empty = $actions['empty'] ?? 'Tidak ada tindakan mendesak.';
@endphp

<section class="card" aria-labelledby="dashboard-actions-heading" data-dashboard-actions>
    <div class="flex items-center justify-between gap-2">
        <h2 id="dashboard-actions-heading" class="text-[1rem] font-semibold">Perlu tindakan</h2>
        @if (count($items) > 0)
            <x-status-badge status="warning" :label="count($items).' item'" />
        @endif
    </div>

    @if (count($items) === 0)
        <p class="mt-3 text-[0.8125rem] text-[var(--text-secondary)]" role="status">{{ $empty }}</p>
    @else
        <ul class="mt-3 flex flex-col divide-y divide-[var(--border)]">
            @foreach ($items as $item)
                <li class="flex flex-wrap items-start justify-between gap-2 py-3">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <x-status-badge
                                :status="$item['badge']['tone'] ?? 'neutral'"
                                :label="$item['badge']['label'] ?? null"
                            />
                            <span class="text-[0.875rem] font-medium">{{ $item['title'] }}</span>
                        </div>
                        @if (! empty($item['meta']))
                            <p class="mt-1 text-[0.75rem] text-[var(--text-secondary)]">{{ $item['meta'] }}</p>
                        @endif
                    </div>
                    @if (! empty($item['href']))
                        <a href="{{ $item['href'] }}" class="btn btn-ghost btn-sm">
                            {{ $item['action_label'] ?? 'Buka' }}
                            <x-icon name="chevron-right" :size="15" />
                        </a>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
</section>
