@props([
    'label' => null,
    'name',
    'id' => null,
    'type' => 'text',
    'value' => null,
    'help' => null,
    'error' => null,
    'required' => false,
    'disabled' => false,
    'readonly' => false,
    'placeholder' => null,
    'options' => [],
    'rows' => 4,
    'autocomplete' => null,
    'inputAttributes' => [],
])

@php
    $fieldId = $id ?? $name;
    $errors = is_array($error) ? array_filter($error) : ($error ? [$error] : []);
    $helpId = $help ? $fieldId . '-help' : null;
    $errorId = count($errors) > 0 ? $fieldId . '-error' : null;
    $describedBy = implode(' ', array_filter([$helpId, $errorId]));
    $isSelect = $type === 'select';
    $isTextarea = $type === 'textarea';
    $invalid = count($errors) > 0;
    $inputClasses = $isSelect ? 'field-select' : ($isTextarea ? 'field-textarea' : 'field-input');
@endphp

<div {{ $attributes->merge(['class' => 'field']) }}>
    @if ($label)
        <label class="field-label" for="{{ $fieldId }}">
            <span>{{ $label }}</span>
            @if ($required)
                <span class="field-required" aria-hidden="true">*</span>
                <span class="sr-only">(wajib diisi)</span>
            @endif
        </label>
    @endif

    @if ($isSelect)
        <select
            id="{{ $fieldId }}"
            name="{{ $name }}"
            class="{{ $inputClasses }}"
            @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
            @if ($invalid) aria-invalid="true" @endif
            @if ($required) required @endif
            @if ($disabled) disabled @endif
            @foreach ($inputAttributes as $attrName => $attrValue)
                @if ($attrValue !== null && $attrValue !== false)
                    {{ $attrName }}="{{ $attrValue }}"
                @endif
            @endforeach
        >
            @if ($placeholder)
                <option value="">{{ $placeholder }}</option>
            @endif
            @foreach ($options as $optionValue => $optionLabel)
                <option value="{{ $optionValue }}" @selected((string) $value === (string) $optionValue)>{{ $optionLabel }}</option>
            @endforeach
        </select>
    @elseif ($isTextarea)
        <textarea
            id="{{ $fieldId }}"
            name="{{ $name }}"
            rows="{{ $rows }}"
            class="{{ $inputClasses }}"
            @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
            @if ($invalid) aria-invalid="true" @endif
            @if ($required) required @endif
            @if ($disabled) disabled @endif
            @if ($readonly) readonly @endif
            @if ($placeholder) placeholder="{{ $placeholder }}" @endif
            @foreach ($inputAttributes as $attrName => $attrValue)
                @if ($attrValue !== null && $attrValue !== false)
                    {{ $attrName }}="{{ $attrValue }}"
                @endif
            @endforeach
        >{{ $value }}</textarea>
    @else
        <input
            id="{{ $fieldId }}"
            name="{{ $name }}"
            type="{{ $type }}"
            value="{{ $value }}"
            class="{{ $inputClasses }}"
            @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
            @if ($invalid) aria-invalid="true" @endif
            @if ($required) required @endif
            @if ($disabled) disabled @endif
            @if ($readonly) readonly @endif
            @if ($placeholder) placeholder="{{ $placeholder }}" @endif
            @if ($autocomplete) autocomplete="{{ $autocomplete }}" @endif
            @foreach ($inputAttributes as $attrName => $attrValue)
                @if ($attrValue !== null && $attrValue !== false)
                    {{ $attrName }}="{{ $attrValue }}"
                @endif
            @endforeach
        >
    @endif

    @if ($help)
        <p class="field-help" id="{{ $helpId }}">{{ $help }}</p>
    @endif

    @if (count($errors) > 0)
        <div id="{{ $errorId }}" class="space-y-1">
            @foreach ($errors as $message)
                <p class="field-error">
                    <x-icon name="alert" :size="14" />
                    <span>{{ $message }}</span>
                </p>
            @endforeach
        </div>
    @endif
</div>
