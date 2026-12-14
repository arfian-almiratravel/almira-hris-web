@props([
    'title',
    'subtitle' => null,
    'eyebrow' => null,
    'breadcrumbs' => [],
    'meta' => null,
])

@php
    $crumbs = is_array($breadcrumbs) ? array_values($breadcrumbs) : [];
@endphp

<header class="flex flex-col gap-3">
    @if (count($crumbs) > 0)
        <nav aria-label="Breadcrumb">
            <ol class="flex flex-wrap items-center gap-1 text-[0.75rem] text-[var(--text-secondary)]">
                @foreach ($crumbs as $crumb)
                    @php
                        $label = $crumb['label'] ?? '';
                        $href = $crumb['href'] ?? null;
                    @endphp
                    <li class="flex items-center gap-1">
                        @if ($href)
                            <a href="{{ $href }}" class="underline decoration-[var(--border)] underline-offset-2 hover:text-[var(--text-primary)]">
                                {{ $label }}
                            </a>
                        @else
                            <span aria-current="page" class="font-medium text-[var(--text-primary)]">{{ $label }}</span>
                        @endif
                        @if (! $loop->last)
                            <span aria-hidden="true" class="text-[var(--text-muted)]">/</span>
                        @endif
                    </li>
                @endforeach
            </ol>
        </nav>
    @endif

    <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
            @if ($eyebrow)
                <p class="eyebrow">{{ $eyebrow }}</p>
            @endif
            <h1 class="mt-1 text-[1.625rem] font-semibold leading-tight tracking-[-0.025em] md:text-[1.75rem]">
                {{ $title }}
            </h1>
            @if ($subtitle)
                <p class="mt-2 max-w-3xl text-[0.875rem] leading-relaxed text-[var(--text-secondary)]">
                    {{ $subtitle }}
                </p>
            @endif
            @if ($meta)
                <p class="mt-1 text-[0.75rem] text-[var(--text-secondary)]">{{ $meta }}</p>
            @endif
        </div>

        @isset($actions)
            <div class="flex flex-wrap items-center gap-2">
                {{ $actions }}
            </div>
        @endisset
    </div>
</header>
