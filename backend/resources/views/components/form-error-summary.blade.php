@props([
    'errors' => [],
    'title' => 'Periksa kembali isian Anda',
    'id' => null,
    'fieldIdMap' => [],
    'focusOnMount' => false,
])

@php
    $total = collect($errors)->flatten()->count();
    $rootId = $id ?? 'form-errors-' . \Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(6));
@endphp

@if ($total > 0)
    <div
        {{ $attributes->merge(['class' => 'alert alert-danger']) }}
        id="{{ $rootId }}"
        data-error-summary
        @if ($focusOnMount) data-autofocus @endif
        role="alert"
        aria-live="assertive"
        tabindex="-1"
    >
        <x-icon name="alert" :size="18" />
        <div class="min-w-0">
            <p class="font-semibold">{{ $title }}</p>
            <p class="mt-1">{{ $total }} isian perlu diperbaiki:</p>
            <ul class="mt-1 list-disc space-y-0.5 pl-5">
                @foreach ($errors as $field => $messages)
                    @php $targetId = $fieldIdMap[$field] ?? $field; @endphp
                    @foreach ((array) $messages as $message)
                        <li>
                            <a
                                href="#{{ $targetId }}"
                                data-field-target="{{ $targetId }}"
                                class="underline underline-offset-2"
                            >{{ $message }}</a>
                        </li>
                    @endforeach
                @endforeach
            </ul>
        </div>
    </div>
@endif
