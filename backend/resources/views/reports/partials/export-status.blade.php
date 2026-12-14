@php
    $detail = $export ?? [];
    $status = $detail['status'] ?? 'queued';
    $downloadState = $detail['download_state'] ?? match ($status) {
        'queued', 'running' => 'preparing',
        'failed' => 'failed',
        'succeeded' => 'ready',
        default => 'preparing',
    };
    $expired = (bool) ($detail['expired'] ?? false) || $downloadState === 'expired';
    $revoked = (bool) ($detail['revoked'] ?? false) || $downloadState === 'revoked';
    $canDownload = (bool) ($detail['can_download'] ?? false);
    $downloadUrl = $detail['download_url'] ?? null;
    $canRetry = (bool) ($detail['can_retry'] ?? false);
    $retryUrl = $detail['retry_url'] ?? url('/reports/jobs/'.($detail['id'] ?? '').'/retry');
    $tone = match ($status) {
        'queued', 'running' => 'warning',
        'succeeded' => 'success',
        'failed' => 'danger',
        default => 'neutral',
    };
    $statusLabel = match ($status) {
        'queued' => 'Antre',
        'running' => 'Berjalan',
        'succeeded' => 'Berhasil',
        'failed' => 'Gagal',
        default => ucfirst($status),
    };
    $reportLabel = match ($detail['report_type'] ?? null) {
        'attendance' => 'Absensi',
        'leave' => 'Cuti',
        default => $detail['report_type'] ?? '—',
    };
    $ready = $status === 'succeeded' && $canDownload && ! $expired && ! $revoked && $downloadUrl;
@endphp

<section
    class="card"
    data-t15-export-status
    data-export-state="{{ $downloadState }}"
    aria-labelledby="t15-export-status-heading"
>
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
            <h2 id="t15-export-status-heading" class="text-[0.9375rem] font-semibold">Status export</h2>
            <p class="mt-1 text-[0.8125rem] text-[var(--text-secondary)]">
                Status otoritatif berasal dari record export di backend, bukan payload notifikasi.
            </p>
        </div>
        <x-status-badge :status="$tone" :label="$statusLabel" />
    </div>

    <dl class="t15-meta-list mt-4">
        <div>
            <dt>ID export</dt>
            <dd class="code">{{ $detail['id'] ?? '—' }}</dd>
        </div>
        <div>
            <dt>Jenis laporan</dt>
            <dd>{{ $reportLabel }}</dd>
        </div>
        <div>
            <dt>Format</dt>
            <dd>{{ strtoupper($detail['format'] ?? 'csv') }} · kolom tetap</dd>
        </div>
        <div>
            <dt>ID korelasi</dt>
            <dd class="code">{{ $detail['correlation_id'] ?? '—' }}</dd>
        </div>
        <div>
            <dt>Percobaan</dt>
            <dd class="tabular">{{ $detail['attempts'] ?? 0 }}</dd>
        </div>
        <div>
            <dt>Dibuat</dt>
            <dd class="tabular">{{ $detail['created_at'] ?? '—' }}</dd>
        </div>
        <div>
            <dt>Mulai</dt>
            <dd class="tabular">{{ $detail['started_at'] ?? '—' }}</dd>
        </div>
        <div>
            <dt>Selesai</dt>
            <dd class="tabular">{{ $detail['finished_at'] ?? '—' }}</dd>
        </div>
        <div>
            <dt>Kedaluwarsa</dt>
            <dd class="tabular">{{ $detail['expires_at'] ?? '—' }}</dd>
        </div>
        <div>
            <dt>Nama file</dt>
            <dd>{{ $detail['file_name'] ?? '—' }}</dd>
        </div>
        <div>
            <dt>Ukuran file</dt>
            <dd>{{ $detail['file_size'] ?? '—' }}</dd>
        </div>
    </dl>

    @if (! empty($detail['error_message']))
        <div class="alert alert-danger mt-3" role="alert">
            <x-icon name="x-circle" :size="16" />
            <span>{{ $detail['error_message'] }}</span>
        </div>
    @endif

    <div class="mt-4" data-t15-download-state="{{ $downloadState }}">
        @if ($ready)
            <a href="{{ $downloadUrl }}" class="btn btn-primary btn-sm" data-t15-download-link>
                <x-icon name="upload" :size="16" />
                Unduh CSV
            </a>
            <p class="mt-2 text-[0.75rem] text-[var(--text-secondary)]">
                File privat dan tautan berumur pendek. Izin serta masa berlaku diperiksa ulang saat unduh;
                lokasi file internal tidak pernah ditampilkan.
            </p>
        @elseif ($expired)
            <div class="alert alert-warning" role="status" aria-live="polite" data-t15-download-expired>
                <x-icon name="clock" :size="16" />
                <span>Tautan unduhan sudah kedaluwarsa (410). Buat export baru untuk mendapatkan file terbaru.</span>
            </div>
        @elseif ($revoked)
            <div class="alert alert-danger" role="alert" data-t15-download-revoked>
                <x-icon name="shield" :size="16" />
                <span>Izin unduh dicabut (403). Hubungi Admin/HR untuk akses baru.</span>
            </div>
        @elseif ($status === 'failed')
            <div class="alert alert-danger" role="alert" data-t15-download-failed>
                <x-icon name="x-circle" :size="16" />
                <span>Export gagal; tidak ada file yang dapat diunduh.</span>
            </div>
            @if ($canRetry)
                <form method="POST" action="{{ $retryUrl }}" class="mt-3" data-t15-export-retry-form>
                    @csrf
                    <button type="submit" class="btn btn-outline btn-sm">
                        <x-icon name="refresh" :size="16" />
                        Coba ulang export
                    </button>
                </form>
            @else
                <p class="mt-2 text-[0.75rem] text-[var(--text-secondary)]">
                    Hanya Admin yang dapat menjadwalkan ulang export gagal.
                </p>
            @endif
        @elseif (in_array($status, ['queued', 'running'], true))
            <div class="alert alert-info" role="status" aria-live="polite" data-t15-download-preparing>
                <x-icon name="loader" :size="16" />
                <span>File sedang disiapkan. Halaman ini akan menampilkan tautan setelah export berhasil.</span>
            </div>
        @elseif ($downloadState === 'metadata-only')
            <p class="text-[0.8125rem] text-[var(--text-secondary)]" data-t15-download-metadata-only>
                Auditor hanya dapat melihat metadata job. Unduhan tidak tersedia.
            </p>
        @else
            <p class="text-[0.8125rem] text-[var(--text-secondary)]">
                Tautan unduhan belum tersedia untuk status ini.
            </p>
        @endif
    </div>

    <p class="mt-3 text-[0.75rem] text-[var(--text-secondary)]">
        Retry hanya untuk export <span class="font-semibold">gagal</span>; antre/berjalan tidak dapat di-retry.
        Unduhan selalu memeriksa ulang izin, status, dan masa berlaku.
    </p>
</section>
