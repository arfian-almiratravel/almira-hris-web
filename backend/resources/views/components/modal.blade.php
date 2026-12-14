@props([
    'id',
    'title',
    'description' => null,
    'closeLabel' => 'Tutup dialog',
    'autoOpen' => false,
])

<dialog
    id="{{ $id }}"
    class="modal"
    data-dialog
    role="dialog"
    aria-modal="true"
    aria-labelledby="{{ $id }}-title"
    @if ($autoOpen) data-dialog-auto-open @endif
    @if ($description) aria-describedby="{{ $id }}-description" @endif
>
    <div class="modal-header">
        <div class="min-w-0">
            <h2 id="{{ $id }}-title" class="text-[1rem] font-semibold">{{ $title }}</h2>
            @if ($description)
                <p id="{{ $id }}-description" class="mt-1 text-[0.8125rem] text-[var(--text-secondary)]">{{ $description }}</p>
            @endif
        </div>
        <button
            type="button"
            class="btn btn-ghost btn-icon"
            data-dialog-close
            aria-label="{{ $closeLabel }}"
        >
            <x-icon name="close" :size="18" />
        </button>
    </div>

    <div class="modal-body">
        {{ $slot }}
    </div>

    @isset($footer)
        <div class="modal-footer">
            {{ $footer }}
        </div>
    @endisset
</dialog>
