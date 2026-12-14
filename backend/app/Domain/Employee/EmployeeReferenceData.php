<?php

namespace App\Domain\Employee;

use App\Models\Employee;
use App\Models\Grade;
use App\Models\JobLevel;
use App\Models\JobPosition;
use App\Models\Membership;
use App\Models\OrgUnit;
use App\Models\Tenant;
use App\Models\TenantContext;
use App\Support\Navigation\AppNavigation;
use Illuminate\Http\Request;

/**
 * Shared reference data and shell context for the T11 Blade screens.
 *
 * Views never query the database: controllers receive plain arrays from here.
 * Permission flags are derived from the trusted TenantContext membership.
 */
final class EmployeeReferenceData
{
    public const STATUS_MAP = [
        'active' => ['value' => 'active', 'label' => 'Aktif', 'tone' => 'success'],
        'inactive' => ['value' => 'inactive', 'label' => 'Nonaktif', 'tone' => 'warning'],
        'terminated' => ['value' => 'terminated', 'label' => 'Terminated', 'tone' => 'danger'],
    ];

    public const GENDER_LABELS = [
        'male' => 'Laki-laki',
        'female' => 'Perempuan',
        'other' => 'Lainnya',
    ];

    public const MARITAL_LABELS = [
        'single' => 'Belum menikah',
        'married' => 'Menikah',
        'divorced' => 'Cerai',
        'widowed' => 'Janda/Duda',
    ];

    public const RELIGION_LABELS = [
        'islam' => 'Islam',
        'christian' => 'Kristen',
        'catholic' => 'Katolik',
        'hindu' => 'Hindu',
        'buddhist' => 'Buddha',
        'confucian' => 'Konghucu',
        'other' => 'Lainnya',
    ];

    /**
     * @return array<string, array<int, array{id:string,label:string,type?:string}>>
     */
    public function orgRefs(?string $excludeManagerId = null): array
    {
        $today = TenantContext::today();

        $orgUnits = OrgUnit::query()
            ->whereNull('archived_at')
            ->where('effective_from', '<=', $today)
            ->where(static function ($query) use ($today): void {
                $query->whereNull('effective_to')->orWhere('effective_to', '>=', $today);
            })
            ->orderBy('name')
            ->get()
            ->map(static fn (OrgUnit $unit): array => [
                'id' => $unit->id,
                'label' => $unit->name,
                'type' => $unit->type,
            ])
            ->all();

        $jobPositions = JobPosition::query()
            ->whereNull('archived_at')
            ->orderBy('name')
            ->get()
            ->map(static fn (JobPosition $job): array => [
                'id' => $job->id,
                'label' => $job->name,
            ])
            ->all();

        $jobLevels = JobLevel::query()
            ->whereNull('archived_at')
            ->orderBy('rank')
            ->orderBy('name')
            ->get()
            ->map(static fn (JobLevel $level): array => [
                'id' => $level->id,
                'label' => $level->name,
            ])
            ->all();

        $grades = Grade::query()
            ->whereNull('archived_at')
            ->orderBy('name')
            ->get()
            ->map(static fn (Grade $grade): array => [
                'id' => $grade->id,
                'label' => $grade->name,
            ])
            ->all();

        $managers = Employee::query()
            ->where('status', 'active')
            ->when($excludeManagerId !== null, static fn ($query) => $query->whereKeyNot($excludeManagerId))
            ->orderBy('full_name')
            ->limit(500)
            ->get()
            ->map(static fn (Employee $employee): array => [
                'id' => $employee->id,
                'label' => $employee->full_name,
                'type' => 'employee',
            ])
            ->all();

        return [
            'org_units' => $orgUnits,
            'job_positions' => $jobPositions,
            'job_levels' => $jobLevels,
            'grades' => $grades,
            'managers' => $managers,
        ];
    }

    /**
     * @return array<string, array<int, array{value:string,label:string}>>
     */
    public function optionSets(): array
    {
        return [
            'gender' => $this->options(self::GENDER_LABELS),
            'marital_status' => $this->options(self::MARITAL_LABELS),
            'religion' => $this->options(self::RELIGION_LABELS),
        ];
    }

    /**
     * @return array<int, array{value:string,label:string,tone:string}>
     */
    public function statusOptions(bool $includeTerminated = true): array
    {
        $statuses = $includeTerminated
            ? ['active', 'inactive', 'terminated']
            : ['active', 'inactive'];

        return array_map(
            static fn (string $status): array => self::STATUS_MAP[$status],
            $statuses,
        );
    }

    /**
     * @return array<string, array{value:string,label:string,tone:string}>
     */
    public function statusMap(): array
    {
        return self::STATUS_MAP;
    }

    /**
     * Build the shared layout data required by contract §2.1.
     *
     * @param  array<int, array{label:string,href:string|null}>  $breadcrumbs
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    public function shell(
        Request $request,
        Membership $membership,
        string $title,
        string $active,
        array $breadcrumbs = [],
        array $extra = [],
    ): array {
        $tenantName = (string) session('auth.tenant_name', '');

        if ($tenantName === '') {
            $tenantName = (string) Tenant::query()->whereKey($membership->tenant_id)->value('name');
        }

        $role = (string) session('auth.membership_role', '');
        if ($role === '') {
            $role = (string) ($membership->getRoleNames()->first() ?? 'Employee');
        }

        $user = $request->user();
        $userName = $user !== null ? (string) $user->name : 'Pengguna';

        $flash = [
            'status' => $this->flashStatuses($request),
            'error' => $this->flashMessage($request, 'error'),
            'warning' => $this->flashMessage($request, 'warning'),
        ];

        return array_merge([
            'title' => $title,
            'active' => $active,
            'tenant' => ['name' => $tenantName, 'meta' => null],
            'user' => [
                'name' => $userName,
                'role' => $role,
                'initials' => $this->initials($userName),
            ],
            'nav' => $this->nav($membership),
            'breadcrumbs' => $breadcrumbs !== [] ? $breadcrumbs : [['label' => $title, 'href' => null]],
            'flash' => $flash,
            'pageError' => null,
            'stale' => null,
        ], $extra);
    }

    /**
     * @return array<int, array{title:string,items:array<int,array<string,mixed>>}>
     */
    public function nav(Membership $membership): array
    {
        return app(AppNavigation::class)->for($membership);
    }

    /**
     * @param  array<string, string>  $labels
     * @return array<int, array{value:string,label:string}>
     */
    private function options(array $labels): array
    {
        $options = [];

        foreach ($labels as $value => $label) {
            $options[] = ['value' => $value, 'label' => $label];
        }

        return $options;
    }

    private function initials(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];

        return strtoupper(substr($parts[0] ?? 'A', 0, 1).substr($parts[1] ?? '', 0, 1));
    }

    /**
     * @return list<string>
     */
    private function flashStatuses(Request $request): array
    {
        $status = $request->session()->get('status');

        if (is_array($status)) {
            return array_values(array_map(static fn (mixed $message): string => (string) $message, $status));
        }

        if (is_string($status) && $status !== '') {
            return [$status];
        }

        return [];
    }

    private function flashMessage(Request $request, string $key): ?string
    {
        $value = $request->session()->get($key);

        return is_string($value) && $value !== '' ? $value : null;
    }
}
