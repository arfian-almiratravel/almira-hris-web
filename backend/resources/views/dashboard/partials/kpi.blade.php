@php
    $cards = $kpis ?? [];
@endphp

<section aria-labelledby="dashboard-kpi-heading" data-dashboard-kpis>
    <h2 id="dashboard-kpi-heading" class="sr-only">Ringkasan</h2>
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @foreach ($cards as $card)
            <article class="card flex flex-col gap-2" data-kpi="{{ $card['key'] }}">
                <p class="text-[0.75rem] font-medium uppercase tracking-wide text-[var(--text-secondary)]">
                    {{ $card['label'] }}
                </p>
                <p class="text-[1.5rem] font-semibold leading-tight tabular" data-kpi-value>{{ $card['value'] }}</p>
                @if (! empty($card['hint']))
                    <p class="text-[0.75rem] text-[var(--text-secondary)]">{{ $card['hint'] }}</p>
                @endif
                @if (! empty($card['href']))
                    <a href="{{ $card['href'] }}" class="mt-auto inline-flex items-center gap-1 text-[0.8125rem] font-semibold text-[var(--accent)]">
                        Lihat detail
                        <x-icon name="chevron-right" :size="15" />
                    </a>
                @endif
            </article>
        @endforeach
    </div>
</section>
