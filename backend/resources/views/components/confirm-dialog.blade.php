@props([
    'id',
    'title' => 'Konfirmasi tindakan',
    'description' => null,
    'triggerLabel' => 'Buka konfirmasi',
    'triggerClass' => 'btn btn-danger',
    'actionLabel' => 'Konfirmasi',
    'cancelLabel' => 'Batal',
    'tone' => 'danger',
    'action' => null,
    'method' => 'POST',
    'formId' => null,
    'hiddenFields' => [],
    'resource' => null,
    'count' => null,
    'demo' => true,
    'reason' => false,
    'reasonRequired' => false,
    'reasonLabel' => 'Alasan',
    'reasonName' => 'reason',
    'reasonValue' => null,
    'reasonError' => null,
    'autoOpen' => false,
])

@php
    $confirmClass = $tone === 'danger' ? 'btn btn-danger' : 'btn btn-primary';
    $resolvedFormId = $formId ?: $id . '-form';
    $reasonId = $resolvedFormId . '-' . \Illuminate\Support\Str::slug((string) $reasonName, '-');
    $hasForm = (bool) $action || (bool) $demo;

    $summary = [];
    if ($resource) {
        $summary[] = $resource;
    }
    if ($count !== null) {
        $summary[] = $count . ' item';
    }
@endphp

<button
    type="button"
    class="{{ $triggerClass }} btn-sm"
    data-dialog-open="{{ $id }}"
    aria-haspopup="dialog"
>
    <x-icon name="alert" :size="15" />
    {{ $triggerLabel }}
</button>

<x-modal :id="$id" :title="$title" :description="$description" :auto-open="$autoOpen">
    <div class="space-y-3">
        @if (count($summary) > 0)
            <p class="text-[0.875rem] text-[var(--text-primary)]">
                Anda akan memproses
                <span class="font-semibold">{{ implode(' · ', $summary) }}</span>.
            </p>
        @endif
        <p class="text-[0.8125rem] text-[var(--text-secondary)]">
            Tindakan ini spesifik pada data yang disebutkan. Pastikan pilihan sudah benar sebelum melanjutkan.
            Pembatalan aman dan tidak mengubah data.
        </p>

        @if ($hasForm)
            <form
                id="{{ $resolvedFormId }}"
                method="post"
                action="{{ $action ?: '#' }}"
                data-submit-guard
                @if (! $action) data-demo-form @endif
            >
                @csrf
                @if (strtoupper($method) !== 'POST')
                    @method($method)
                @endif

                {{-- Non-CSRF values travel with the confirmation so the
                     server receives the exact resource/count the user saw. --}}
                @foreach ($hiddenFields as $fieldName => $fieldValue)
                    <input type="hidden" name="{{ $fieldName }}" value="{{ $fieldValue }}">
                @endforeach

                {{ $slot }}

                @if ($reason)
                    <x-form-field
                        :label="$reasonLabel"
                        :name="$reasonName"
                        :id="$reasonId"
                        type="textarea"
                        :value="$reasonValue"
                        :error="$reasonError"
                        :required="$reasonRequired"
                        :help="$reasonRequired ? 'Wajib diisi saat menolak pengajuan.' : null"
                    />
                @endif
            </form>
        @else
            {{ $slot }}
        @endif
    </div>

    <x-slot:footer>
        <button type="button" class="btn btn-secondary" data-dialog-close>
            {{ $cancelLabel }}
        </button>

        @if ($hasForm)
            <button
                type="submit"
                form="{{ $resolvedFormId }}"
                class="{{ $confirmClass }}"
                data-busy-label="Memproses…"
                @if (! $action) data-demo-submit @endif
            >
                {{ $actionLabel }}
            </button>
        @else
            <button
                type="button"
                class="{{ $confirmClass }}"
                data-dialog-close
                data-demo-action="{{ $actionLabel }} dikonfirmasi (demo)"
            >
                {{ $actionLabel }}
            </button>
        @endif
    </x-slot:footer>
</x-modal>
