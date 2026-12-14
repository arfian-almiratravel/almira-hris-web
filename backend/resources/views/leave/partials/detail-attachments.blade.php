@props([
    'attachments' => [],
    'canDownload' => false,
    'emptyMessage' => 'Tidak ada lampiran pada pengajuan ini.',
])

@php
    $attachments = is_array($attachments) ? $attachments : [];
    $stateMeta = [
        'clean' => ['status' => 'success', 'label' => 'Siap'],
        'pending' => ['status' => 'warning', 'label' => 'Menunggu pemindaian'],
        'rejected' => ['status' => 'danger', 'label' => 'Ditolak'],
    ];

    $formatSize = static function (int $bytes): string {
        if ($bytes <= 0) {
            return '—';
        }
        if ($bytes >= 1048576) {
            return rtrim(rtrim(number_format($bytes / 1048576, 1, ',', '.'), '0'), ',') . ' MB';
        }

        return rtrim(rtrim(number_format($bytes / 1024, 1, ',', '.'), '0'), ',') . ' KB';
    };
@endphp

<section class="card" aria-labelledby="leave-attachments-heading" data-leave-attachments>
    <div class="flex flex-wrap items-start justify-between gap-2">
        <div>
            <h2 id="leave-attachments-heading" class="text-[1rem] font-semibold">Lampiran</h2>
            <p class="mt-1 text-[0.8125rem] text-[var(--text-secondary)]">
                Maksimal 5 file, 10 MB per file. File hanya dapat diunduh setelah pemindaian selesai dan bersih.
            </p>
        </div>
        <span class="badge badge-neutral">
            <x-icon name="file" :size="14" />
            {{ count($attachments) }} file
        </span>
    </div>

    @if (count($attachments) === 0)
        <p class="mt-3 text-[0.8125rem] text-[var(--text-secondary)]">{{ $emptyMessage }}</p>
    @else
        <ul class="attachment-list mt-3" aria-label="Daftar lampiran pengajuan">
            @foreach ($attachments as $attachment)
                @php
                    $scan = $attachment['scan_status'] ?? $attachment['state'] ?? 'pending';
                    $meta = $stateMeta[$scan] ?? $stateMeta['pending'];
                    $url = $attachment['download_url'] ?? null;
                    $canOpen = $canDownload && $scan === 'clean' && ! empty($url);
                @endphp
                <li class="attachment-row" data-state="{{ $scan }}" data-scan-status="{{ $scan }}">
                    <span class="mt-0.5 inline-flex h-8 w-8 flex-shrink-0 items-center justify-center rounded-full bg-[var(--surface-subtle)] text-[var(--text-secondary)]" aria-hidden="true">
                        <x-icon name="file" :size="18" />
                    </span>

                    <div class="min-w-0 flex-1">
                        <p class="attachment-name">{{ $attachment['original_name'] ?? 'Berkas' }}</p>
                        <p class="attachment-meta">
                            {{ $formatSize((int) ($attachment['size_bytes'] ?? 0)) }}@if (! empty($attachment['mime_type'])) · {{ $attachment['mime_type'] }} @endif
                            @if (! empty($attachment['created_at'])) · {{ $attachment['created_at'] }} @endif
                        </p>

                        <div class="mt-1 flex flex-wrap items-center gap-2">
                            <x-status-badge :status="$meta['status']" :label="$meta['label']" />

                            @if ($scan === 'pending')
                                <span class="field-help">Unduhan dinonaktifkan sampai pemindaian selesai.</span>
                            @elseif ($scan === 'rejected')
                                <span class="field-help">File ditolak; unggah file lain atau hubungi HR.</span>
                            @endif
                        </div>

                        @if (! empty($attachment['error']))
                            <p class="field-error mt-1">
                                <x-icon name="alert" :size="14" />
                                <span>{{ $attachment['error'] }}</span>
                            </p>
                        @endif
                    </div>

                    <div class="flex items-center gap-1">
                        @if ($canOpen)
                            <a href="{{ $url }}" class="btn btn-ghost btn-sm" download>
                                <x-icon name="download" :size="15" />
                                <span class="hidden sm:inline">Unduh</span>
                                <span class="sr-only"> {{ $attachment['original_name'] ?? 'berkas' }}</span>
                            </a>
                        @elseif ($scan === 'clean')
                            <button type="button" class="btn btn-ghost btn-sm" disabled aria-disabled="true" title="Unduhan tidak tersedia untuk peran ini">
                                <x-icon name="download" :size="15" />
                                <span class="hidden sm:inline">Unduh</span>
                            </button>
                        @else
                            <button
                                type="button"
                                class="btn btn-ghost btn-sm"
                                disabled
                                aria-disabled="true"
                                title="{{ $scan === 'rejected' ? 'File ditolak dan tidak dapat diunduh' : 'Menunggu pemindaian' }}"
                            >
                                <x-icon name="download" :size="15" />
                                <span class="hidden sm:inline">Unduh</span>
                            </button>
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</section>
