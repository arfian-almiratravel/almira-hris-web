<?php

namespace Tests\Feature\Employee;

use App\Models\AuditEvent;
use App\Models\TenantContext;
use Tests\Feature\Ui\Concerns\ReadsTableLinks;

class EmployeeDirectoryTest extends EmployeeTestCase
{
    use ReadsTableLinks;

    public function test_sort_and_pagination_links_preserve_directory_query_parameters(): void
    {
        $this->loginAdmin();

        for ($i = 1; $i <= 26; $i++) {
            $this->employee($this->tenant, [
                'employee_number' => sprintf('EMP-%03d', $i),
                'full_name' => sprintf('Employee %02d', $i),
                'join_date' => '2021-01-01',
            ]);
        }

        $response = $this->get('/employees?q=Employee&status=active&sort=join_date&direction=asc&per_page=25&page=2');
        $response->assertOk();

        $html = (string) $response->getContent();

        // Sortable headers are real GET links now, not demo buttons.
        $response->assertDontSee('data-demo-action="Urutkan', false);
        $response->assertSee('aria-sort="ascending"', false);

        $sortLinks = $this->tableLinkQueries($html, 'sort-button');
        $this->assertNotEmpty($sortLinks);

        // A non-active column maps to its database key and starts ascending.
        $nameSort = $this->firstLinkMatching($sortLinks, ['sort' => 'full_name']);
        $this->assertNotNull($nameSort);
        $this->assertSame('asc', $nameSort['direction']);
        $this->assertSame('1', $nameSort['page']);
        $this->assertSame('Employee', $nameSort['q']);
        $this->assertSame('active', $nameSort['status']);
        $this->assertSame('25', $nameSort['per_page']);

        // The active column toggles to the opposite direction and resets page.
        $joinSort = $this->firstLinkMatching($sortLinks, ['sort' => 'join_date']);
        $this->assertNotNull($joinSort);
        $this->assertSame('desc', $joinSort['direction']);
        $this->assertSame('1', $joinSort['page']);

        // Pagination keeps search/filter/sort/direction/per_page and only
        // changes the page number.
        $pageLinks = $this->tableLinkQueries($html, 'page-link');
        $previous = $this->firstLinkMatching($pageLinks, ['page' => '1']);
        $this->assertNotNull($previous);
        $this->assertSame('Employee', $previous['q']);
        $this->assertSame('active', $previous['status']);
        $this->assertSame('join_date', $previous['sort']);
        $this->assertSame('asc', $previous['direction']);
        $this->assertSame('25', $previous['per_page']);
    }

    public function test_admin_directory_is_server_side_with_filters_sort_and_no_private_fields(): void
    {
        $this->loginAdmin();

        $alpha = $this->employee($this->tenant, [
            'employee_number' => 'EMP-001',
            'full_name' => 'Alpha One',
            'join_date' => '2021-01-01',
        ]);
        $this->employeePrivate($alpha, ['nik_encrypted' => '9999888877776666']);
        $this->assignment($alpha);

        $beta = $this->employee($this->tenant, [
            'employee_number' => 'EMP-002',
            'full_name' => 'Beta Two',
            'join_date' => '2022-01-01',
        ]);
        $betaOrg = $this->orgUnit($this->tenant, ['name' => 'Finance Unit', 'code' => 'FIN']);
        $this->assignment($beta, ['org_unit_id' => $betaOrg->id, 'org_unit_name' => 'Finance Unit']);

        $response = $this->get(route('employees.index'));

        $response->assertOk();
        $response->assertViewIs('employees.index');
        $response->assertSee('Alpha One');
        $response->assertSee('Beta Two');
        $response->assertDontSee('9999888877776666');
        $response->assertDontSee('NIK');

        $table = $response->viewData('table');
        $this->assertSame(2, $table['pagination']['total']);
        $this->assertSame(2, count($table['rows']));
        $this->assertTrue($response->viewData('can')['create']);

        // Sort descending by name and filter by org unit.
        $sorted = $this->get(route('employees.index', ['sort' => 'full_name', 'direction' => 'desc']));
        $sorted->assertOk();
        $this->assertSame('Beta Two', $sorted->viewData('table')['rows'][0]['cells']['name']['text']);

        $filtered = $this->get(route('employees.index', ['org_unit_id' => $betaOrg->id]));
        $filtered->assertOk();
        $filteredRows = $filtered->viewData('table')['rows'];
        $this->assertCount(1, $filteredRows);
        $this->assertSame('Beta Two', $filteredRows[0]['cells']['name']['text']);

        $searched = $this->get(route('employees.index', ['q' => 'Alpha']));
        $this->assertCount(1, $searched->viewData('table')['rows']);
    }

    public function test_manager_scope_is_direct_reports_plus_self_and_employee_scope_is_self_only(): void
    {
        $manager = $this->employee($this->tenant, ['employee_number' => 'EMP-M', 'full_name' => 'Manager One']);
        $direct = $this->employee($this->tenant, ['employee_number' => 'EMP-D', 'full_name' => 'Direct Report']);
        $other = $this->employee($this->tenant, ['employee_number' => 'EMP-O', 'full_name' => 'Other Employee']);

        $this->assignment($manager);
        $this->assignment($direct, [], $manager);
        $this->assignment($other);

        [$managerUser, $managerMembership] = $this->makeMember($this->tenant, 'Manager', $manager);
        $this->loginAs($managerUser, $managerMembership, $this->tenant);

        $response = $this->get(route('employees.index'));
        $response->assertOk();

        $names = array_map(
            static fn (array $row): string => $row['cells']['name']['text'],
            $response->viewData('table')['rows'],
        );

        sort($names);
        $this->assertSame(['Direct Report', 'Manager One'], $names);

        // Employee self only.
        [$employeeUser, $employeeMembership] = $this->makeMember($this->tenant, 'Employee', $direct);
        $this->loginAs($employeeUser, $employeeMembership, $this->tenant);

        $selfResponse = $this->get(route('employees.index'));
        $selfResponse->assertOk();
        $selfNames = array_map(
            static fn (array $row): string => $row['cells']['name']['text'],
            $selfResponse->viewData('table')['rows'],
        );
        $this->assertSame(['Direct Report'], $selfNames);
    }

    public function test_auditor_is_denied_and_cross_tenant_employee_returns_404(): void
    {
        [$auditor, $auditorMembership] = $this->makeMember($this->tenant, 'Auditor');
        $this->loginAs($auditor, $auditorMembership, $this->tenant);

        $this->get(route('employees.index'))->assertForbidden();

        $beta = $this->makeTenant('Tenant Beta');
        $betaEmployee = $this->employee($beta, ['employee_number' => 'BETA-1']);

        $this->loginAdmin();
        $this->get(route('employees.show', $betaEmployee))->assertNotFound();
    }

    public function test_invalid_query_parameters_return_422_without_data(): void
    {
        $this->loginAdmin();

        $this->get(route('employees.index', ['sort' => 'salary']))->assertStatus(422);
        $this->get(route('employees.index', ['direction' => 'sideways']))->assertStatus(422);
        $this->get(route('employees.index', ['per_page' => 500]))->assertStatus(422);
        $this->get(route('employees.index', ['unknown' => 'x']))->assertStatus(422);
    }

    public function test_private_field_masking_depends_on_actor(): void
    {
        $employee = $this->employee($this->tenant, ['employee_number' => 'EMP-P', 'full_name' => 'Private Person']);
        $this->employeePrivate($employee, [
            'nik_encrypted' => '1234567890123456',
            'npwp_encrypted' => '9876543210987654',
        ]);

        // Admin/HR full.
        $this->loginAdmin();
        $adminView = $this->get(route('employees.show', $employee));
        $adminView->assertOk();
        $adminPrivate = $adminView->viewData('employee')['private'];
        $this->assertSame('1234567890123456', $adminPrivate['nik']['value']);
        $this->assertFalse($adminPrivate['nik']['masked']);

        // Employee self: masked to the last four digits only.
        [$employeeUser, $employeeMembership] = $this->makeMember($this->tenant, 'Employee', $employee);
        $this->loginAs($employeeUser, $employeeMembership, $this->tenant);
        $selfView = $this->get(route('employees.show', $employee));
        $selfView->assertOk();
        $selfPrivate = $selfView->viewData('employee')['private'];
        $this->assertTrue($selfPrivate['nik']['masked']);
        $this->assertStringEndsWith('3456', $selfPrivate['nik']['value']);
        $this->assertNotSame('1234567890123456', $selfPrivate['nik']['value']);
        $this->assertSame($employeeUser->email, $selfView->viewData('account')['login_email']);

        // Manager: no `private` key at all.
        $manager = $this->employee($this->tenant, ['employee_number' => 'EMP-M2', 'full_name' => 'Manager Two']);
        $this->assignment($manager);
        $this->assignment($employee, ['manager_employee_id' => $manager->id], $manager);
        [$managerUser, $managerMembership] = $this->makeMember($this->tenant, 'Manager', $manager);
        $this->loginAs($managerUser, $managerMembership, $this->tenant);
        $managerView = $this->get(route('employees.show', $employee));
        $managerView->assertOk();
        $this->assertArrayNotHasKey('private', $managerView->viewData('employee'));
    }

    public function test_denied_and_private_access_are_audited_without_pii(): void
    {
        $employee = $this->employee($this->tenant, ['employee_number' => 'EMP-AUDIT', 'full_name' => 'Audit Person']);
        $this->employeePrivate($employee, ['nik_encrypted' => '1234567890123456']);
        $this->assignment($employee);

        $this->loginAdmin();
        $this->get(route('employees.show', $employee))->assertOk();

        TenantContext::runWithoutTenant(function (): void {
            $private = AuditEvent::query()->where('action', 'employee.private.view')->firstOrFail();
            $this->assertSame('success', $private->outcome);
            $this->assertSame([], $private->changed_fields ?? []);
            $this->assertStringNotContainsString('1234567890123456', json_encode($private->changed_fields));
        });

        [$auditor, $auditorMembership] = $this->makeMember($this->tenant, 'Auditor');
        $this->loginAs($auditor, $auditorMembership, $this->tenant);
        $this->get(route('employees.index'))->assertForbidden();

        TenantContext::runWithoutTenant(function (): void {
            $denied = AuditEvent::query()->where('action', 'employee.access.denied')->firstOrFail();
            $this->assertSame('denied', $denied->outcome);
            $this->assertSame([], $denied->changed_fields ?? []);
        });
    }

    public function test_employee_detail_includes_current_assignment_and_history(): void
    {
        $this->loginAdmin();

        $employee = $this->employee($this->tenant, ['employee_number' => 'EMP-H', 'full_name' => 'History Person']);
        $this->assignment($employee);

        $response = $this->get(route('employees.show', $employee));

        $response->assertOk();
        $this->assertNotNull($response->viewData('currentAssignment'));
        $this->assertCount(1, $response->viewData('assignmentHistory'));
        $this->assertSame($employee->id, $response->viewData('employee')['id']);
    }

    public function test_inactive_membership_cannot_access_directory(): void
    {
        [, $membership] = $this->makeMember($this->tenant, 'Admin', null, 'inactive');
        $user = $membership->user;
        $this->loginAs($user, $membership, $this->tenant);

        // EnsureActiveMembership revokes an inactive session and redirects.
        $this->get(route('employees.index'))->assertRedirect(route('login'));
    }
}
