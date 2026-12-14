@php
    $correction = $correction ?? [];
    $approvalTimeline = $approvalTimeline ?? [];
    $lock = $lock ?? null;
    $can = array_merge(['view_timeline' => false], $can ?? []);
    $flash = array_merge(['status' => [], 'error' => null, 'warning' => null], $flash ?? []);
    $breadcrumbs = $breadcrumbs ?? [];
    $denied = (bool) ($denied ?? false);
    $pageError = $pageError ?? null;
    $links = $links ?? [];
    $timezone = $timezone ?? 'Asia/Jakarta';
    $expectedVersion = $expectedVersion ?? ($correction['version'] ?? null);
    $submitAction = $submitAction ?? '#';
    $clientEventId = $clientEventId ?? '';
    $title = $title ?? 'Detail koreksi';

    $hasPageError = is_array($pageError) && count($pageError) > 0;

    $correctionStatuses = [
        'draft' => ['tone' => 'neutral', 'label' => 'Draft', 'note' => 'Draft dapat diedit lalu diajukan ulang.'],
        'submitted' => ['tone' => 'warning', 'label' => 'Diajukan', 'note' => 'Menunggu approval T12; event absensi belum berubah.'],
        'pending' => ['tone' => 'warning', 'label' => 'Menunggu', 'note' => 'Menunggu keputusan approver T12; event absensi belum berubah.'],
        'approved' => ['tone' => 'success', 'label' => 'Disetujui', 'note' => 'Koreksi disetujui dan diterapkan sebagai event baru; event asli tetap.'],
        'rejected' => ['tone' => 'danger', 'label' => 'Ditolak', 'note' => 'Koreksi ditolak; event absensi asli tidak berubah.'],
        'applied' => ['tone' => 'success', 'label' => 'Diterapkan', 'note' => 'Koreksi sudah diterapkan sebagai event baru; event asli immutable.'],
        'cancelled' => ['tone' => 'neutral', 'label' => 'Dibatalkan', 'note' => 'Approval dibatalkan; draft dapat diperbaiki lalu diajukan ulang.'],
    ];

    $statusValue = $correction['status'] ?? 'draft';
    $status = $correctionStatuses[$statusValue] ?? $correctionStatuses['draft'];

    $oldValues = (array) ($correction['old_values'] ?? []);
    $newValues = (array) ($correction['new_values'] ?? []);

    $comparison = [
        ['key' => 'clock_in', 'label' => 'Clock in', 'old' => $oldValues['clock_in'] ?? '—', 'new' => $newValues['clock_in'] ?? '—'],
        ['key' => 'clock_out', 'label' => 'Clock out', 'old' => $oldValues['clock_out'] ?? '—', 'new' => $newValues['clock_out'] ?? '—'],
        ['key' => 'status', 'label' => 'Status kehadiran', 'old' => $oldValues['status'] ?? '—', 'new' => $newValues['status'] ?? '—'],
    ];
@endphp

<div
    class="mx-auto flex max-w-5xl flex-col gap-6"
    data-attendance
    data-attendance-correction-detail
    data-correction-screen="show"
    data-correction-status="{{ $statusValue }}"
>
    @include('attendance.partials.styles')

    <x-t11.page-header
        eyebrow="Kehadiran · Koreksi"
        :title="$title"
        :subtitle="$status['note']"
        :breadcrumbs="$breadcrumbs"
        :meta="'Zona waktu: '.$timezone"
    >
        <x-slot:actions>
            <x-status-badge :status="$status['tone']" :label="$status['label']" />
            <a href="{{ $links['correction'] ?? url('/attendance/corrections/create') }}" class="btn btn-outline">
                <x-icon name="chevron-left" :size="16" />
                Kembali
            </a>
        </x-slot:actions>
    </x-t11.page-header>

    <x-t11.flash :flash="$flash" />

    @if ($hasPageError)
        @include('attendance.partials.page-error', [
            'pageError' => $pageError,
            'denied' => $denied,
            'title' => 'Gagal memuat data',
        ])
    @endif

    @if (! $denied)
        @if ($statusValue === 'draft')
            <div class="alert alert-info" role="status">
                <x-icon name="info" :size="18" />
                <div class="min-w-0">
                    <p class="font-semibold">Draft belum diajukan</p>
                    <p class="mt-1 text-[0.8125rem]">
                        Draft dapat diedit, atau langsung diajukan. Submit membuat koreksi <span class="font-medium">submitted</span>
                        dan approval T12 secara atomik; tanpa approver sah → 409, tanpa correction parsial.
                    </p>
                </div>
            </div>
        @elseif (in_array($statusValue, ['submitted', 'pending'], true))
            <div class="alert alert-warning" role="status">
                <x-icon name="clock" :size="18" />
                <div class="min-w-0">
                    <p class="font-semibold">Menunggu approval</p>
                    <p class="mt-1 text-[0.8125rem]">Keputusan dilakukan di approval T12. Halaman ini tidak menyediakan tombol approve/reject.</p>
                </div>
            </div>
        @elseif (in_array($statusValue, ['approved', 'applied'], true))
            <div class="alert alert-success" role="status">
                <x-icon name="check-circle" :size="18" />
                <div class="min-w-0">
                    <p class="font-semibold">Koreksi diterapkan</p>
                    <p class="mt-1 text-[0.8125rem]">Event absensi baru dibuat dengan <span class="code">source=correction</span>; event asli tidak diubah atau dihapus.</p>
                </div>
            </div>
        @elseif ($statusValue === 'rejected')
            <div class="alert alert-danger" role="status">
                <x-icon name="x-circle" :size="18" />
                <div class="min-w-0">
                    <p class="font-semibold">Koreksi ditolak</p>
                    <p class="mt-1 text-[0.8125rem]">Tidak ada event baru dan event absensi asli tidak berubah.</p>
                </div>
            </div>
        @elseif ($statusValue === 'cancelled')
            <div class="alert alert-warning" role="status">
                <x-icon name="alert" :size="18" />
                <div class="min-w-0">
                    <p class="font-semibold">Koreksi dibatalkan</p>
                    <p class="mt-1 text-[0.8125rem]">Approval T12 dibatalkan. Draft dapat diperbaiki lalu diajukan ulang.</p>
                </div>
            </div>
        @endif

        <section class="card" aria-labelledby="correction-summary-heading">
            <h2 id="correction-summary-heading" class="text-[0.9375rem] font-semibold">Ringkasan koreksi</h2>

            <dl class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <div>
                    <dt class="text-[0.75rem] text-[var(--text-secondary)]">Karyawan</dt>
                    <dd class="mt-0.5 text-[0.875rem] font-medium">
                        {{ $correction['employee']['name'] ?? '—' }}
                        <span class="block text-[0.75rem] font-normal text-[var(--text-secondary)] tabular">
                            {{ $correction['employee']['employee_number'] ?? '—' }}
                        </span>
                    </dd>
                </div>
                <div>
                    <dt class="text-[0.75rem] text-[var(--text-secondary)]">Tanggal kerja</dt>
                    <dd class="mt-0.5 text-[0.875rem] font-medium tabular">{{ $correction['work_date_label'] ?? $correction['work_date'] ?? '—' }}</dd>
                </div>
                <div>
                    <dt class="text-[0.75rem] text-[var(--text-secondary)]">Jenis koreksi</dt>
                    <dd class="mt-0.5 text-[0.875rem] font-medium">{{ $correction['correction_type_label'] ?? $correction['correction_type'] ?? '—' }}</dd>
                </div>
                <div>
                    <dt class="text-[0.75rem] text-[var(--text-secondary)]">Status</dt>
                    <dd class="mt-0.5"><x-status-badge :status="$status['tone']" :label="$status['label']" /></dd>
                </div>
                <div>
                    <dt class="text-[0.75rem] text-[var(--text-secondary)]">Diminta oleh</dt>
                    <dd class="mt-0.5 text-[0.875rem] font-medium">{{ $correction['requested_by'] ?? '—' }}</dd>
                </div>
                <div>
                    <dt class="text-[0.75rem] text-[var(--text-secondary)]">Disetujui oleh</dt>
                    <dd class="mt-0.5 text-[0.875rem] font-medium">{{ $correction['approved_by'] ?? '—' }}</dd>
                </div>
                <div>
                    <dt class="text-[0.75rem] text-[var(--text-secondary)]">Event asal</dt>
                    <dd class="mt-0.5 text-[0.75rem] code">{{ $correction['attendance_event_id'] ?? '—' }}</dd>
                </div>
                <div>
                    <dt class="text-[0.75rem] text-[var(--text-secondary)]">Versi</dt>
                    <dd class="mt-0.5 text-[0.875rem] font-medium tabular">{{ $correction['version'] ?? '—' }}</dd>
                </div>
                <div>
                    <dt class="text-[0.75rem] text-[var(--text-secondary)]">Diperbarui</dt>
                    <dd class="mt-0.5 text-[0.875rem] font-medium tabular">{{ $correction['updated_at'] ?? '—' }}</dd>
                </div>
            </dl>
        </section>

        <section class="card" aria-labelledby="correction-compare-heading">
            <h2 id="correction-compare-heading" class="text-[0.9375rem] font-semibold">Nilai lama vs nilai baru</h2>
            <p class="mt-1 text-[0.75rem] text-[var(--text-secondary)]">
                Hanya jam/status absensi yang ditampilkan; data pribadi sensitif dan penggajian tidak termasuk di halaman ini.
            </p>

            <div class="table-scroll mt-3" role="region" aria-label="Perbandingan nilai koreksi" tabindex="0">
                <table class="data-table">
                    <caption class="sr-only">Nilai lama dan nilai baru koreksi absensi</caption>
                    <thead>
                        <tr>
                            <th scope="col">Field</th>
                            <th scope="col">Nilai lama</th>
                            <th scope="col">Nilai baru</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($comparison as $row)
                            <tr>
                                <th scope="row">{{ $row['label'] }}</th>
                                <td class="tabular">{{ $row['old'] }}</td>
                                <td class="tabular font-medium">{{ $row['new'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        <section class="card" aria-labelledby="correction-reason-heading">
            <h2 id="correction-reason-heading" class="text-[0.9375rem] font-semibold">Alasan koreksi</h2>
            <p class="mt-2 whitespace-pre-line text-[0.875rem] leading-relaxed">{{ $correction['reason'] ?? '—' }}</p>
        </section>

        @if ($lock && ($lock['status'] ?? null) === 'locked')
            <div class="alert alert-warning" role="status" data-correction-lock>
                <x-icon name="shield" :size="18" />
                <div class="min-w-0">
                    <p class="font-semibold">Periode terkunci</p>
                    <p class="mt-1 text-[0.8125rem]">
                        {{ date('d-m-Y', strtotime($lock['period_start'])) }} – {{ date('d-m-Y', strtotime($lock['period_end'])) }}
                        terkunci. Koreksi baru ke periode ini ditolak server (409).
                    </p>
                </div>
            </div>
        @endif

        @if (($can['view_timeline'] ?? false) && count($approvalTimeline) > 0)
            @include('attendance.partials.approval-timeline', [
                'steps' => $approvalTimeline,
                'title' => 'Riwayat approval',
                'scopeNote' => 'Detail ini hanya terlihat oleh pemohon, atasan terkait, dan HR/Admin. Self-approval selalu ditolak server.',
                'id' => 'correction-timeline',
            ])
        @endif

        @if (! $denied)
            <div class="flex flex-wrap items-center gap-2">
                @if ($statusValue === 'draft')
                    <a href="{{ $links['correction'] ?? url('/attendance/corrections/create') }}" class="btn btn-secondary" data-correction-edit>
                        <x-icon name="file" :size="16" />
                        Ubah draft
                    </a>

                    <form method="POST" action="{{ $submitAction }}" class="inline-flex" data-submit-guard aria-label="Ajukan koreksi ke approval">
                        @csrf
                        <input type="hidden" name="client_event_id" value="{{ $clientEventId }}">
                        <input type="hidden" name="expected_version" value="{{ $expectedVersion }}">
                        <button type="submit" class="btn btn-primary">
                            <x-icon name="check-circle" :size="16" />
                            Ajukan koreksi
                        </button>
                    </form>
                @elseif ($statusValue === 'cancelled')
                    <a href="{{ $links['correction'] ?? url('/attendance/corrections/create') }}" class="btn btn-secondary" data-correction-edit>
                        <x-icon name="file" :size="16" />
                        Perbaiki draft
                    </a>
                @endif

                <a href="{{ $links['index'] ?? url('/attendance') }}" class="btn btn-outline">Kembali ke daftar absensi</a>
            </div>
        @endif
    @endif
</div>
