@php
    $can = $can ?? [];
    $assignmentHistory = $assignmentHistory ?? [];
    $currentAssignment = $currentAssignment ?? null;
    $currentId = is_array($currentAssignment) ? ($currentAssignment['id'] ?? null) : null;
    $date = function ($value) {
        return $value ? \Illuminate\Support\Carbon::parse($value)->format('d-m-Y') : null;
    };
    $snapshotName = function (array $assignment, string $snapshotKey, string $liveKey): ?string {
        $snapshot = $assignment['snapshots'][$snapshotKey] ?? null;

        if ($snapshot !== null && $snapshot !== '') {
            return $snapshot;
        }

        return $assignment[$liveKey]['name'] ?? null;
    };
@endphp

@if ($can['view_assignment_history'] ?? false)
    <section class="card card-flush" aria-labelledby="assignment-history-heading">
        <div class="flex flex-wrap items-center justify-between gap-2 p-5 md:p-6">
            <div>
                <h2 id="assignment-history-heading" class="text-[1rem] font-semibold">Riwayat assignment</h2>
                <p class="mt-1 text-[0.8125rem] text-[var(--text-secondary)]">
                    Nama unit/jabatan memakai snapshot saat assignment dibuat; perubahan master tidak mengubah riwayat.
                </p>
            </div>
            @if (! empty($assignmentHistory))
                <span class="badge badge-neutral">
                    <x-icon name="clock" :size="14" />
                    {{ count($assignmentHistory) }} periode
                </span>
            @endif
        </div>

        @if (empty($assignmentHistory))
            <div class="border-t border-[var(--border)] px-5 pb-6 md:px-6">
                <x-empty-state
                    title="Belum ada riwayat assignment"
                    description="Assignment awal akan muncul di sini setelah dibuat."
                    icon="clock"
                />
            </div>
        @else
            <div class="table-scroll" role="region" aria-label="Riwayat assignment karyawan" tabindex="0">
                <table class="data-table">
                    <caption class="sr-only">Riwayat assignment efektif karyawan</caption>
                    <thead>
                        <tr>
                            <th scope="col">Periode</th>
                            <th scope="col">Unit</th>
                            <th scope="col">Jabatan</th>
                            <th scope="col">Level / Grade</th>
                            <th scope="col">Atasan</th>
                            <th scope="col">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($assignmentHistory as $assignment)
                            @php
                                $isCurrent = ($currentId !== null && ($assignment['id'] ?? null) === $currentId)
                                    || ($assignment['effective_to'] ?? null) === null;
                                $from = $date($assignment['effective_from'] ?? null);
                                $to = $date($assignment['effective_to'] ?? null);
                                $orgName = $snapshotName($assignment, 'org_unit_name', 'org_unit');
                                $jobName = $snapshotName($assignment, 'job_position_name', 'job_position');
                                $levelName = $snapshotName($assignment, 'job_level_name', 'job_level');
                                $gradeName = $snapshotName($assignment, 'grade_name', 'grade');
                                $managerName = $snapshotName($assignment, 'manager_name', 'manager');
                            @endphp
                            <tr>
                                <th scope="row" class="whitespace-nowrap">
                                    <span class="tabular">{{ $from ?? '—' }}</span>
                                    <span class="text-[var(--text-muted)]" aria-hidden="true">→</span>
                                    <span class="tabular">{{ $isCurrent ? 'Sekarang' : ($to ?? '—') }}</span>
                                </th>
                                <td>{{ $orgName ?? '—' }}</td>
                                <td>{{ $jobName ?? '—' }}</td>
                                <td>
                                    <span class="flex flex-col">
                                        <span>{{ $levelName ?? '—' }}</span>
                                        @if ($gradeName)
                                            <span class="text-[0.75rem] text-[var(--text-secondary)]">{{ $gradeName }}</span>
                                        @endif
                                    </span>
                                </td>
                                <td>{{ $managerName ?? '—' }}</td>
                                <td>
                                    @if ($isCurrent)
                                        <x-status-badge status="success" label="Aktif" />
                                    @else
                                        <x-status-badge status="neutral" label="Selesai" />
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
@endif
