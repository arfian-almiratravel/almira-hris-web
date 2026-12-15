<?php

namespace Tests\Feature\Organization;

use App\Models\OrgUnit;
use App\Models\TenantContext;
use Tests\Feature\Employee\EmployeeTestCase;

/**
 * T11-integration E2E coverage for W03 organization master screens.
 *
 * Existing tests cover the main CRUD, duplicate codes, archive blocking by an
 * active assignment, parent cycles, and manager denial. This file fills the
 * remaining integration gaps: invalid list query 422 pages, cross-tenant
 * update/archive 404, employee/auditor denial, archive blocking by child units
 * and repeated archive 409, own-code updates, cross-tenant parents, and
 * effective-date filtering of the org tree.
 */
class OrganizationEndToEndTest extends EmployeeTestCase
{
    public function test_master_index_rejects_invalid_query_parameters_with_422_page(): void
    {
        $this->loginAdmin();
        $this->orgUnit($this->tenant, ['code' => 'SECRET', 'name' => 'Unit Rahasia']);

        foreach ([
            ['unknown' => '1'],
            ['archived' => 'maybe'],
            ['page' => '0'],
        ] as $query) {
            $response = $this->get(route('organization.masters.index', array_merge(
                ['master' => 'org-units'],
                $query,
            )));

            $response->assertStatus(422)
                ->assertViewIs('errors.t11-422')
                ->assertSee('Parameter query master tidak valid')
                ->assertDontSee('Unit Rahasia');
        }
    }

    public function test_master_update_and_archive_are_cross_tenant_404_and_non_hr_roles_are_forbidden(): void
    {
        $this->loginAdmin();

        $own = $this->orgUnit($this->tenant, ['code' => 'OWN', 'name' => 'Own Unit']);
        $beta = $this->makeTenant('Tenant Beta');
        $betaUnit = $this->orgUnit($beta, ['code' => 'BETA', 'name' => 'Beta Unit']);

        // Tenant A listing never includes tenant B rows.
        $list = $this->get(route('organization.masters.index', ['master' => 'org-units']));
        $list->assertOk()->assertSee('Own Unit')->assertDontSee('Beta Unit');

        // Cross-tenant update/archive are 404 and leave the beta row intact.
        $this->patch(route('organization.masters.update', [
            'master' => 'org-units',
            'record' => $betaUnit->id,
        ]), [
            'code' => 'BETA',
            'name' => 'Hijacked Unit',
            'type' => 'team',
            'parent_id' => '',
            'effective_from' => '2026-01-01',
            'effective_to' => '',
        ])->assertNotFound();

        $this->post(route('organization.masters.archive', [
            'master' => 'org-units',
            'record' => $betaUnit->id,
        ]), [
            'archive_reason' => 'Cross tenant',
            'archive_confirm' => '1',
        ])->assertNotFound();

        TenantContext::runWithoutTenant(function () use ($betaUnit): void {
            $fresh = OrgUnit::query()->whereKey($betaUnit->id)->firstOrFail();
            $this->assertSame('Beta Unit', $fresh->name);
            $this->assertNull($fresh->archived_at);
        });

        // Employee and Auditor are denied every organization screen/mutation.
        $selfEmployee = $this->employee($this->tenant, ['employee_number' => 'EMP-ORG-DENY']);
        [$employeeUser, $employeeMembership] = $this->makeMember($this->tenant, 'Employee', $selfEmployee);
        $this->loginAs($employeeUser, $employeeMembership, $this->tenant);

        $this->get(route('organization.index'))->assertForbidden();
        $this->get(route('organization.structure'))->assertForbidden();
        $this->get(route('organization.statuses'))->assertForbidden();
        $this->get(route('organization.masters.index', ['master' => 'org-units']))->assertForbidden();
        $this->get(route('organization.masters.create', ['master' => 'org-units']))->assertForbidden();
        $this->get(route('organization.masters.edit', [
            'master' => 'org-units',
            'record' => $own->id,
        ]))->assertForbidden();
        $this->post(route('organization.masters.store', ['master' => 'grades']), [
            'code' => 'G-DENY',
            'name' => 'Denied Grade',
        ])->assertForbidden();
        $this->patch(route('organization.masters.update', [
            'master' => 'org-units',
            'record' => $own->id,
        ]), [
            'code' => 'OWN',
            'name' => 'Changed',
            'type' => 'team',
            'parent_id' => '',
            'effective_from' => '2026-01-01',
            'effective_to' => '',
        ])->assertForbidden();
        $this->post(route('organization.masters.archive', [
            'master' => 'org-units',
            'record' => $own->id,
        ]), [
            'archive_reason' => 'Denied',
            'archive_confirm' => '1',
        ])->assertForbidden();

        [$auditorUser, $auditorMembership] = $this->makeMember($this->tenant, 'Auditor');
        $this->loginAs($auditorUser, $auditorMembership, $this->tenant);
        $this->get(route('organization.index'))->assertForbidden();
        $this->get(route('organization.masters.index', ['master' => 'grades']))->assertForbidden();
    }

    public function test_master_archive_is_blocked_by_active_child_and_repeat_archive_is_409(): void
    {
        $this->loginAdmin();

        $this->post(route('organization.masters.store', ['master' => 'org-units']), [
            'code' => 'PARENTCHILD',
            'name' => 'Parent Child Unit',
            'type' => 'department',
            'parent_id' => '',
            'effective_from' => '2026-01-01',
            'effective_to' => '',
        ])->assertRedirect(route('organization.masters.index', ['master' => 'org-units']));

        $parent = TenantContext::runWithoutTenant(
            fn (): OrgUnit => OrgUnit::query()->where('code', 'PARENTCHILD')->firstOrFail(),
        );

        $this->post(route('organization.masters.store', ['master' => 'org-units']), [
            'code' => 'CHILDOF',
            'name' => 'Child Unit',
            'type' => 'team',
            'parent_id' => $parent->id,
            'effective_from' => '2026-01-01',
            'effective_to' => '',
        ])->assertRedirect(route('organization.masters.index', ['master' => 'org-units']));

        $child = TenantContext::runWithoutTenant(
            fn (): OrgUnit => OrgUnit::query()->where('code', 'CHILDOF')->firstOrFail(),
        );

        $blocked = $this->post(route('organization.masters.archive', [
            'master' => 'org-units',
            'record' => $parent->id,
        ]), [
            'archive_reason' => 'Merge',
            'archive_confirm' => '1',
        ]);

        $blocked->assertStatus(409)
            ->assertSee('Master masih direferensikan oleh 1 assignment/child aktif.');

        TenantContext::runWithoutTenant(
            fn () => $this->assertNull(OrgUnit::query()->whereKey($parent->id)->value('archived_at')),
        );

        // Archive an unused child succeeds once; a second archive is a 409.
        $this->post(route('organization.masters.archive', [
            'master' => 'org-units',
            'record' => $child->id,
        ]), [
            'archive_reason' => 'Dissolved',
            'archive_confirm' => '1',
        ])->assertRedirect(route('organization.masters.index', ['master' => 'org-units']));

        $this->post(route('organization.masters.archive', [
            'master' => 'org-units',
            'record' => $child->id,
        ]), [
            'archive_reason' => 'Again',
            'archive_confirm' => '1',
        ])->assertStatus(409)->assertSee('Master sudah diarsipkan.');
    }

    public function test_master_update_keeps_own_code_and_rejects_duplicate_and_cross_tenant_parent(): void
    {
        $this->loginAdmin();

        foreach ([['AAA', 'Unit AAA'], ['BBB', 'Unit BBB']] as [$code, $name]) {
            $this->post(route('organization.masters.store', ['master' => 'org-units']), [
                'code' => $code,
                'name' => $name,
                'type' => 'department',
                'parent_id' => '',
                'effective_from' => '2026-01-01',
                'effective_to' => '',
            ])->assertRedirect(route('organization.masters.index', ['master' => 'org-units']));
        }

        $unitA = TenantContext::runWithoutTenant(
            fn (): OrgUnit => OrgUnit::query()->where('code', 'AAA')->firstOrFail(),
        );

        // Keeping its own code is allowed.
        $this->patch(route('organization.masters.update', [
            'master' => 'org-units',
            'record' => $unitA->id,
        ]), [
            'code' => 'aaa',
            'name' => 'Unit AAA Diperbarui',
            'type' => 'department',
            'parent_id' => '',
            'effective_from' => '2026-01-01',
            'effective_to' => '',
        ])->assertRedirect(route('organization.masters.index', ['master' => 'org-units']));

        TenantContext::runWithoutTenant(
            fn () => $this->assertSame('Unit AAA Diperbarui', OrgUnit::query()->whereKey($unitA->id)->value('name')),
        );

        // Switching to another tenant code is rejected and keeps the row intact.
        $this->from(route('organization.masters.edit', [
            'master' => 'org-units',
            'record' => $unitA->id,
        ]))->patch(route('organization.masters.update', [
            'master' => 'org-units',
            'record' => $unitA->id,
        ]), [
            'code' => 'BBB',
            'name' => 'Should Not Save',
            'type' => 'department',
            'parent_id' => '',
            'effective_from' => '2026-01-01',
            'effective_to' => '',
        ])->assertRedirect(route('organization.masters.edit', [
            'master' => 'org-units',
            'record' => $unitA->id,
        ]))->assertSessionHasErrors('code');

        TenantContext::runWithoutTenant(function () use ($unitA): void {
            $fresh = OrgUnit::query()->whereKey($unitA->id)->firstOrFail();
            $this->assertSame('AAA', $fresh->code);
            $this->assertSame('Unit AAA Diperbarui', $fresh->name);
        });

        // A parent from another tenant is rejected.
        $beta = $this->makeTenant('Tenant Beta');
        $betaUnit = $this->orgUnit($beta, ['code' => 'BETAPARENT', 'name' => 'Beta Parent']);

        $this->from(route('organization.masters.create', ['master' => 'org-units']))
            ->post(route('organization.masters.store', ['master' => 'org-units']), [
                'code' => 'CHILDX',
                'name' => 'Child Cross Tenant Parent',
                'type' => 'team',
                'parent_id' => $betaUnit->id,
                'effective_from' => '2026-01-01',
                'effective_to' => '',
            ])
            ->assertRedirect(route('organization.masters.create', ['master' => 'org-units']))
            ->assertSessionHasErrors('parent_id');

        TenantContext::runWithoutTenant(
            fn () => $this->assertDatabaseMissing('org_units', ['code' => 'CHILDX']),
        );
    }

    public function test_structure_hides_future_units_and_statuses_counts_only_current_tenant(): void
    {
        $this->loginAdmin();

        $this->orgUnit($this->tenant, ['code' => 'ROOTFUT', 'name' => 'Root Now']);
        $this->orgUnit($this->tenant, [
            'code' => 'FUTURE',
            'name' => 'Future Unit',
            'effective_from' => now('Asia/Jakarta')->addDays(14)->toDateString(),
        ]);
        $archived = $this->orgUnit($this->tenant, ['code' => 'ARCHFUT', 'name' => 'Archived Unit']);
        $archived->forceFill(['archived_at' => now()])->save();

        $beta = $this->makeTenant('Tenant Beta');
        $this->orgUnit($beta, ['code' => 'BETATREE', 'name' => 'Beta Tree Unit']);

        $this->employee($this->tenant, ['employee_number' => 'EMP-COUNT-A', 'status' => 'active']);
        $this->employee($beta, ['employee_number' => 'EMP-COUNT-B', 'status' => 'active']);
        $this->employee($beta, ['employee_number' => 'EMP-COUNT-B2', 'status' => 'active']);

        $tree = $this->get(route('organization.structure', ['include_archived' => 0]));
        $tree->assertOk();
        $defaultNames = $this->treeNames($tree->viewData('tree'));
        $this->assertContains('Root Now', $defaultNames);
        $this->assertNotContains('Future Unit', $defaultNames);
        $this->assertNotContains('Archived Unit', $defaultNames);
        $this->assertNotContains('Beta Tree Unit', $defaultNames);

        $withAll = $this->get(route('organization.structure', ['include_archived' => 1]));
        $withAll->assertOk();
        $allNames = $this->treeNames($withAll->viewData('tree'));
        $this->assertContains('Root Now', $allNames);
        $this->assertContains('Future Unit', $allNames);
        $this->assertContains('Archived Unit', $allNames);
        $this->assertNotContains('Beta Tree Unit', $allNames);

        $statuses = $this->get(route('organization.statuses'));
        $statuses->assertOk();
        $counts = collect($statuses->viewData('statuses'))->keyBy('value');
        $this->assertSame(1, $counts['active']['employee_count']);
    }

    /**
     * @param  array<int, array<string, mixed>>  $nodes
     * @return list<string>
     */
    private function treeNames(array $nodes): array
    {
        $names = [];

        foreach ($nodes as $node) {
            $names[] = (string) $node['name'];
            $names = array_merge($names, $this->treeNames($node['children'] ?? []));
        }

        return $names;
    }
}
