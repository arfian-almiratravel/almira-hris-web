<?php

namespace Tests\Feature\Organization;

use App\Models\AuditEvent;
use App\Models\JobLevel;
use App\Models\JobPosition;
use App\Models\OrgUnit;
use App\Models\TenantContext;
use Tests\Feature\Employee\EmployeeTestCase;

class OrganizationMasterTest extends EmployeeTestCase
{
    public function test_admin_can_create_update_and_archive_unused_master(): void
    {
        $this->loginAdmin();

        $this->post(route('organization.masters.store', ['master' => 'org-units']), [
            'code' => 'ops',
            'name' => 'People Operations',
            'type' => 'department',
            'parent_id' => '',
            'effective_from' => '2026-01-01',
            'effective_to' => '',
        ])->assertRedirect(route('organization.masters.index', ['master' => 'org-units']));

        $unit = TenantContext::runWithoutTenant(
            fn (): OrgUnit => OrgUnit::query()->where('code', 'OPS')->firstOrFail(),
        );

        $this->patch(route('organization.masters.update', ['master' => 'org-units', 'record' => $unit->id]), [
            'code' => 'OPS',
            'name' => 'People & Culture',
            'type' => 'department',
            'parent_id' => '',
            'effective_from' => '2026-01-01',
            'effective_to' => '',
        ])->assertRedirect(route('organization.masters.index', ['master' => 'org-units']));

        TenantContext::runWithoutTenant(
            fn () => $this->assertSame('People & Culture', OrgUnit::query()->whereKey($unit->id)->value('name')),
        );

        $this->post(route('organization.masters.archive', ['master' => 'org-units', 'record' => $unit->id]), [
            'archive_reason' => 'Merged',
            'archive_confirm' => '1',
        ])->assertRedirect(route('organization.masters.index', ['master' => 'org-units']));

        TenantContext::runWithoutTenant(
            fn () => $this->assertNotNull(OrgUnit::query()->whereKey($unit->id)->value('archived_at')),
        );
    }

    public function test_duplicate_code_is_rejected_per_tenant_and_other_tenant_can_reuse_it(): void
    {
        $this->loginAdmin();

        $this->post(route('organization.masters.store', ['master' => 'job-positions']), [
            'code' => 'ENG',
            'name' => 'Engineer',
        ])->assertRedirect();

        $this->from(route('organization.masters.create', ['master' => 'job-positions']))
            ->post(route('organization.masters.store', ['master' => 'job-positions']), [
                'code' => 'eng',
                'name' => 'Engineer 2',
            ])
            ->assertRedirect(route('organization.masters.create', ['master' => 'job-positions']))
            ->assertSessionHasErrors('code');

        $beta = $this->makeTenant('Tenant Beta');
        [$betaAdmin, $betaMembership] = $this->makeMember($beta, 'Admin');
        $this->loginAs($betaAdmin, $betaMembership, $beta);

        $this->post(route('organization.masters.store', ['master' => 'job-positions']), [
            'code' => 'ENG',
            'name' => 'Engineer Beta',
        ])->assertRedirect();

        TenantContext::runWithoutTenant(function () use ($beta): void {
            $this->assertSame(1, JobPosition::query()->where('tenant_id', $beta->id)->where('code', 'ENG')->count());
        });
    }

    public function test_archive_is_blocked_while_an_active_assignment_references_the_master(): void
    {
        $this->loginAdmin();

        $org = $this->orgUnit($this->tenant, ['code' => 'USED', 'name' => 'Used Unit']);
        $employee = $this->employee($this->tenant, ['employee_number' => 'EMP-USED']);
        $this->assignment($employee, ['org_unit_id' => $org->id, 'org_unit_name' => $org->name]);

        $this->post(route('organization.masters.archive', ['master' => 'org-units', 'record' => $org->id]), [
            'archive_reason' => 'Attempt',
            'archive_confirm' => '1',
        ])->assertStatus(409);

        TenantContext::runWithoutTenant(
            fn () => $this->assertNull(OrgUnit::query()->whereKey($org->id)->value('archived_at')),
        );
    }

    public function test_org_unit_parent_cycle_is_rejected(): void
    {
        $this->loginAdmin();

        $parent = $this->orgUnit($this->tenant, ['code' => 'PARENT', 'name' => 'Parent']);
        $child = $this->orgUnit($this->tenant, ['code' => 'CHILD', 'name' => 'Child', 'parent_id' => $parent->id]);

        // Making the parent a child of its own child forms a cycle.
        $this->from(route('organization.masters.edit', ['master' => 'org-units', 'record' => $parent->id]))
            ->patch(route('organization.masters.update', ['master' => 'org-units', 'record' => $parent->id]), [
                'code' => 'PARENT',
                'name' => 'Parent',
                'type' => 'department',
                'parent_id' => $child->id,
                'effective_from' => '2026-01-01',
            ])
            ->assertRedirect(route('organization.masters.edit', ['master' => 'org-units', 'record' => $parent->id]))
            ->assertSessionHasErrors('parent_id');

        TenantContext::runWithoutTenant(
            fn () => $this->assertNull(OrgUnit::query()->whereKey($parent->id)->value('parent_id')),
        );
    }

    public function test_structure_and_status_screens_return_tenant_data(): void
    {
        $this->loginAdmin();

        $root = $this->orgUnit($this->tenant, ['code' => 'ROOT', 'name' => 'Root', 'type' => 'branch']);
        $this->orgUnit($this->tenant, ['code' => 'LEAF', 'name' => 'Leaf', 'parent_id' => $root->id]);

        $this->employee($this->tenant, ['employee_number' => 'EMP-A', 'status' => 'active']);
        $this->employee($this->tenant, ['employee_number' => 'EMP-I', 'status' => 'inactive']);
        $this->employee($this->tenant, ['employee_number' => 'EMP-T', 'status' => 'terminated', 'end_date' => $this->today()]);

        $structure = $this->get(route('organization.structure'));
        $structure->assertOk();
        $tree = $structure->viewData('tree');
        $this->assertCount(1, $tree);
        $this->assertSame('Root', $tree[0]['name']);
        $this->assertCount(1, $tree[0]['children']);

        $statuses = $this->get(route('organization.statuses'));
        $statuses->assertOk();
        $counts = collect($statuses->viewData('statuses'))->keyBy('value');
        $this->assertSame(1, $counts['active']['employee_count']);
        $this->assertSame(1, $counts['inactive']['employee_count']);
        $this->assertSame(1, $counts['terminated']['employee_count']);
        $this->assertFalse($counts['active']['editable']);
    }

    public function test_master_screens_expose_contract_data_and_cross_tenant_is_404(): void
    {
        $this->loginAdmin();

        $unit = $this->orgUnit($this->tenant, ['code' => 'EDIT', 'name' => 'Edit Me']);

        $this->get(route('organization.masters.index', ['master' => 'org-units']))
            ->assertOk()
            ->assertViewHas('master')
            ->assertViewHas('table');

        $this->get(route('organization.masters.create', ['master' => 'org-units']))
            ->assertOk()
            ->assertViewHas('master');

        $this->get(route('organization.masters.edit', ['master' => 'org-units', 'record' => $unit->id]))
            ->assertOk()
            ->assertViewHas('record');

        $beta = $this->makeTenant('Tenant Beta');
        $betaUnit = $this->orgUnit($beta, ['code' => 'BETA', 'name' => 'Beta Unit']);

        $this->get(route('organization.masters.edit', ['master' => 'org-units', 'record' => $betaUnit->id]))
            ->assertNotFound();
    }

    public function test_master_validation_and_authorization(): void
    {
        $this->loginAdmin();

        $invalid = $this->from(route('organization.masters.create', ['master' => 'org-units']))
            ->post(route('organization.masters.store', ['master' => 'org-units']), [
                'code' => '',
                'name' => '',
                'type' => 'nope',
                'effective_from' => '2026-05-01',
                'effective_to' => '2026-01-01',
            ]);
        $formView = $this->get(route('organization.masters.create', ['master' => 'org-units']));
        $formView->assertOk();
        $this->assertArrayHasKey('code', $formView->viewData('errors'));
        $this->assertArrayHasKey('type', $formView->viewData('errors'));

        [$managerUser, $managerMembership] = $this->makeMember($this->tenant, 'Manager');
        $this->loginAs($managerUser, $managerMembership, $this->tenant);

        $this->get(route('organization.index'))->assertForbidden();
        $this->get(route('organization.masters.index', ['master' => 'org-units']))->assertForbidden();

        TenantContext::runWithoutTenant(function (): void {
            $denied = AuditEvent::query()->where('action', 'organization.access.denied')->firstOrFail();
            $this->assertSame('denied', $denied->outcome);
        });
        $this->post(route('organization.masters.store', ['master' => 'grades']), [
            'code' => 'G1',
            'name' => 'Grade 1',
        ])->assertForbidden();
    }

    public function test_job_level_rank_and_names_are_validated(): void
    {
        $this->loginAdmin();

        $this->post(route('organization.masters.store', ['master' => 'job-levels']), [
            'code' => 'L1',
            'name' => 'Lead',
            'rank' => 3,
        ])->assertRedirect();

        $level = TenantContext::runWithoutTenant(
            fn () => JobLevel::query()->where('code', 'L1')->firstOrFail(),
        );

        $this->assertSame(3, (int) $level->rank);
    }
}
