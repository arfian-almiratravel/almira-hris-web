@php
    $title = $title ?? 'Absensi';
    $active = $active ?? 'attendance';
    $breadcrumbs = $breadcrumbs ?? [];
    $flash = array_merge(['status' => [], 'error' => null, 'warning' => null], $flash ?? []);
    $table = $table ?? ['columns' => [], 'rows' => [], 'pagination' => null, 'loading' => false, 'error' => null, 'empty' => null];
    $filters = $filters ?? [];
    $filterFields = $filterFields ?? [];
    $hiddenFilterFields = $hiddenFilterFields ?? [];
    $kpi = array_merge([
        'total' => 0, 'on_time' => 0, 'late' => 0, 'absent' => 0,
        'incomplete' => 0, 'off' => 0, 'period_label' => '—', 'timezone' => 'Asia/Jakarta',
    ], $kpi ?? []);
    $timezone = $timezone ?? ($kpi['timezone'] ?? null);
    $periodLock = $periodLock ?? null;
    $can = array_merge(['clock' => false, 'correct' => false, 'view_all' => false, 'manage_lock' => false], $can ?? []);
    $emptyState = $emptyState ?? [];
    $links = $links ?? [];
    $denied = (bool) ($denied ?? false);
    $pageError = $pageError ?? null;

    $rows = $table['rows'] ?? [];
    $tableLoading = (bool) ($table['loading'] ?? false);
    $hasPageError = is_array($pageError) && count($pageError) > 0;

    $activeFilterCount = collect(['employee_id', 'org_unit_id', 'status', 'source'])
        ->filter(fn (string $key): bool => ! empty($filters[$key]))
        ->count();

    $showFilteredSummary = ! $tableLoading && ! $hasPageError && ! $denied
        && count($rows) === 0 && $activeFilterCount > 0;

    $clockHref = $links['clock'] ?? url('/attendance/clock');
    $correctHref = $links['correction'] ?? url('/attendance/corrections/create');
    $locksHref = $links['locks'] ?? url('/attendance/period-locks');
    $resetHref = $links['index'] ?? url()->current();

    $metrics = [
        ['key' => 'total', 'label' => 'Total event', 'helper' => 'event absensi'],
        ['key' => 'on_time', 'label' => 'Tepat waktu', 'helper' => 'masuk & keluar sesuai jadwal'],
        ['key' => 'late', 'label' => 'Terlambat', 'helper' => 'masuk setelah jadwal'],
        ['key' => 'absent', 'label' => 'Tidak hadir', 'helper' => 'tanpa event'],
        ['key' => 'incomplete', 'label' => 'Belum lengkap', 'helper' => 'clock in/out tidak lengkap'],
        ['key' => 'off', 'label' => 'Libur', 'helper' => 'tidak dijadwalkan'],
    ];

    $periodLockLabel = null;
    if ($periodLock) {
        $periodLockLabel = date('d-m-Y', strtotime($periodLock['period_start']))
            .' – '.date('d-m-Y', strtotime($periodLock['period_end']));
    }
@endphp

<div
    class="mx-auto flex max-w-6xl flex-col gap-6"
    data-attendance
    data-attendance-index
>
    @include('attendance.partials.styles')

    <x-t11.page-header
        eyebrow="Kehadiran"
        :title="$title"
        subtitle="Pantau event absensi, jadwal versus aktual, durasi, dan status koreksi. Waktu ditampilkan dalam zona waktu tenant."
        :breadcrumbs="$breadcrumbs"
        :meta="$timezone ? 'Zona waktu: '.$timezone : null"
    >
        <x-slot:actions>
            @if ($can['clock'])
                <a href="{{ $clockHref }}" class="btn btn-primary" data-attendance-clock-link>
                    <x-icon name="clock" :size="16" />
                    Clock in/out
                </a>
            @elseif (! $denied)
                <button type="button" class="btn btn-primary" disabled aria-disabled="true" title="Clock in/out tidak tersedia untuk peran atau status ini">
                    <x-icon name="clock" :size="16" />
                    Clock in/out
                </button>
            @endif

            @if ($can['correct'])
                <a href="{{ $correctHref }}" class="btn btn-secondary" data-attendance-correct-link>
                    <x-icon name="file" :size="16" />
                    Ajukan koreksi
                </a>
            @elseif (! $denied)
                <button type="button" class="btn btn-secondary" disabled aria-disabled="true" title="Koreksi dinonaktifkan sesuai izin peran">
                    <x-icon name="file" :size="16" />
                    Ajukan koreksi
                </button>
            @endif

            @if ($can['manage_lock'])
                <a href="{{ $locksHref }}" class="btn btn-outline" data-attendance-locks-link>
                    <x-icon name="shield" :size="16" />
                    Periode lock
                </a>
            @endif
        </x-slot:actions>
    </x-t11.page-header>

    <x-t11.flash :flash="$flash" />

    @if ($denied || $hasPageError)
        @include('attendance.partials.page-error', [
            'pageError' => $pageError,
            'denied' => $denied,
            'title' => 'Gagal memuat data',
        ])
    @else
        <section aria-labelledby="attendance-kpi-heading">
            <div class="flex flex-wrap items-end justify-between gap-2">
                <h2 id="attendance-kpi-heading" class="text-[0.9375rem] font-semibold">Ringkasan kehadiran</h2>
                <p class="text-[0.75rem] text-[var(--text-secondary)]">
                    {{ $kpi['period_label'] }} · Zona waktu {{ $timezone }}
                </p>
            </div>

            <div class="attendance-kpi-grid mt-3" @if ($tableLoading) aria-busy="true" @endif>
                @foreach ($metrics as $metric)
                    <div class="card p-4" data-kpi="{{ $metric['key'] }}">
                        <p class="text-[0.75rem] font-medium text-[var(--text-secondary)]">{{ $metric['label'] }}</p>
                        @if ($tableLoading)
                            <span class="skeleton mt-2 block h-6 w-12" aria-hidden="true"></span>
                        @else
                            <p
                                class="attendance-kpi-value mt-1 text-[1.5rem] text-[var(--text-primary)] tabular"
                                data-kpi-value="{{ $kpi[$metric['key']] ?? 0 }}"
                            >
                                {{ $kpi[$metric['key']] ?? 0 }}
                            </p>
                        @endif
                        <p class="mt-0.5 text-[0.6875rem] text-[var(--text-muted)]">{{ $metric['helper'] }}</p>
                    </div>
                @endforeach
            </div>

            @if ($tableLoading)
                <p class="sr-only" role="status" aria-live="polite">Memuat ringkasan kehadiran.</p>
            @endif
        </section>

        @if ($periodLock && ($periodLock['status'] ?? null) === 'locked')
            <div
                class="alert alert-warning"
                role="status"
                aria-live="polite"
                data-period-lock
                data-period-lock-status="{{ $periodLock['status'] }}"
            >
                <x-icon name="shield" :size="18" />
                <div class="min-w-0">
                    <p class="font-semibold">Periode {{ $periodLockLabel }} terkunci</p>
                    <p class="mt-1 text-[0.8125rem]">
                        Koreksi absensi pada periode ini ditolak server (409), termasuk POST langsung.
                        Clock in/out tetap dapat dilakukan. Hanya Admin/HR yang dapat membuka kunci dengan alasan.
                        @if (! empty($periodLock['locked_at']))
                            Dikunci {{ $periodLock['locked_at'] }}.
                        @endif
                    </p>
                </div>
                <x-status-badge status="warning" label="Terkunci" />
            </div>
        @endif

        @include('attendance.partials.filters', [
            'filterFields' => $filterFields,
            'hiddenFilterFields' => $hiddenFilterFields,
            'action' => $links['index'] ?? url()->current(),
            'resetHref' => $resetHref,
            'timezone' => $timezone,
            'id' => 'attendance-filters',
            'activeFilterCount' => $activeFilterCount,
        ])

        @if ($showFilteredSummary)
            <div
                class="card-inner flex flex-wrap items-center justify-between gap-3 p-4"
                data-filtered-empty
                role="status"
                aria-live="polite"
            >
                <div class="flex min-w-0 items-start gap-2">
                    <x-icon name="filter" :size="18" class="mt-0.5 shrink-0 text-[var(--text-secondary)]" />
                    <div class="min-w-0">
                        <p class="text-[0.8125rem] font-semibold text-[var(--text-primary)]">
                            <span data-active-filter-count>{{ $activeFilterCount }}</span> filter aktif
                        </p>
                        <p class="mt-0.5 text-[0.75rem] text-[var(--text-secondary)]">
                            {{ $emptyState['description'] ?? 'Tidak ada absensi yang cocok dengan filter aktif. Ubah atau reset filter.' }}
                        </p>
                    </div>
                </div>

                <a href="{{ $resetHref }}" class="btn btn-secondary btn-sm" data-filter-reset>
                    <x-icon name="refresh" :size="16" />
                    Reset filter
                </a>
            </div>
        @endif

        <x-t11.data-table
            :table="$table"
            class="attendance-table"
            label="Daftar absensi tenant"
            caption="Daftar absensi dengan tanggal kerja, shift, jadwal, aktual, durasi, status, sumber, koreksi, dan status periode."
        />
    @endif
</div>
