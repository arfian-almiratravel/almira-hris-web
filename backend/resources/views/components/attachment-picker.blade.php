@props([
    'label' => 'Lampiran',
    'name' => 'attachments[]',
    'id' => 'attachments',
    'files' => [],
    'maxFiles' => 5,
    'maxSize' => '10 MB',
    'accept' => '.jpg,.jpeg,.png,.pdf,.csv,.xlsx',
    'help' => null,
    'disabled' => false,
])

@php
    $fileCount = count($files);
    $stateLabels = [
        'clean' => ['status' => 'success', 'label' => 'Siap'],
        'pending' => ['status' => 'warning', 'label' => 'Menunggu pemindaian'],
        'rejected' => ['status' => 'danger', 'label' => 'Ditolak'],
        'uploading' => ['status' => 'accent', 'label' => 'Mengunggah'],
    ];
@endphp

<section {{ $attributes->merge(['class' => 'field']) }} aria-labelledby="{{ $id }}-label">
    <label class="field-label" for="{{ $id }}" id="{{ $id }}-label">
        <span>{{ $label }}</span>
    </label>

    <input
        id="{{ $id }}"
        name="{{ $name }}"
        type="file"
        class="field-input file:mr-3 file:rounded-full file:border-0 file:bg-[var(--neutral-soft)] file:px-3 file:py-1 file:text-[0.75rem] file:font-medium file:text-[var(--text-primary)]"
        accept="{{ $accept }}"
        multiple
        @if ($disabled) disabled @endif
        aria-describedby="{{ $id }}-help"
    >

    <p class="field-help" id="{{ $id }}-help">
        Maksimal {{ $maxFiles }} file, {{ $maxSize }} per file. Format diizinkan: JPG, PNG, PDF, CSV, XLSX.
        File dipindai sebelum dapat diunduh.
        @if ($help) {{ $help }} @endif
    </p>

    <p class="field-help">
        <span class="font-semibold tabular">{{ $fileCount }}</span> dari
        <span class="tabular">{{ $maxFiles }}</span> file terpilih.
    </p>

    @if ($fileCount > 0)
        <ul class="attachment-list mt-1" aria-label="Daftar lampiran">
            @foreach ($files as $file)
                @php
                    $state = $file['state'] ?? 'pending';
                    $stateMeta = $stateLabels[$state] ?? $stateLabels['pending'];
                @endphp
                <li class="attachment-row" data-state="{{ $state }}">
                    <span class="mt-0.5 inline-flex h-8 w-8 flex-shrink-0 items-center justify-center rounded-full bg-[var(--surface-subtle)] text-[var(--text-secondary)]" aria-hidden="true">
                        <x-icon name="file" :size="18" />
                    </span>

                    <div class="min-w-0 flex-1">
                        <p class="attachment-name">{{ $file['name'] ?? 'Berkas' }}</p>
                        <p class="attachment-meta">
                            {{ $file['size'] ?? '—' }}@if (! empty($file['type'])) · {{ $file['type'] }} @endif
                        </p>

                        <div class="mt-1 flex flex-wrap items-center gap-2">
                            <x-status-badge :status="$stateMeta['status']" :label="$stateMeta['label']" />
                            @if ($state === 'rejected')
                                <span class="field-help">Tidak dapat diunduh sampai lolos pemindaian.</span>
                            @endif
                        </div>

                        @if ($state === 'uploading')
                            @php $progress = (int) ($file['progress'] ?? 0); @endphp
                            <div
                                class="progress mt-2"
                                role="progressbar"
                                aria-label="Progres unggah {{ $file['name'] ?? 'berkas' }}"
                                aria-valuemin="0"
                                aria-valuemax="100"
                                aria-valuenow="{{ $progress }}"
                                aria-valuetext="{{ $progress }} persen"
                            >
                                <div class="progress-bar" style="width: {{ $progress }}%"></div>
                            </div>
                        @endif

                        @if (! empty($file['error']))
                            <p class="field-error mt-1">
                                <x-icon name="alert" :size="14" />
                                <span>{{ $file['error'] }}</span>
                            </p>
                        @endif
                    </div>

                    <div class="flex items-center gap-1">
                        @if ($state === 'rejected')
                            <button
                                type="button"
                                class="btn btn-ghost btn-sm"
                                data-demo-action="Coba unggah ulang {{ $file['name'] ?? 'berkas' }}"
                                aria-label="Coba unggah ulang {{ $file['name'] ?? 'berkas' }}"
                            >
                                <x-icon name="refresh" :size="15" />
                                <span class="hidden sm:inline">Coba lagi</span>
                            </button>
                        @endif
                        <button
                            type="button"
                            class="btn btn-ghost btn-sm"
                            data-demo-action="Hapus {{ $file['name'] ?? 'berkas' }} dari draf"
                            aria-label="Hapus {{ $file['name'] ?? 'berkas' }} dari draf"
                            @if ($disabled) disabled @endif
                        >
                            <x-icon name="trash" :size="15" />
                            <span class="hidden sm:inline">Hapus</span>
                        </button>
                    </div>
                </li>
            @endforeach
        </ul>
    @else
        <p class="field-help mt-1">Belum ada file dipilih.</p>
    @endif
</section>
