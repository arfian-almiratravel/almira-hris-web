@php
    $items = $onboarding['items'] ?? [];
@endphp

<section class="card" data-dashboard-onboarding>
    <h2 class="text-[1rem] font-semibold">{{ $onboarding['heading'] ?? 'Mulai dengan data organisasi' }}</h2>
    <p class="mt-2 max-w-3xl text-[0.8125rem] leading-relaxed text-[var(--text-secondary)]">
        {{ $onboarding['description'] ?? '' }}
    </p>

    @if (count($items) > 0)
        <div class="mt-4 flex flex-wrap gap-2">
            @foreach ($items as $item)
                <a href="{{ $item['href'] }}" class="btn btn-primary btn-sm">
                    <x-icon :name="$item['icon'] ?? 'plus'" :size="16" />
                    {{ $item['label'] }}
                </a>
            @endforeach
        </div>
    @endif
</section>
