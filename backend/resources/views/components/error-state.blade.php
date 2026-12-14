@props([
    'title' => 'Terjadi kesalahan',
    'description' => null,
    'correlation' => null,
    'retryLabel' => 'Coba lagi',
    'retryHref' => null,
    'retryAction' => null,
])

<div
    {{ $attributes->merge(['class' => 'alert alert-danger']) }}
    role="alert"
    aria-live="assertive"
>
    <x-icon name="x-circle" :size="18" />
    <div class="min-w-0 flex-1">
        <p class="font-semibold">{{ $title }}</p>
        @if ($description)
            <p class="mt-1">{{ $description }}</p>
        @endif
        @if ($correlation)
            <p class="mt-1 code">ID korelasi: {{ $correlation }}</p>
        @endif

        @if ($retryHref)
            <div class="mt-2">
                <a href="{{ $retryHref }}" class="btn btn-outline btn-sm">
                    <x-icon name="refresh" :size="16" />
                    {{ $retryLabel }}
                </a>
            </div>
        @elseif ($retryAction)
            <div class="mt-2">
                <button type="button" class="btn btn-outline btn-sm" data-demo-action="{{ $retryAction }}">
                    <x-icon name="refresh" :size="16" />
                    {{ $retryLabel }}
                </button>
            </div>
        @endif

        {{ $slot }}
    </div>
</div>
