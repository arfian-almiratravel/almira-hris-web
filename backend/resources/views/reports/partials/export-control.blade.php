@php
    $export = $export ?? [];
    $report = $report ?? 'attendance';
    $can = $canExport ?? (bool) ($export['can_request'] ?? false);
    $format = $export['format'] ?? 'csv';
    $jobStatus = $export['job_status'] ?? null;
    $exportId = $export['export_id'] ?? null;
    $expiresAt = $export['expires_at'] ?? null;
    $note = $export['note'] ?? null;
    $action = $export['action'] ?? url('/reports/'.$report.'/exports');
    $jobTone = match ($jobStatus) {
        'queued', 'running' => 'warning',
        'succeeded' => 'success',
        'failed' => 'danger',
        default => 'neutral',
    };
    $jobStatusLabel = match ($jobStatus) {
        'queued' => 'Antre',
        'running' => 'Berjalan',
        'succeeded' => 'Berhasil',
        'failed' => 'Gagal',
        default => $jobStatus ? ucfirst((string) $jobStatus) : null,
    };
@endphp

<section class="card" data-t15-export-control data-export-format="{{ $format }}">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
            <h2 class="text-[0.9375rem] font-semibold">Export laporan</h2>
            <p class="mt-1 text-[0.8125rem] text-[var(--text-secondary)]">
                Format tetap <span class="font-semibold uppercase">{{ $format }}</span>. Kolom tidak dapat diubah
                (bukan report builder) dan field sensitif mengikuti izin server.
            </p>
        </div>

        @if ($jobStatus)
            <x-status-badge :status="$jobTone" :label="$jobStatusLabel" />
        @endif
    </div>

    <div class="mt-3 flex flex-wrap items-center gap-3">
        @if ($can)
            <form method="POST" action="{{ $action }}" data-t15-export-form>
                @csrf
                <input type="hidden" name="report" value="{{ $report }}">
                <input type="hidden" name="format" value="{{ $format }}">
                {{-- One key per rendered form so a double click/retry replays the same export ledger entry. --}}
                <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                <button type="submit" class="btn btn-primary btn-sm">
                    <x-icon name="file" :size="16" />
                    Buat export CSV
                </button>
            </form>
        @else
            <button
                type="button"
                class="btn btn-primary btn-sm"
                disabled
                aria-disabled="true"
                title="Export tidak tersedia untuk peran atau izin ini"
            >
                <x-icon name="file" :size="16" />
                Buat export CSV
            </button>
        @endif

        @if ($exportId)
            <a href="{{ url('/reports/exports/'.$exportId) }}" class="btn btn-outline btn-sm" data-t15-export-status-link>
                Lihat status export
            </a>
        @endif

        <span class="text-[0.75rem] text-[var(--text-secondary)]" data-t15-export-hint>
            Job berjalan di antrean; status dibaca dari backend, bukan dari notifikasi.
            @if ($expiresAt)
                Berlaku sampai {{ $expiresAt }}.
            @endif
        </span>
    </div>

    @if ($note)
        <p class="mt-2 text-[0.75rem] text-[var(--text-secondary)]">{{ $note }}</p>
    @endif
</section>
