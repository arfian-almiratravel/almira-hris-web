@php
    $title = $title ?? 'Clock in/out';
    $breadcrumbs = $breadcrumbs ?? [];
    $flash = array_merge(['status' => [], 'error' => null, 'warning' => null], $flash ?? []);
    $employee = $employee ?? null;
    $employees = $employees ?? [];
    $shift = $shift ?? null;
    $lastEvent = $lastEvent ?? null;
    $can = array_merge(['clock_in' => false, 'clock_out' => false], $can ?? []);
    $errors = (array) ($errors ?? []);
    $old = (array) ($old ?? []);
    $locked = (bool) ($locked ?? false);
    $loading = (bool) ($loading ?? false);
    $denied = (bool) ($denied ?? false);
    $pageError = $pageError ?? null;
    $timezone = $timezone ?? 'Asia/Jakarta';
    $links = $links ?? [];
    $clientEventId = $clientEventId ?? '';
    $formAction = $formAction ?? url('/attendance/clock');
    $defaultEventType = $defaultEventType ?? 'clock_in';
    $workDateLabel = $workDateLabel ?? (isset($work_date) ? date('d-m-Y', strtotime($work_date)) : '—');

    $hasPageError = is_array($pageError) && count($pageError) > 0;
    $blockingError = $hasPageError && (($pageError['title'] ?? '') !== 'Data telah berubah');

    $employeeOptions = [];
    foreach ($employees as $optionEmployee) {
        $employeeOptions[$optionEmployee['id']] = $optionEmployee['name'].' · '.$optionEmployee['number'];
    }

    $eventTypeOptions = [
        'clock_in' => 'Masuk (clock in)',
        'clock_out' => 'Keluar (clock out)',
    ];

    $selectedEventType = $old['event_type'] ?? $defaultEventType;
    $selectedEmployeeId = $old['employee_id'] ?? ($employee['id'] ?? null);
    $formDisabled = $denied || (! $can['clock_in'] && ! $can['clock_out']);
    $fieldIdMap = [
        'employee_id' => 'employee_id',
        'event_type' => 'event_type',
        'client_event_id' => 'clock-form',
    ];

    $errorCount = collect($errors)->flatten()->count();
@endphp

<div
    class="mx-auto flex max-w-6xl flex-col gap-6"
    data-attendance
    data-attendance-clock
>
    @include('attendance.partials.styles')

    <x-t11.page-header
        eyebrow="Kehadiran"
        :title="$title"
        subtitle="Catat clock in/out tanpa GPS atau biometrik. Server menetapkan waktu otoritatif dan menyimpan IP/user agent."
        :breadcrumbs="$breadcrumbs"
        :meta="'Zona waktu: '.$timezone.' · tanggal kerja mengikuti shift start'"
    >
        <x-slot:actions>
            <a href="{{ $links['index'] ?? url('/attendance') }}" class="btn btn-outline">
                <x-icon name="chevron-left" :size="16" />
                Daftar absensi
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

    @if ($loading)
        <div class="card" aria-busy="true">
            <span class="skeleton block h-5 w-40"></span>
            <span class="skeleton mt-3 block h-4 w-full"></span>
            <span class="skeleton mt-2 block h-4 w-2/3"></span>
            <p class="sr-only" role="status" aria-live="polite">Memuat data clock in/out.</p>
        </div>
    @elseif (! $blockingError)
        @if (! $denied && $employee)
            <section class="card" aria-labelledby="clock-context-heading">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h2 id="clock-context-heading" class="text-[0.9375rem] font-semibold">Konteks kehadiran</h2>
                        <p class="mt-1 text-[0.8125rem] text-[var(--text-secondary)]">
                            {{ $employee['name'] }} · <span class="tabular">{{ $employee['employee_number'] }}</span>
                        </p>
                    </div>
                    <span class="badge badge-neutral">
                        <x-icon name="clock" :size="14" />
                        {{ $workDateLabel }}
                    </span>
                </div>

                <dl class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div>
                        <dt class="text-[0.75rem] text-[var(--text-secondary)]">Jadwal hari ini</dt>
                        <dd class="mt-0.5 text-[0.875rem] font-medium">
                            @if ($shift)
                                {{ $shift['name'] }}
                                <span class="block text-[0.75rem] font-normal text-[var(--text-secondary)] tabular">
                                    {{ $shift['start'] }}–{{ $shift['end'] }} · istirahat {{ $shift['break_minutes'] }}m
                                </span>
                                @if ($shift['spans_next_day'])
                                    <span class="mt-1 inline-flex">
                                        <x-status-badge status="warning" label="Lintas hari" />
                                    </span>
                                @endif
                            @else
                                <span class="text-[var(--text-muted)]">Tidak dijadwalkan</span>
                            @endif
                        </dd>
                    </div>
                    <div>
                        <dt class="text-[0.75rem] text-[var(--text-secondary)]">Event terakhir</dt>
                        <dd class="mt-0.5 text-[0.875rem] font-medium">
                            @if ($lastEvent)
                                {{ $lastEvent['event_type'] === 'clock_out' ? 'Keluar' : 'Masuk' }}
                                <span class="block text-[0.75rem] font-normal text-[var(--text-secondary)]">
                                    {{ $lastEvent['occurred_at_label'] ?? $lastEvent['occurred_at'] ?? '—' }} · {{ $lastEvent['source_label'] ?? $lastEvent['source'] ?? '—' }}
                                </span>
                            @else
                                <span class="text-[var(--text-muted)]">Belum ada event</span>
                            @endif
                        </dd>
                    </div>
                    <div>
                        <dt class="text-[0.75rem] text-[var(--text-secondary)]">Status clock</dt>
                        <dd class="mt-0.5 flex flex-wrap gap-1">
                            <x-status-badge
                                :status="$can['clock_in'] ? 'success' : 'neutral'"
                                :label="$can['clock_in'] ? 'Bisa clock in' : 'Clock in tidak tersedia'"
                            />
                            <x-status-badge
                                :status="$can['clock_out'] ? 'success' : 'neutral'"
                                :label="$can['clock_out'] ? 'Bisa clock out' : 'Clock out tidak tersedia'"
                            />
                        </dd>
                    </div>
                    <div>
                        <dt class="text-[0.75rem] text-[var(--text-secondary)]">Zona waktu</dt>
                        <dd class="mt-0.5 text-[0.875rem] font-medium">{{ $timezone }}</dd>
                    </div>
                </dl>

                @if ($locked)
                    <div class="alert alert-warning mt-4" role="status" data-clock-locked>
                        <x-icon name="shield" :size="18" />
                        <div class="min-w-0">
                            <p class="font-semibold">Periode terkunci</p>
                            <p class="mt-1 text-[0.8125rem]">
                                Koreksi pada periode ini ditolak server (409). Clock in/out tetap dapat dilakukan selama aturan event terpenuhi.
                            </p>
                        </div>
                    </div>
                @endif
            </section>

            <div class="alert alert-info" role="note" data-no-gps>
                <x-icon name="info" :size="18" />
                <div class="min-w-0">
                    <p class="font-semibold">Tanpa GPS, biometrik, atau fingerprint</p>
                    <p class="mt-1 text-[0.8125rem]">
                        R1 hanya mencatat waktu server (UTC), sumber web, IP, dan user agent. Tombol di bawah bekerja tanpa JavaScript;
                        <span class="code">client_event_id</span> membuat retry idempoten sehingga satu submit menghasilkan satu event.
                    </p>
                </div>
            </div>

            @if ($errorCount > 0)
                <x-form-error-summary
                    id="clock-form-errors"
                    :errors="$errors"
                    :field-id-map="$fieldIdMap"
                    :focus-on-mount="true"
                    title="Periksa kembali isian clock"
                />
            @endif

            <form
                id="clock-form"
                method="POST"
                action="{{ $formAction }}"
                class="card flex flex-col gap-4"
                aria-labelledby="clock-form-heading"
                data-clock-form
                data-submit-guard
            >
                @csrf
                <input type="hidden" name="client_event_id" value="{{ $clientEventId }}">

                <div>
                    <h2 id="clock-form-heading" class="text-[1rem] font-semibold">Catat kehadiran</h2>
                    <p class="mt-1 text-[0.8125rem] text-[var(--text-secondary)]">
                        Pilih jenis event lalu kirim. Server menolak clock out tanpa clock in dan clock ganda pada tanggal kerja yang sama.
                    </p>
                </div>

                @if (count($employeeOptions) > 0)
                    <x-form-field
                        name="employee_id"
                        label="Karyawan (on-behalf)"
                        type="select"
                        :value="$selectedEmployeeId"
                        :options="$employeeOptions"
                        :error="$errors['employee_id'] ?? null"
                        help="HR/Admin dapat mencatat atas nama karyawan tenant. Aksi ini diaudit."
                        required
                        :disabled="$formDisabled"
                    />
                @endif

                <x-form-field
                    name="event_type"
                    label="Jenis absensi"
                    type="select"
                    :value="$selectedEventType"
                    :options="$eventTypeOptions"
                    :error="$errors['event_type'] ?? null"
                    help="Satu clock in dan satu clock out per tanggal kerja/shift."
                    required
                    :disabled="$formDisabled"
                />

                <p class="field-help">
                    <x-icon name="clock" :size="14" class="inline align-[-2px]" />
                    Waktu otoritatif ditetapkan server (now UTC); input klien tidak dipakai sebagai waktu kehadiran.
                </p>

                <div class="flex flex-wrap items-center gap-2">
                    <button
                        type="submit"
                        class="btn btn-primary"
                        @if ($formDisabled) disabled aria-disabled="true" @endif
                    >
                        <x-icon name="check-circle" :size="16" />
                        Catat absensi
                    </button>
                    <a href="{{ $links['index'] ?? url('/attendance') }}" class="btn btn-outline">Kembali</a>
                </div>

                <p class="sr-only" role="status" aria-live="polite">Formulir clock siap dikirim.</p>
            </form>
        @elseif ($denied)
            {{-- Error card above is the only content for denied roles. --}}
        @endif
    @endif
</div>
