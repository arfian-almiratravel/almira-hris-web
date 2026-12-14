@props([
    'steps' => [],
    'current' => 1,
    'title' => null,
    'draftNote' => 'Draf tersimpan otomatis; kembali ke langkah sebelumnya tanpa kehilangan isian.',
    'id' => null,
])

@php
    $total = count($steps);
    $current = max(1, min((int) $current, max($total, 1)));
    $percent = $total > 0 ? (int) round(($current / $total) * 100) : 0;
    $currentLabel = $steps[$current - 1]['label'] ?? '';
    $rootId = $id ?? 'wizard-' . substr(sha1(uniqid('', true)), 0, 8);
@endphp

<section {{ $attributes->merge(['class' => 'card', 'id' => $rootId]) }} aria-labelledby="{{ $rootId }}-heading">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
            <h2 id="{{ $rootId }}-heading" class="text-[1rem] font-semibold">
                {{ $title ?? 'Alur bertahap' }}
            </h2>
            <p class="mt-1 text-[0.8125rem] text-[var(--text-secondary)]">
                Langkah <span class="font-semibold tabular">{{ $current }}</span> dari
                <span class="font-semibold tabular">{{ $total }}</span>:
                <span class="font-semibold">{{ $currentLabel }}</span>
            </p>
        </div>
        <span class="badge badge-neutral">
            <x-icon name="file" :size="14" />
            Draf
        </span>
    </div>

    <div
        class="progress mt-3"
        role="progressbar"
        aria-label="Progres langkah"
        aria-valuemin="0"
        aria-valuemax="{{ $total }}"
        aria-valuenow="{{ $current }}"
        aria-valuetext="Langkah {{ $current }} dari {{ $total }}: {{ $currentLabel }}"
    >
        <div class="progress-bar" style="width: {{ $percent }}%"></div>
    </div>

    <ol class="wizard-steps mt-4" aria-label="Daftar langkah">
        @foreach ($steps as $index => $step)
            @php
                $number = $index + 1;
                $complete = $number < $current;
                $isCurrent = $number === $current;
            @endphp
            <li
                class="wizard-step"
                @if ($isCurrent) aria-current="step" @endif
                @if ($complete) data-complete="true" @endif
            >
                <span class="wizard-index" aria-hidden="true">
                    @if ($complete)
                        <x-icon name="check" :size="13" />
                    @else
                        {{ $number }}
                    @endif
                </span>
                <span class="min-w-0">
                    <span class="block truncate">{{ $step['label'] ?? 'Langkah ' . $number }}</span>
                    @if (! empty($step['description']))
                        <span class="block truncate text-[0.6875rem] font-normal text-[var(--text-secondary)]">{{ $step['description'] }}</span>
                    @endif
                </span>
                @if ($complete)
                    <span class="sr-only">(selesai)</span>
                @endif
            </li>
        @endforeach
    </ol>

    <div class="mt-4">
        {{ $slot }}
    </div>

    @if ($draftNote)
        <p class="field-help mt-3 flex items-start gap-1">
            <x-icon name="info" :size="14" />
            <span>{{ $draftNote }}</span>
        </p>
    @endif

    @isset($actions)
        <div class="mt-4 flex flex-wrap justify-end gap-2 border-t border-[var(--border)] pt-4">
            {{ $actions }}
        </div>
    @endisset
</section>
