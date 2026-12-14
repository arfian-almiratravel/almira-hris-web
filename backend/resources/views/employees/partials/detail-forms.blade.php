@php
    $employee = $employee ?? [];
    $can = $can ?? [];
    $forms = $forms ?? [];
    $orgRefs = $orgRefs ?? [];
    $inviteOptions = $inviteOptions ?? ['role' => 'Employee', 'expires_in_hours' => 72];
    $account = $account ?? null;
    $archiveBlocked = $archiveBlocked ?? false;
    $inviteConflict = $inviteConflict ?? false;

    $employeeId = $employee['id'] ?? '';
    $archive = $forms['archive'] ?? [];
    $assignment = $forms['assignment'] ?? [];
    $invite = $forms['invite'] ?? [];

    $archiveErrors = $archive['errors'] ?? [];
    $assignmentErrors = $assignment['errors'] ?? [];
    $inviteErrors = $invite['errors'] ?? [];

    $toOptions = function (array $items): array {
        $options = [];
        foreach ($items as $item) {
            if (isset($item['id'], $item['label'])) {
                $options[$item['id']] = $item['label'];
            }
        }

        return $options;
    };

    $unitOptions = $toOptions($orgRefs['org_units'] ?? []);
    $jobOptions = $toOptions($orgRefs['job_positions'] ?? []);
    $levelOptions = $toOptions($orgRefs['job_levels'] ?? []);
    $gradeOptions = $toOptions($orgRefs['grades'] ?? []);
    $managerOptions = $toOptions($orgRefs['managers'] ?? []);

    $archiveFieldMap = [
        'reason' => 'archive_reason',
        'effective_date' => 'archive_effective_date',
        'confirm' => 'archive_confirm',
        'version' => 'archive_version',
    ];
    $assignmentFieldMap = [
        'version' => 'assignment_version',
        'effective_from' => 'assignment_effective_from',
        'effective_to' => 'assignment_effective_to',
        'org_unit_id' => 'assignment_org_unit_id',
        'job_position_id' => 'assignment_job_position_id',
        'job_level_id' => 'assignment_job_level_id',
        'grade_id' => 'assignment_grade_id',
        'manager_employee_id' => 'assignment_manager_employee_id',
        'reason' => 'assignment_reason',
    ];
    $inviteFieldMap = [
        'email' => 'invite_email',
        'resend' => 'invite_resend',
    ];

    $isTerminated = ($employee['status']['value'] ?? null) === 'terminated';
    $invitationExists = is_array($account) && ! empty($account['invitation_id']);
    $showAccountSection = is_array($account) || ($can['invite'] ?? false);
@endphp

<div class="flex flex-col gap-6">
    {{-- Archive ---------------------------------------------------------- --}}
    <section id="archive-card" class="card scroll-mt-6" aria-labelledby="archive-heading">
        <div class="flex flex-wrap items-start justify-between gap-2">
            <div>
                <h2 id="archive-heading" class="text-[1rem] font-semibold">Arsipkan karyawan</h2>
                <p class="mt-1 text-[0.8125rem] text-[var(--text-secondary)]">
                    Arsip berarti status <span class="font-medium text-[var(--text-primary)]">terminated</span> dan
                    menutup assignment aktif pada tanggal efektif. Tidak ada penghapusan permanen.
                </p>
            </div>
            <span class="badge badge-danger">
                <x-icon name="alert" :size="14" />
                Tindakan sensitif
            </span>
        </div>

        @if ($archiveBlocked)
            <div class="mt-4">
                <x-error-state
                    title="Arsip diblokir"
                    description="Karyawan masih menjadi atasan langsung beberapa karyawan aktif. Pindahkan bawahan terlebih dahulu sebelum mengarsipkan."
                />
            </div>
        @elseif (! ($can['archive'] ?? false))
            <p class="mt-4 rounded-[var(--radius-card-inner)] border border-[var(--border)] bg-[var(--surface-subtle)] px-4 py-3 text-[0.8125rem] text-[var(--text-secondary)]">
                <x-icon name="shield" :size="15" class="inline align-[-2px]" />
                Arsip dinonaktifkan untuk peran/status ini. Server tetap menolak permintaan tanpa izin.
            </p>
        @else
            <form id="archive-form" method="post" action="{{ url('/employees/' . $employeeId . '/archive') }}" class="mt-4 space-y-4" data-submit-guard>
                @csrf
                <input type="hidden" id="archive_version" name="version" value="{{ $archive['version'] ?? ($employee['version'] ?? '') }}">

                <x-form-error-summary
                    id="archive-form-errors"
                    :errors="$archiveErrors"
                    :field-id-map="$archiveFieldMap"
                    title="Periksa formulir arsip"
                />

                <x-form-field
                    label="Alasan arsip"
                    name="reason"
                    id="archive_reason"
                    type="textarea"
                    :value="$archive['reason'] ?? ''"
                    :error="$archiveErrors['reason'] ?? null"
                    :required="true"
                    :rows="3"
                    help="Maksimal 200 karakter. Alasan dicatat pada audit."
                    :input-attributes="['maxlength' => 200]"
                />

                <x-form-field
                    label="Tanggal efektif"
                    name="effective_date"
                    id="archive_effective_date"
                    type="date"
                    :value="$archive['effective_date'] ?? ''"
                    :error="$archiveErrors['effective_date'] ?? null"
                    :required="true"
                    help="Hari kerja terakhir; tidak boleh melewati hari ini (waktu tenant)."
                />

                <div class="field">
                    <label for="archive_confirm" class="flex items-start gap-2 text-[0.875rem] text-[var(--text-primary)]">
                        <input
                            id="archive_confirm"
                            name="confirm"
                            type="checkbox"
                            value="1"
                            class="mt-0.5 h-5 w-5 flex-shrink-0 rounded-[6px] border border-[var(--border)]"
                            required
                            @checked(! empty($archive['confirm']))
                            @if (! empty($archiveErrors['confirm'])) aria-describedby="archive_confirm-error" aria-invalid="true" @endif
                        >
                        <span>Saya memahami status karyawan akan menjadi terminated dan assignment aktif ditutup.</span>
                    </label>
                    @if (! empty($archiveErrors['confirm']))
                        <div class="space-y-1" id="archive_confirm-error">
                            @foreach ((array) $archiveErrors['confirm'] as $message)
                                <p class="field-error">
                                    <x-icon name="alert" :size="14" />
                                    <span>{{ $message }}</span>
                                </p>
                            @endforeach
                        </div>
                    @endif
                </div>

                <div class="flex flex-wrap items-center gap-2 pt-1">
                    <button type="submit" class="btn btn-danger" data-busy-label="Memproses arsip…">
                        <x-icon name="alert" :size="16" />
                        Arsipkan karyawan
                    </button>
                    <span class="text-[0.75rem] text-[var(--text-secondary)]">Formulir dapat dikirim tanpa JavaScript.</span>
                </div>
            </form>
        @endif
    </section>

    {{-- Assignment ------------------------------------------------------- --}}
    <section id="assignment-card" class="card scroll-mt-6" aria-labelledby="assignment-heading">
        <div class="flex flex-wrap items-start justify-between gap-2">
            <div>
                <h2 id="assignment-heading" class="text-[1rem] font-semibold">Assignment / transfer baru</h2>
                <p class="mt-1 text-[0.8125rem] text-[var(--text-secondary)]">
                    Assignment lama ditutup dan assignment baru dibuka dalam satu transaksi. Riwayat tidak diedit.
                </p>
            </div>
            <span class="badge badge-neutral">
                <x-icon name="queue" :size="14" />
                Efektif bertanggal
            </span>
        </div>

        @if ($isTerminated)
            <div class="mt-4 rounded-[var(--radius-card-inner)] border border-[var(--border)] bg-[var(--surface-subtle)] px-4 py-3 text-[0.8125rem] text-[var(--text-secondary)]">
                <x-icon name="shield" :size="15" class="inline align-[-2px]" />
                Karyawan terminated tidak dapat menerima assignment baru.
            </div>
        @elseif (! ($can['assign'] ?? false))
            <p class="mt-4 rounded-[var(--radius-card-inner)] border border-[var(--border)] bg-[var(--surface-subtle)] px-4 py-3 text-[0.8125rem] text-[var(--text-secondary)]">
                <x-icon name="shield" :size="15" class="inline align-[-2px]" />
                Assignment dinonaktifkan untuk peran/status ini.
            </p>
        @else
            <form id="assignment-form" method="post" action="{{ url('/employees/' . $employeeId . '/assignments') }}" class="mt-4 space-y-4" data-submit-guard>
                @csrf
                <input type="hidden" id="assignment_version" name="version" value="{{ $assignment['version'] ?? ($employee['version'] ?? '') }}">

                <x-form-error-summary
                    id="assignment-form-errors"
                    :errors="$assignmentErrors"
                    :field-id-map="$assignmentFieldMap"
                    title="Periksa formulir assignment"
                />

                <div class="grid gap-4 sm:grid-cols-2">
                    <x-form-field
                        label="Efektif mulai"
                        name="effective_from"
                        id="assignment_effective_from"
                        type="date"
                        :value="$assignment['effective_from'] ?? ''"
                        :error="$assignmentErrors['effective_from'] ?? null"
                        :required="true"
                        help="Tidak boleh sebelum hari ini (waktu tenant)."
                    />
                    <x-form-field
                        label="Efektif sampai"
                        name="effective_to"
                        id="assignment_effective_to"
                        type="date"
                        :value="$assignment['effective_to'] ?? ''"
                        :error="$assignmentErrors['effective_to'] ?? null"
                        help="Opsional; harus setelah tanggal mulai."
                    />
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <x-form-field
                        label="Unit organisasi"
                        name="org_unit_id"
                        id="assignment_org_unit_id"
                        type="select"
                        :value="$assignment['org_unit_id'] ?? ''"
                        :options="$unitOptions"
                        :error="$assignmentErrors['org_unit_id'] ?? null"
                        :required="true"
                        placeholder="— Pilih unit —"
                    />
                    <x-form-field
                        label="Jabatan"
                        name="job_position_id"
                        id="assignment_job_position_id"
                        type="select"
                        :value="$assignment['job_position_id'] ?? ''"
                        :options="$jobOptions"
                        :error="$assignmentErrors['job_position_id'] ?? null"
                        :required="true"
                        placeholder="— Pilih jabatan —"
                    />
                    <x-form-field
                        label="Job level"
                        name="job_level_id"
                        id="assignment_job_level_id"
                        type="select"
                        :value="$assignment['job_level_id'] ?? ''"
                        :options="$levelOptions"
                        :error="$assignmentErrors['job_level_id'] ?? null"
                        placeholder="— Tanpa level —"
                    />
                    <x-form-field
                        label="Grade"
                        name="grade_id"
                        id="assignment_grade_id"
                        type="select"
                        :value="$assignment['grade_id'] ?? ''"
                        :options="$gradeOptions"
                        :error="$assignmentErrors['grade_id'] ?? null"
                        placeholder="— Tanpa grade —"
                    />
                    <x-form-field
                        label="Atasan langsung"
                        name="manager_employee_id"
                        id="assignment_manager_employee_id"
                        type="select"
                        :value="$assignment['manager_employee_id'] ?? ''"
                        :options="$managerOptions"
                        :error="$assignmentErrors['manager_employee_id'] ?? null"
                        placeholder="— Tanpa atasan —"
                        help="Tidak boleh diri sendiri atau menimbulkan siklus."
                    />
                </div>

                <x-form-field
                    label="Alasan transfer"
                    name="reason"
                    id="assignment_reason"
                    type="textarea"
                    :value="$assignment['reason'] ?? ''"
                    :error="$assignmentErrors['reason'] ?? null"
                    :required="true"
                    :rows="3"
                    help="Maksimal 200 karakter."
                    :input-attributes="['maxlength' => 200]"
                />

                <div class="flex flex-wrap items-center gap-2 pt-1">
                    <button type="submit" class="btn btn-secondary" data-busy-label="Menyimpan…">
                        <x-icon name="check" :size="16" />
                        Simpan assignment
                    </button>
                    <span class="text-[0.75rem] text-[var(--text-secondary)]">Konflik versi akan ditolak server (409).</span>
                </div>
            </form>
        @endif
    </section>

    {{-- Account / invitation -------------------------------------------- --}}
    @if ($showAccountSection)
        <section id="invite-card" class="card scroll-mt-6" aria-labelledby="invite-heading">
            <div class="flex flex-wrap items-start justify-between gap-2">
                <div>
                    <h2 id="invite-heading" class="text-[1rem] font-semibold">Akun &amp; undangan</h2>
                    <p class="mt-1 text-[0.8125rem] text-[var(--text-secondary)]">
                        Undangan dikirim eksplisit; role selalu Employee dan token tidak pernah ditampilkan.
                    </p>
                </div>
                @if (is_array($account))
                    <x-status-badge
                        :status="$account['status']['tone'] ?? 'neutral'"
                        :label="$account['status']['label'] ?? 'Tidak diketahui'"
                    />
                @endif
            </div>

            @if (is_array($account))
                <dl class="mt-4 grid gap-4 sm:grid-cols-2">
                    <div class="min-w-0">
                        <dt class="text-[0.75rem] font-semibold uppercase tracking-wide text-[var(--text-muted)]">Email login</dt>
                        <dd class="mt-0.5 break-words text-[0.875rem] text-[var(--text-primary)]">{{ $account['login_email'] ?? '—' }}</dd>
                    </div>
                    <div class="min-w-0">
                        <dt class="text-[0.75rem] font-semibold uppercase tracking-wide text-[var(--text-muted)]">Status membership</dt>
                        <dd class="mt-0.5 text-[0.875rem] text-[var(--text-primary)]">{{ $account['membership_status'] ?? '—' }}</dd>
                    </div>
                    <div class="min-w-0">
                        <dt class="text-[0.75rem] font-semibold uppercase tracking-wide text-[var(--text-muted)]">Status undangan</dt>
                        <dd class="mt-0.5 text-[0.875rem] text-[var(--text-primary)]">{{ $account['invitation_status'] ?? 'Belum ada undangan' }}</dd>
                    </div>
                    <div class="min-w-0">
                        <dt class="text-[0.75rem] font-semibold uppercase tracking-wide text-[var(--text-muted)]">Berlaku hingga</dt>
                        <dd class="mt-0.5 text-[0.875rem] text-[var(--text-primary)]">
                            @if (! empty($account['invitation_expires_at']))
                                {{ \Illuminate\Support\Carbon::parse($account['invitation_expires_at'])->format('d-m-Y H:i') }}
                            @else
                                <span class="text-[var(--text-muted)]">—</span>
                            @endif
                        </dd>
                    </div>
                </dl>
            @endif

            @if ($inviteConflict)
                <div class="mt-4">
                    <x-error-state
                        title="Undangan tidak dapat dikirim"
                        description="Karyawan sudah memiliki akun aktif. Perubahan akun ditangani melalui alur akun, bukan pengiriman ulang undangan."
                    />
                </div>
            @elseif ($can['invite'] ?? false)
                <form id="invite-form" method="post" action="{{ url('/employees/' . $employeeId . '/invitations') }}" class="mt-4 space-y-4" data-submit-guard>
                    @csrf

                    <x-form-error-summary
                        id="invite-form-errors"
                        :errors="$inviteErrors"
                        :field-id-map="$inviteFieldMap"
                        title="Periksa formulir undangan"
                    />

                    <x-form-field
                        label="Email login"
                        name="email"
                        id="invite_email"
                        type="email"
                        :value="$invite['email'] ?? ''"
                        :error="$inviteErrors['email'] ?? null"
                        :required="true"
                        autocomplete="email"
                        help="Email identitas akun (lowercase). Bukan email pribadi."
                        :input-attributes="['maxlength' => 190, 'autocapitalize' => 'none', 'spellcheck' => 'false']"
                    />

                    @if ($invitationExists)
                        <div class="field">
                            <label for="invite_resend" class="flex items-start gap-2 text-[0.875rem] text-[var(--text-primary)]">
                                <input
                                    id="invite_resend"
                                    name="resend"
                                    type="checkbox"
                                    value="1"
                                    class="mt-0.5 h-5 w-5 flex-shrink-0 rounded-[6px] border border-[var(--border)]"
                                    @checked(! empty($invite['resend']))
                                >
                                <span>Kirim ulang undangan. Token lama dicabut dan berlaku {{ $inviteOptions['expires_in_hours'] ?? 72 }} jam.</span>
                            </label>
                        </div>
                    @endif

                    <div class="flex flex-wrap items-center gap-2 pt-1">
                        <button type="submit" class="btn btn-secondary" data-busy-label="Mengirim…">
                            <x-icon name="user" :size="16" />
                            {{ $invitationExists ? 'Kirim ulang undangan' : 'Kirim undangan' }}
                        </button>
                        <span class="text-[0.75rem] text-[var(--text-secondary)]">Role: {{ $inviteOptions['role'] ?? 'Employee' }}.</span>
                    </div>
                </form>

                @if (($can['revoke_invite'] ?? false) && $invitationExists)
                    <form
                        id="revoke-invite-form"
                        method="post"
                        action="{{ url('/employees/' . $employeeId . '/invitations/' . $account['invitation_id'] . '/revoke') }}"
                        class="mt-4 border-t border-[var(--border)] pt-4"
                        data-submit-guard
                    >
                        @csrf
                        <p class="text-[0.8125rem] text-[var(--text-secondary)]">Cabut undangan aktif jika salah kirim. Tindakan ini dicatat pada audit.</p>
                        <button type="submit" class="btn btn-danger-ghost btn-sm mt-2" data-busy-label="Mencabut…">
                            <x-icon name="trash" :size="15" />
                            Cabut undangan
                        </button>
                    </form>
                @endif
            @else
                <p class="mt-4 rounded-[var(--radius-card-inner)] border border-[var(--border)] bg-[var(--surface-subtle)] px-4 py-3 text-[0.8125rem] text-[var(--text-secondary)]">
                    <x-icon name="shield" :size="15" class="inline align-[-2px]" />
                    Pengiriman undangan tidak tersedia untuk peran/status ini.
                </p>
            @endif
        </section>
    @endif
</div>
