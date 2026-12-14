@props([
    'flash' => [],
])

@php
    $statusMessages = $flash['status'] ?? [];
    $statusMessages = is_array($statusMessages) ? $statusMessages : [$statusMessages];
    $warning = $flash['warning'] ?? null;
    $error = $flash['error'] ?? null;
    $hasMessages = count(array_filter($statusMessages)) > 0 || $warning || $error;
@endphp

@if ($hasMessages)
    <div class="space-y-2" data-t11-flash>
        @foreach ($statusMessages as $message)
            @if ($message)
                <div class="alert alert-success" role="status" aria-live="polite">
                    <x-icon name="check-circle" :size="16" />
                    <span>{{ $message }}</span>
                </div>
            @endif
        @endforeach

        @if ($warning)
            <div class="alert alert-warning" role="status">
                <x-icon name="alert" :size="16" />
                <span>{{ $warning }}</span>
            </div>
        @endif

        @if ($error)
            <div class="alert alert-danger" role="alert">
                <x-icon name="x-circle" :size="16" />
                <span>{{ $error }}</span>
            </div>
        @endif
    </div>
@endif
