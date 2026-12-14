<?php

namespace App\Domain\Employee;

use App\Domain\Employee\Exceptions\ConflictException;
use App\Models\Employee;
use App\Models\EmployeePrivate;
use App\Models\EmploymentAssignment;
use App\Models\Grade;
use App\Models\IdempotencyRecord;
use App\Models\Invitation;
use App\Models\JobLevel;
use App\Models\JobPosition;
use App\Models\Membership;
use App\Models\OrgUnit;
use App\Models\TenantContext;
use App\Models\User;
use App\Services\Audit\AuditContext;
use App\Services\Audit\AuditService;
use App\Services\Outbox\IdempotencyService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Add-employee wizard (T11 contract §2.4/§3/§3.4).
 *
 * The 4-step draft lives only in the encrypted server session: it is not an
 * employee row, is not audited, and disappears on commit, cancel, or logout.
 * The final commit validates the full draft again, then creates employee +
 * private profile + initial assignment + user/membership subject in one
 * transaction. Invitation/token creation happens afterwards so a mail failure
 * cannot roll back a valid employee (contract §3.4).
 */
final class WizardService
{
    private const SESSION_PREFIX = 'employees.create.draft.';

    private const PERSONAL_FIELDS = [
        'full_name', 'birth_date', 'birth_place', 'gender', 'marital_status', 'religion',
        'nik', 'npwp', 'phone', 'personal_email', 'address',
        'emergency_contact_name', 'emergency_contact_phone',
    ];

    private const EMPLOYMENT_FIELDS = [
        'employee_number', 'join_date', 'status', 'org_unit_id', 'job_position_id',
        'job_level_id', 'grade_id', 'manager_employee_id', 'effective_from', 'effective_to',
    ];

    private const ACCOUNT_FIELDS = ['login_email', 'invite_now', 'role'];

    public function __construct(
        private readonly EmployeeReferenceData $reference,
        private readonly AuditService $audit,
        private readonly IdempotencyService $idempotency,
    ) {}

    /**
     * @return array<string, mixed>|null
     */
    public function draft(Membership $membership): ?array
    {
        $encrypted = session($this->sessionKey($membership));

        if (! is_string($encrypted) || $encrypted === '') {
            return null;
        }

        try {
            $decoded = json_decode(Crypt::decryptString($encrypted), true, 512, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            session()->forget($this->sessionKey($membership));

            return null;
        }

        if (! is_array($decoded)
            || ($decoded['tenant_id'] ?? null) !== $membership->tenant_id
            || ($decoded['membership_id'] ?? null) !== $membership->id) {
            session()->forget($this->sessionKey($membership));

            return null;
        }

        return $decoded;
    }

    /**
     * @return array<string, mixed>
     */
    public function ensureDraft(Membership $membership): array
    {
        $draft = $this->draft($membership) ?? $this->newDraft($membership);

        return $draft;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function saveStep(Membership $membership, int $step, array $data): array
    {
        $draft = $this->ensureDraft($membership);
        $draft['data'] = array_merge($draft['data'], $data);
        $draft['step'] = min(4, $step + 1);
        $draft['completed_steps'] = $this->completedSteps($draft['completed_steps'], $step);
        $draft['review_ready'] = $this->isReviewReady($draft['completed_steps']);
        $draft['updated_at'] = now()->toIso8601String();

        $this->persist($membership, $draft);

        return $draft;
    }

    public function cancel(Membership $membership): void
    {
        session()->forget($this->sessionKey($membership));
    }

    public function replayFor(Membership $membership, string $commitToken): ?Employee
    {
        $record = IdempotencyRecord::query()
            ->where('actor_membership_id', $membership->id)
            ->where('operation', 'employee.create')
            ->where('idempotency_key', $commitToken)
            ->first();

        if (! $record instanceof IdempotencyRecord || ! is_string($record->result_id)) {
            return null;
        }

        $employee = Employee::query()->whereKey($record->result_id)->first();

        return $employee instanceof Employee ? $employee : null;
    }

    public function firstIncompleteStep(array $draft): int
    {
        $completed = $draft['completed_steps'] ?? [];

        foreach ([1, 2, 3] as $step) {
            if (! in_array($step, $completed, true)) {
                return $step;
            }
        }

        return 4;
    }

    /**
     * @return array<int, array{number:int,label:string,description:string,complete:bool,current:bool}>
     */
    public function steps(array $draft, int $current): array
    {
        $definitions = [
            1 => ['Data pribadi', 'Identitas & kontak'],
            2 => ['Kepegawaian', 'Nomor, tanggal, unit'],
            3 => ['Akun & undangan', 'Email login & undangan'],
            4 => ['Review & simpan', 'Ringkasan sebelum commit'],
        ];

        $steps = [];
        $completed = $draft['completed_steps'] ?? [];

        foreach ($definitions as $number => [$label, $description]) {
            $steps[] = [
                'number' => $number,
                'label' => $label,
                'description' => $description,
                'complete' => in_array($number, $completed, true),
                'current' => $number === $current,
            ];
        }

        return $steps;
    }

    /**
     * @return array<string, mixed>
     */
    public function viewData(Membership $membership, int $step, array $draft): array
    {
        $data = $draft['data'] ?? [];
        $employeeId = null;

        return [
            'step' => $step,
            'steps' => $this->steps($draft, $step),
            'draft' => [
                'id' => $draft['id'],
                'step' => $draft['step'],
                'data' => $data,
                'completed_steps' => $draft['completed_steps'],
                'review_ready' => $draft['review_ready'],
                'updated_at' => $draft['updated_at'],
            ],
            'old' => $data,
            'errors' => [],
            'orgRefs' => $this->reference->orgRefs($employeeId),
            'optionSets' => $this->reference->optionSets(),
            'statusOptions' => $this->reference->statusOptions(false),
            'inviteOptions' => ['default' => false, 'role' => 'Employee', 'expires_in_hours' => 72],
            'review' => $step === 4 ? $this->review($draft) : null,
            'commitToken' => $draft['commit_token'],
            'actions' => $this->actions($step),
            'can' => ['submit' => true, 'cancel' => true],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function review(array $draft): array
    {
        $data = $draft['data'] ?? [];
        $refs = $this->reference->orgRefs();

        $label = static function (array $items, ?string $id): ?string {
            if ($id === null) {
                return null;
            }

            foreach ($items as $item) {
                if ($item['id'] === $id) {
                    return $item['label'];
                }
            }

            return null;
        };

        $status = EmployeeReferenceData::STATUS_MAP[$data['status'] ?? ''] ?? null;
        $gender = EmployeeReferenceData::GENDER_LABELS[$data['gender'] ?? ''] ?? null;
        $marital = EmployeeReferenceData::MARITAL_LABELS[$data['marital_status'] ?? ''] ?? null;
        $religion = EmployeeReferenceData::RELIGION_LABELS[$data['religion'] ?? ''] ?? null;

        $item = static fn (string $label, ?string $value, bool $masked = false): array => [
            'label' => $label,
            'value' => $value ?? '—',
            'masked' => $masked,
        ];

        return [
            'sections' => [
                [
                    'title' => 'Data pribadi',
                    'items' => [
                        $item('Nama lengkap', $data['full_name'] ?? null),
                        $item('Tanggal lahir', $this->date($data['birth_date'] ?? null)),
                        $item('Tempat lahir', $data['birth_place'] ?? null),
                        $item('Jenis kelamin', $gender),
                        $item('Status perkawinan', $marital),
                        $item('Agama', $religion),
                        $item('NIK', $data['nik'] ?? null),
                        $item('NPWP', $data['npwp'] ?? null),
                        $item('Telepon', $data['phone'] ?? null),
                        $item('Email pribadi', $data['personal_email'] ?? null),
                        $item('Alamat', $data['address'] ?? null),
                        $item('Kontak darurat', $this->emergency($data)),
                    ],
                ],
                [
                    'title' => 'Data kepegawaian',
                    'items' => [
                        $item('Nomor karyawan', $data['employee_number'] ?? null),
                        $item('Tanggal bergabung', $this->date($data['join_date'] ?? null)),
                        $item('Status', $status['label'] ?? null),
                        $item('Unit organisasi', $label($refs['org_units'], $data['org_unit_id'] ?? null)),
                        $item('Jabatan', $label($refs['job_positions'], $data['job_position_id'] ?? null)),
                        $item('Job level', $label($refs['job_levels'], $data['job_level_id'] ?? null)),
                        $item('Grade', $label($refs['grades'], $data['grade_id'] ?? null)),
                        $item('Atasan langsung', $label($refs['managers'], $data['manager_employee_id'] ?? null)),
                        $item('Efektif mulai', $this->date($data['effective_from'] ?? null)),
                        $item('Efektif sampai', $this->date($data['effective_to'] ?? null)),
                    ],
                ],
                [
                    'title' => 'Akun & undangan',
                    'items' => [
                        $item('Email login', $data['login_email'] ?? null),
                        $item('Peran akun', 'Employee'),
                        $item('Kirim undangan', ! empty($data['invite_now']) ? 'Ya, setelah karyawan dibuat' : 'Tidak'),
                    ],
                ],
            ],
        ];
    }

    /**
     * Validate the merged draft with the full rule set. Returns field => messages.
     *
     * @return array<string, list<string>>
     */
    public function validateDraft(array $draft): array
    {
        $data = $draft['data'] ?? [];
        $today = TenantContext::today();

        $rules = array_merge(
            WizardRules::personalRules($today),
            WizardRules::employmentRules($today),
            WizardRules::accountRules(),
        );

        $validator = Validator::make($data, $rules, WizardRules::messages());

        if ($validator->fails()) {
            return $validator->errors()->toArray();
        }

        $errors = [];

        // Org unit must be effective on the chosen effective date.
        $effectiveFrom = (string) ($data['effective_from'] ?? '');
        $orgUnitId = $data['org_unit_id'] ?? null;

        if ($orgUnitId !== null && $effectiveFrom !== '') {
            $effective = OrgUnit::query()
                ->whereKey($orgUnitId)
                ->whereNull('archived_at')
                ->where('effective_from', '<=', $effectiveFrom)
                ->where(static function ($query) use ($effectiveFrom): void {
                    $query->whereNull('effective_to')->orWhere('effective_to', '>=', $effectiveFrom);
                })
                ->exists();

            if (! $effective) {
                $errors['org_unit_id'][] = 'Unit organisasi tidak efektif pada tanggal efektif.';
            }
        }

        if (! empty($data['job_position_id'])
            && ! JobPosition::query()->whereKey($data['job_position_id'])->whereNull('archived_at')->exists()) {
            $errors['job_position_id'][] = 'Jabatan tidak valid.';
        }

        if (! empty($data['job_level_id'])
            && ! JobLevel::query()->whereKey($data['job_level_id'])->whereNull('archived_at')->exists()) {
            $errors['job_level_id'][] = 'Job level tidak valid.';
        }

        if (! empty($data['grade_id'])
            && ! Grade::query()->whereKey($data['grade_id'])->whereNull('archived_at')->exists()) {
            $errors['grade_id'][] = 'Grade tidak valid.';
        }

        if (! empty($data['manager_employee_id'])
            && ! Employee::query()
                ->whereKey($data['manager_employee_id'])
                ->where('status', 'active')
                ->exists()) {
            $errors['manager_employee_id'][] = 'Atasan tidak valid.';
        }

        return $errors;
    }

    public function stepForField(string $field): int
    {
        if (in_array($field, self::PERSONAL_FIELDS, true)) {
            return 1;
        }

        if (in_array($field, self::EMPLOYMENT_FIELDS, true)) {
            return 2;
        }

        if (in_array($field, self::ACCOUNT_FIELDS, true)) {
            return 3;
        }

        return 1;
    }

    /**
     * @param  array<string, list<string>>  $errors
     */
    public function firstErrorStep(array $errors): int
    {
        $step = 4;

        foreach (array_keys($errors) as $field) {
            $step = min($step, $this->stepForField($field));
        }

        return $step;
    }

    /**
     * @return array{type:string,user?:User,membership?:Membership}
     */
    public function accountStatus(string $email): array
    {
        $email = strtolower(trim($email));

        $user = User::query()->where('email', $email)->first();

        if (! $user instanceof User) {
            return ['type' => 'new'];
        }

        if ($user->status !== 'active') {
            return ['type' => 'inactive_user', 'user' => $user];
        }

        $membership = Membership::query()
            ->where('tenant_id', TenantContext::tenantId())
            ->where('user_id', $user->id)
            ->first();

        if ($membership instanceof Membership) {
            return match ($membership->status) {
                'active' => ['type' => 'active_membership', 'user' => $user, 'membership' => $membership],
                'inactive' => ['type' => 'inactive_membership', 'user' => $user, 'membership' => $membership],
                default => ['type' => 'same_tenant_membership', 'user' => $user, 'membership' => $membership],
            };
        }

        return ['type' => 'reuse_user', 'user' => $user];
    }

    /**
     * @return array{employee:Employee,membership:Membership,invitation:Invitation|null,replayed:bool,invite_failed:bool}
     *
     * @throws ConflictException
     * @throws ValidationException
     */
    public function commit(
        Membership $actor,
        array $draft,
        bool $inviteNow,
        string $commitToken,
        bool $createInvitation = true,
    ): array {
        $data = $draft['data'] ?? [];
        $data['login_email'] = strtolower(trim((string) ($data['login_email'] ?? '')));
        $data['employee_number'] = strtoupper(trim((string) ($data['employee_number'] ?? '')));

        $account = $this->accountStatus($data['login_email']);

        if ($account['type'] === 'inactive_user') {
            throw new ConflictException('Akun global nonaktif; aktifkan lewat T06.');
        }

        if ($account['type'] === 'active_membership') {
            throw new ConflictException('Karyawan sudah memiliki akun aktif.');
        }

        if ($account['type'] === 'inactive_membership') {
            throw new ConflictException('Membership nonaktif; aktifkan lewat T06.');
        }

        if ($account['type'] === 'same_tenant_membership') {
            throw ValidationException::withMessages([
                'login_email' => ['Email sudah terdaftar di tenant ini.'],
            ]);
        }

        $tenantId = (string) TenantContext::tenantId();
        $actorId = (string) $actor->id;

        $result = DB::transaction(function () use ($data, $actorId, $tenantId, $commitToken, $inviteNow): array {
            $begin = $this->idempotency->begin(
                $tenantId,
                $actorId,
                'employee.create',
                $commitToken,
                $this->idempotency->requestHash(['commit_token' => $commitToken]),
            );

            if ($begin['replayed']) {
                $employeeId = $begin['record']->result_id;
                $employee = is_string($employeeId) ? Employee::query()->find($employeeId) : null;

                if (! $employee instanceof Employee) {
                    throw new ConflictException('Commit sebelumnya tidak dapat dipulihkan. Muat ulang directory.');
                }

                $membership = Membership::query()
                    ->where('tenant_id', $tenantId)
                    ->where('employee_id', $employee->id)
                    ->first();

                return [
                    'employee' => $employee,
                    'membership' => $membership,
                    'invitation' => null,
                    'replayed' => true,
                ];
            }

            // Race-safe duplicate check inside the transaction.
            $duplicate = Employee::query()
                ->forTenant($tenantId)
                ->whereRaw('LOWER(employee_number) = ?', [mb_strtolower($data['employee_number'])])
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages([
                    'employee_number' => ['Nomor karyawan wajib dan sudah digunakan di tenant ini.'],
                ]);
            }

            $employee = new Employee;
            $employee->forceFill([
                'tenant_id' => $tenantId,
                'employee_number' => $data['employee_number'],
                'full_name' => $data['full_name'],
                'status' => $data['status'] ?? 'active',
                'join_date' => $data['join_date'] ?? null,
                'end_date' => null,
                'version' => 1,
            ])->save();

            $private = new EmployeePrivate;
            $private->forceFill([
                'tenant_id' => $tenantId,
                'employee_id' => $employee->id,
                'birth_date' => $data['birth_date'] ?? null,
                'birth_place' => $data['birth_place'] ?? null,
                'gender' => $data['gender'] ?? null,
                'marital_status' => $data['marital_status'] ?? null,
                'religion' => $data['religion'] ?? null,
                'nik_encrypted' => $data['nik'] ?? null,
                'npwp_encrypted' => $data['npwp'] ?? null,
                'phone' => $data['phone'] ?? null,
                'email' => $data['personal_email'] ?? null,
                'address' => $data['address'] ?? null,
                'emergency_contact' => $this->emergencyArray($data),
            ])->save();

            $assignment = $this->initialAssignment($tenantId, $employee, $data);

            $account = $this->accountStatus((string) $data['login_email']);

            if (in_array($account['type'], ['inactive_user', 'active_membership', 'inactive_membership'], true)) {
                throw new ConflictException(match ($account['type']) {
                    'inactive_user' => 'Akun global nonaktif; aktifkan lewat T06.',
                    'active_membership' => 'Karyawan sudah memiliki akun aktif.',
                    default => 'Membership nonaktif; aktifkan lewat T06.',
                });
            }

            if ($account['type'] === 'same_tenant_membership') {
                throw ValidationException::withMessages([
                    'login_email' => ['Email sudah terdaftar di tenant ini.'],
                ]);
            }

            $user = $account['user'] ?? $this->createUser((string) $data['full_name'], (string) $data['login_email']);

            $membership = new Membership;
            $membership->forceFill([
                'tenant_id' => $tenantId,
                'user_id' => $user->id,
                'employee_id' => $employee->id,
                'status' => 'invited',
                'joined_at' => null,
            ])->save();
            $membership->syncRoles(['Employee']);

            $this->idempotency->complete($begin['record'], 'employee', $employee->id);

            $this->audit->recordSuccess(new AuditContext(
                action: 'employee.create',
                tenantId: $tenantId,
                actorMembershipId: $actorId,
                entityType: 'employee',
                entityId: $employee->id,
                correlationId: $this->correlationId(),
                changedFields: [
                    'employee_number', 'full_name', 'status', 'join_date', 'org_unit_id',
                    'job_position_id', 'job_level_id', 'grade_id', 'manager_employee_id',
                    'membership_id', 'invite_now',
                ],
                ipAddress: request()->ip(),
                userAgent: request()->userAgent(),
            ));

            return [
                'employee' => $employee,
                'membership' => $membership,
                'assignment' => $assignment,
                'invitation' => null,
                'replayed' => false,
                'invite_now' => $inviteNow,
            ];
        });

        // Invitation/token is created after the employee transaction. A mail
        // failure must not roll back a valid employee (§3.4).
        $invitation = null;
        if (! $result['replayed'] && $inviteNow && $createInvitation) {
            try {
                $invitation = app(InvitationService::class)->issueForMembership(
                    $result['employee'],
                    $result['membership'],
                    (string) $data['login_email'],
                    $actor,
                    false,
                );
            } catch (\Throwable) {
                $invitation = null;
            }
        }

        return [
            'employee' => $result['employee'],
            'membership' => $result['membership'],
            'invitation' => $invitation,
            'replayed' => (bool) $result['replayed'],
            'invite_failed' => $inviteNow && ! $result['replayed'] && $invitation === null,
        ];
    }

    /**
     * Issue an invitation for an already committed draft (used by replay-safe
     * tests and the detail screen). Kept separate from the domain commit.
     *
     * @return array<string, mixed>
     */
    public function draftViewForCurrentStep(Membership $membership): array
    {
        $draft = $this->ensureDraft($membership);

        return $this->viewData($membership, (int) $draft['step'], $draft);
    }

    /**
     * @return array<string, string|null>
     */
    private function actions(int $step): array
    {
        return [
            'back' => $step > 1
                ? ($step === 2 ? route('employees.create') : route('employees.create.step', $step - 1))
                : null,
            'save' => $step < 4 ? route('employees.create.step.store', $step) : null,
            'review' => $step === 3 ? route('employees.create.step', 4) : null,
            'submit' => $step === 4 ? route('employees.store') : null,
            'cancel' => route('employees.create.cancel'),
        ];
    }

    private function initialAssignment(string $tenantId, Employee $employee, array $data): EmploymentAssignment
    {
        $orgUnit = OrgUnit::query()->whereKey($data['org_unit_id'])->first();
        $jobPosition = JobPosition::query()->whereKey($data['job_position_id'])->first();
        $jobLevel = ! empty($data['job_level_id']) ? JobLevel::query()->whereKey($data['job_level_id'])->first() : null;
        $grade = ! empty($data['grade_id']) ? Grade::query()->whereKey($data['grade_id'])->first() : null;
        $manager = ! empty($data['manager_employee_id']) ? Employee::query()->whereKey($data['manager_employee_id'])->first() : null;

        $assignment = new EmploymentAssignment;
        $assignment->forceFill([
            'tenant_id' => $tenantId,
            'employee_id' => $employee->id,
            'org_unit_id' => $orgUnit?->id,
            'job_position_id' => $jobPosition?->id,
            'job_level_id' => $jobLevel?->id,
            'grade_id' => $grade?->id,
            'manager_employee_id' => $manager?->id,
            'org_unit_name' => $orgUnit?->name,
            'job_position_name' => $jobPosition?->name,
            'job_level_name' => $jobLevel?->name,
            'grade_name' => $grade?->name,
            'manager_name' => $manager?->full_name,
            'effective_from' => $data['effective_from'],
            'effective_to' => $data['effective_to'] ?? null,
        ])->save();

        return $assignment;
    }

    private function createUser(string $name, string $email): User
    {
        // No password is set by the wizard; the account is activated through
        // the invitation/reset flow. The random value is never disclosed.
        $user = new User;
        $user->forceFill([
            'name' => $name,
            'email' => strtolower($email),
            'password' => Str::password(40),
            'status' => 'active',
        ])->save();

        return $user;
    }

    /**
     * @return array<string, mixed>
     */
    private function newDraft(Membership $membership): array
    {
        return [
            'id' => (string) Str::uuid(),
            'tenant_id' => $membership->tenant_id,
            'membership_id' => $membership->id,
            'step' => 1,
            'data' => [],
            'completed_steps' => [],
            'review_ready' => false,
            'updated_at' => now()->toIso8601String(),
            'commit_token' => (string) Str::uuid(),
        ];
    }

    /**
     * @return list<int>
     */
    private function completedSteps(array $completed, int $step): array
    {
        $steps = array_values(array_unique(array_map('intval', $completed)));
        $steps[] = $step;
        sort($steps);

        return $steps;
    }

    private function isReviewReady(array $completed): bool
    {
        return in_array(1, $completed, true)
            && in_array(2, $completed, true)
            && in_array(3, $completed, true);
    }

    private function persist(Membership $membership, array $draft): void
    {
        session([$this->sessionKey($membership) => Crypt::encryptString(json_encode($draft, JSON_THROW_ON_ERROR))]);
    }

    private function sessionKey(Membership $membership): string
    {
        return self::SESSION_PREFIX.$membership->id;
    }

    /**
     * @return array{name:string|null,phone:string|null}|null
     */
    private function emergencyArray(array $data): ?array
    {
        $name = $data['emergency_contact_name'] ?? null;
        $phone = $data['emergency_contact_phone'] ?? null;

        if (($name === null || $name === '') && ($phone === null || $phone === '')) {
            return null;
        }

        return ['name' => $name, 'phone' => $phone];
    }

    private function emergency(array $data): ?string
    {
        $contact = $this->emergencyArray($data);

        if ($contact === null) {
            return null;
        }

        return trim(($contact['name'] ?? '').' · '.($contact['phone'] ?? ''), ' ·');
    }

    private function date(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return Carbon::parse($value)->format('d-m-Y');
        } catch (\Throwable) {
            return $value;
        }
    }

    private function correlationId(): ?string
    {
        $correlation = request()->attributes->get('correlation_id');

        return is_string($correlation) ? $correlation : null;
    }
}
