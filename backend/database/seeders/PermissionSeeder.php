<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Models\TenantContext;
use Illuminate\Database\Seeder;
use Spatie\Permission\PermissionRegistrar;

/**
 * Final R1 role/permission matrix (A04, T11–T15 contracts).
 *
 * Roles are global and assigned to Memberships, never to Users. Scope rules
 * (tenant vs direct report vs self) live in Policies; these permissions only
 * express whether a role may perform the action family at all.
 */
class PermissionSeeder extends Seeder
{
    /**
     * @var list<string>
     */
    public const PERMISSIONS = [
        // Tenant, membership, role assignment.
        'tenant.manage',
        'role.assign',
        'membership.view',
        'membership.manage',

        // Audit and jobs (T10/T15).
        'audit.view',
        'job.view',
        'job.retry',
        'report.job.view',
        'report.job.retry',

        // Employee directory/detail/private/assignment/invitation.
        'employee.directory.view',
        'employee.detail.view',
        'employee.manage',
        'employee.view.private',
        'employee.assignment.view',
        'employee.assignment.manage',
        'employee.invite',
        'employee.archive',

        // Organization masters.
        'org.view',
        'org.manage',

        // Attendance (T13).
        'attendance.view',
        'attendance.clock',
        'attendance.correct',
        'attendance.manage',
        'attendance.lock',

        // Leave (T14).
        'leave.view',
        'leave.request',
        'leave.manage',
        'leave.approve',

        // Approval engine (T12).
        'approval.view',
        'approval.act',
        'approval.cancel.recovery',

        // Reports and notifications (T15).
        'report.view',
        'report.export',
        'notification.view',
    ];

    /**
     * Admin: all R1 permissions.
     * HR: tenant operations except role grant and audit/job.
     * Manager: own/direct-report operations + approvals.
     * Employee: self-service only.
     * Auditor: audit/job metadata read-only.
     *
     * @var array<string, list<string>>
     */
    public const ROLE_PERMISSIONS = [
        'Admin' => self::PERMISSIONS,
        'HR' => [
            'membership.view',
            'employee.directory.view',
            'employee.detail.view',
            'employee.manage',
            'employee.view.private',
            'employee.assignment.view',
            'employee.assignment.manage',
            'employee.invite',
            'employee.archive',
            'org.view',
            'org.manage',
            'attendance.view',
            'attendance.clock',
            'attendance.correct',
            'attendance.manage',
            'attendance.lock',
            'leave.view',
            'leave.request',
            'leave.manage',
            'leave.approve',
            'approval.view',
            'approval.act',
            'approval.cancel.recovery',
            'report.view',
            'report.export',
            'notification.view',
        ],
        'Manager' => [
            'employee.directory.view',
            'employee.detail.view',
            'employee.assignment.view',
            'attendance.view',
            'attendance.clock',
            'attendance.correct',
            'leave.view',
            'leave.request',
            'leave.approve',
            'approval.view',
            'approval.act',
            'report.view',
            'report.export',
            'notification.view',
        ],
        'Employee' => [
            'employee.directory.view',
            'employee.detail.view',
            'employee.assignment.view',
            'attendance.view',
            'attendance.clock',
            'attendance.correct',
            'leave.view',
            'leave.request',
            'approval.view',
            'report.view',
            'report.export',
            'notification.view',
        ],
        'Auditor' => [
            'audit.view',
            'job.view',
            'report.job.view',
            'notification.view',
        ],
    ];

    public function run(): void
    {
        TenantContext::runWithoutTenant(function (): void {
            $this->seedAccess();
        });
    }

    private function seedAccess(): void
    {
        $registrar = app(PermissionRegistrar::class);
        $registrar->forgetCachedPermissions();

        foreach (self::PERMISSIONS as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        foreach (self::ROLE_PERMISSIONS as $role => $permissions) {
            Role::findOrCreate($role, 'web')->syncPermissions($permissions);
        }

        $registrar->forgetCachedPermissions();

        $this->command?->info(sprintf(
            'Access seed: %d roles, %d permissions.',
            count(self::ROLE_PERMISSIONS),
            count(self::PERMISSIONS),
        ));
    }
}
