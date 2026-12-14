<?php

namespace Tests\Feature\Authorization;

use App\Models\Permission;
use App\Models\Role;
use Database\Seeders\PermissionSeeder;

class PermissionMatrixTest extends AuthorizationTestCase
{
    public function test_final_r1_roles_and_permissions_are_seeded(): void
    {
        $this->assertSame(
            collect(PermissionSeeder::PERMISSIONS)->sort()->values()->all(),
            Permission::query()->orderBy('name')->pluck('name')->sort()->values()->all(),
        );

        $this->assertSame(
            collect(array_keys(PermissionSeeder::ROLE_PERMISSIONS))->sort()->values()->all(),
            Role::query()->orderBy('name')->pluck('name')->sort()->values()->all(),
        );
    }

    public function test_admin_has_every_r1_permission(): void
    {
        $admin = Role::findByName('Admin', 'web');

        $this->assertSame(
            collect(PermissionSeeder::PERMISSIONS)->sort()->values()->all(),
            $admin->permissions->pluck('name')->sort()->values()->all(),
        );
    }

    public function test_sensitive_permissions_are_not_granted_to_the_wrong_roles(): void
    {
        $expectations = [
            'HR' => [
                'tenant.manage' => false,
                'role.assign' => false,
                'audit.view' => false,
                'job.view' => false,
                'report.job.view' => false,
                'report.job.retry' => false,
                'employee.manage' => true,
            ],
            'Manager' => [
                'employee.manage' => false,
                'employee.view.private' => false,
                'employee.invite' => false,
                'employee.archive' => false,
                'org.manage' => false,
                'attendance.manage' => false,
                'leave.manage' => false,
                'approval.cancel.recovery' => false,
                'leave.approve' => true,
                'approval.act' => true,
            ],
            'Employee' => [
                'employee.manage' => false,
                'employee.view.private' => false,
                'employee.invite' => false,
                'employee.archive' => false,
                'org.manage' => false,
                'attendance.manage' => false,
                'leave.manage' => false,
                'leave.approve' => false,
                'approval.act' => false,
                'approval.cancel.recovery' => false,
                'notification.view' => true,
            ],
            'Auditor' => [
                'audit.view' => true,
                'job.view' => true,
                'report.job.view' => true,
                'report.job.retry' => false,
                'employee.directory.view' => false,
                'attendance.view' => false,
                'leave.view' => false,
                'report.view' => false,
            ],
        ];

        foreach ($expectations as $roleName => $permissions) {
            $role = Role::findByName($roleName, 'web');

            foreach ($permissions as $permission => $expected) {
                $this->assertSame(
                    $expected,
                    $role->hasPermissionTo($permission),
                    "{$roleName} / {$permission}",
                );
            }
        }
    }
}
