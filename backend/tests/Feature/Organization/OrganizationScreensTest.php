<?php

namespace Tests\Feature\Organization;

use App\Models\JobPosition;
use App\Models\OrgUnit;
use App\Models\TenantContext;
use Tests\Feature\Employee\EmployeeTestCase;

/**
 * T11-View-Gap: dedicated organization screens.
 *
 * Every organization route must render its own view (hub, tree, statuses,
 * master list/create/edit) and include the shared partials instead of falling
 * back to `organization.index`.
 */
class OrganizationScreensTest extends EmployeeTestCase
{
    public function test_structure_screen_renders_tree_and_archived_filter(): void
    {
        $this->loginAdmin();

        $root = $this->orgUnit($this->tenant, ['code' => 'ROOT', 'name' => 'Kantor Pusat', 'type' => 'branch']);
        $this->orgUnit($this->tenant, ['code' => 'CHILD', 'name' => 'Divisi SDM', 'parent_id' => $root->id]);
        $archived = $this->orgUnit($this->tenant, ['code' => 'OLD', 'name' => 'Unit Lama', 'type' => 'team']);
        $archived->forceFill(['archived_at' => now()])->save();

        $active = $this->get(route('organization.structure'));

        $active->assertOk()
            ->assertViewIs('organization.structure')
            ->assertViewHas('tree')
            ->assertViewHas('include_archived', false)
            ->assertSee('id="org-tree-heading"', false)
            ->assertSee('Kantor Pusat')
            ->assertSee('Divisi SDM')
            ->assertDontSee('Unit Lama')
            ->assertSee('name="include_archived"', false)
            ->assertSee('Hub organisasi');

        $withArchived = $this->get(route('organization.structure', ['include_archived' => 1]));

        $withArchived->assertOk()
            ->assertViewHas('include_archived', true)
            ->assertSee('Unit Lama');
    }

    public function test_structure_screen_shows_empty_state(): void
    {
        $this->loginAdmin();

        $this->get(route('organization.structure'))
            ->assertOk()
            ->assertSee('Belum ada unit organisasi');
    }

    public function test_statuses_screen_renders_read_only_status_list(): void
    {
        $this->loginAdmin();

        $this->employee($this->tenant, ['employee_number' => 'EMP-A', 'status' => 'active']);

        $response = $this->get(route('organization.statuses'));

        $response->assertOk()
            ->assertViewIs('organization.statuses')
            ->assertViewHas('statuses')
            ->assertSee('id="status-list-heading"', false)
            ->assertSee('Status karyawan')
            ->assertSee('Status tidak dapat ditambah atau diubah.');
    }

    public function test_master_index_create_and_edit_screens_render_their_partials(): void
    {
        $this->loginAdmin();

        $unit = $this->orgUnit($this->tenant, [
            'code' => 'OPS',
            'name' => 'People Operations',
            'type' => 'department',
            'effective_from' => '2024-02-01',
            'effective_to' => '2024-12-31',
        ]);

        $index = $this->get(route('organization.masters.index', ['master' => 'org-units']));
        $index->assertOk()
            ->assertViewIs('organization.masters.index')
            ->assertViewHas('table')
            ->assertSee('id="master-table-heading"', false)
            ->assertSee('People Operations')
            ->assertSee('Tambah unit organisasi');

        $filtered = $this->get(route('organization.masters.index', [
            'master' => 'org-units',
            'q' => 'people',
        ]));
        $filtered->assertOk()
            ->assertSee('q=people', false)
            ->assertSee('archived=1', false);

        $create = $this->get(route('organization.masters.create', ['master' => 'org-units']));
        $create->assertOk()
            ->assertViewIs('organization.masters.create')
            ->assertSee('id="master-form"', false)
            ->assertSee('master-form-heading', false)
            ->assertSee('name="code"', false);

        $edit = $this->get(route('organization.masters.edit', ['master' => 'org-units', 'record' => $unit->id]));
        $edit->assertOk()
            ->assertViewIs('organization.masters.edit')
            ->assertViewHas('record')
            ->assertSee('value="OPS"', false)
            ->assertSee('value="People Operations"', false)
            ->assertSee('value="2024-02-01"', false)
            ->assertSee('value="2024-12-31"', false)
            ->assertSee('id="master-archive-form"', false);
    }

    public function test_master_crud_works_through_dedicated_screens(): void
    {
        $this->loginAdmin();

        $this->post(route('organization.masters.store', ['master' => 'job-positions']), [
            'code' => 'QA-ENG',
            'name' => 'QA Engineer',
        ])->assertRedirect(route('organization.masters.index', ['master' => 'job-positions']));

        $position = TenantContext::runWithoutTenant(
            fn (): JobPosition => JobPosition::query()->where('code', 'QA-ENG')->firstOrFail(),
        );

        $this->patch(route('organization.masters.update', ['master' => 'job-positions', 'record' => $position->id]), [
            'code' => 'QA-ENG',
            'name' => 'Senior QA Engineer',
        ])->assertRedirect(route('organization.masters.index', ['master' => 'job-positions']));

        TenantContext::runWithoutTenant(
            fn () => $this->assertSame('Senior QA Engineer', JobPosition::query()->whereKey($position->id)->value('name')),
        );

        $this->post(route('organization.masters.archive', ['master' => 'job-positions', 'record' => $position->id]), [
            'archive_reason' => 'No longer used',
            'archive_confirm' => '1',
        ])->assertRedirect(route('organization.masters.index', ['master' => 'job-positions']));

        TenantContext::runWithoutTenant(
            fn () => $this->assertNotNull(JobPosition::query()->whereKey($position->id)->value('archived_at')),
        );
    }

    public function test_organization_screens_are_forbidden_for_manager_and_unknown_master_is_404(): void
    {
        $unit = $this->orgUnit($this->tenant, ['code' => 'DENY', 'name' => 'Denied Unit']);

        [$managerUser, $managerMembership] = $this->makeMember($this->tenant, 'Manager');
        $this->loginAs($managerUser, $managerMembership, $this->tenant);

        $this->get(route('organization.structure'))->assertForbidden();
        $this->get(route('organization.statuses'))->assertForbidden();
        $this->get(route('organization.masters.index', ['master' => 'org-units']))->assertForbidden();
        $this->get(route('organization.masters.create', ['master' => 'org-units']))->assertForbidden();
        $this->get(route('organization.masters.edit', ['master' => 'org-units', 'record' => $unit->id]))->assertForbidden();

        $this->loginAdmin();
        $this->get(url('/organization/unknown-master'))->assertNotFound();
    }

    public function test_master_edit_is_404_for_cross_tenant_record(): void
    {
        $this->loginAdmin();

        $beta = $this->makeTenant('Tenant Beta');
        $betaUnit = $this->orgUnit($beta, ['code' => 'BETA', 'name' => 'Beta Unit']);

        $this->get(route('organization.masters.edit', ['master' => 'org-units', 'record' => $betaUnit->id]))
            ->assertNotFound();
    }

    public function test_organization_hub_remains_available_and_links_every_screen(): void
    {
        $this->loginAdmin();
        $this->orgUnit($this->tenant, ['code' => 'HUB', 'name' => 'Hub Unit']);

        $response = $this->get(route('organization.index'));

        $response->assertOk()
            ->assertViewIs('organization.index')
            ->assertSee('Master organisasi')
            ->assertSee(route('organization.structure'))
            ->assertSee(route('organization.statuses'))
            ->assertSee(route('organization.masters.index', ['master' => 'org-units']))
            ->assertSee(route('organization.masters.index', ['master' => 'job-positions']));
    }

    public function test_manager_cannot_mutate_masters_through_dedicated_routes(): void
    {
        $unit = $this->orgUnit($this->tenant, ['code' => 'KEEP', 'name' => 'Keep Unit']);

        [$managerUser, $managerMembership] = $this->makeMember($this->tenant, 'Manager');
        $this->loginAs($managerUser, $managerMembership, $this->tenant);

        $this->post(route('organization.masters.store', ['master' => 'grades']), [
            'code' => 'G-DENY',
            'name' => 'Denied Grade',
        ])->assertForbidden();

        $this->patch(route('organization.masters.update', ['master' => 'org-units', 'record' => $unit->id]), [
            'code' => 'KEEP',
            'name' => 'Changed',
            'type' => 'team',
            'effective_from' => '2026-01-01',
        ])->assertForbidden();

        $this->post(route('organization.masters.archive', ['master' => 'org-units', 'record' => $unit->id]), [
            'archive_reason' => 'Denied',
            'archive_confirm' => '1',
        ])->assertForbidden();

        TenantContext::runWithoutTenant(function () use ($unit): void {
            $this->assertSame('Keep Unit', OrgUnit::query()->whereKey($unit->id)->value('name'));
            $this->assertNull(OrgUnit::query()->whereKey($unit->id)->value('archived_at'));
        });
    }

    public function test_archived_master_edit_screen_shows_archive_notice(): void
    {
        $this->loginAdmin();

        $unit = $this->orgUnit($this->tenant, ['code' => 'ARCH', 'name' => 'Archived Unit']);
        $unit->forceFill(['archived_at' => now()])->save();

        $this->get(route('organization.masters.edit', ['master' => 'org-units', 'record' => $unit->id]))
            ->assertOk()
            ->assertSee('Master ini sudah diarsipkan');
    }
}
