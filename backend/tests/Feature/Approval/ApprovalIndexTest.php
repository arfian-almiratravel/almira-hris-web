<?php

namespace Tests\Feature\Approval;

use App\Models\Membership;
use App\Models\Tenant;
use Tests\Feature\Approval\Support\ApprovalTestCase;
use Tests\Feature\Ui\Concerns\ReadsTableLinks;

class ApprovalIndexTest extends ApprovalTestCase
{
    use ReadsTableLinks;

    public function test_index_lists_only_assigned_and_active_delegate_instances(): void
    {
        $tenant = $this->makeTenant('Tenant T12 Index');
        [$managerUser, $manager] = $this->makeMember($tenant, 'Manager');
        [$otherUser, $otherManager] = $this->makeMember($tenant, 'Manager');
        [$delegateUser, $delegate] = $this->makeMember($tenant, 'Manager');
        [$requesterUser, $requester] = $this->makeMember($tenant, 'Employee');

        $rule = $this->approvalRule($tenant);
        $this->approvalStep($rule);

        $assigned = $this->approvalInstance($tenant, $rule, $manager);
        $other = $this->approvalInstance($tenant, $rule, $otherManager);
        $delegated = $this->approvalInstance($tenant, $rule, $manager);
        $decided = $this->approvalInstance($tenant, $rule, $manager, 'leave_request', null, [
            'status' => 'rejected',
            'version' => 2,
        ]);
        $this->delegation($tenant, $manager, $delegate);

        $this->registerSubjectForTenant($tenant, 'leave_request', 'leave', $assigned->approvable_id, [
            'requester_membership_id' => $requester->id,
            'employee_id' => $requester->employee_id,
        ]);
        $this->registerSubjectForTenant($tenant, 'leave_request', 'leave', $other->approvable_id, [
            'requester_membership_id' => $requester->id,
            'employee_id' => $requester->employee_id,
        ]);
        $this->registerSubjectForTenant($tenant, 'leave_request', 'leave', $delegated->approvable_id, [
            'requester_membership_id' => $requester->id,
            'employee_id' => $requester->employee_id,
        ]);
        $this->registerSubjectForTenant($tenant, 'leave_request', 'leave', $decided->approvable_id, [
            'requester_membership_id' => $requester->id,
            'employee_id' => $requester->employee_id,
            'status' => 'rejected',
        ]);

        $this->loginAs($managerUser, $manager, $tenant);
        $response = $this->get('/approvals');

        $response->assertOk();
        $response->assertSee(url('/approvals/'.$assigned->id), false);
        $response->assertSee(url('/approvals/'.$delegated->id), false);
        $response->assertDontSee(url('/approvals/'.$other->id), false);
        $response->assertDontSee(url('/approvals/'.$decided->id), false);

        $rejected = $this->get('/approvals?status=rejected');
        $rejected->assertOk();
        $rejected->assertSee(url('/approvals/'.$decided->id), false);
        $rejected->assertDontSee(url('/approvals/'.$assigned->id), false);

        $this->actingAs($delegateUser);
        $this->withSession($this->sessionFor($tenant, $delegate));
        $delegateResponse = $this->get('/approvals');
        $delegateResponse->assertOk();
        $delegateResponse->assertSee(url('/approvals/'.$delegated->id), false);
        $delegateResponse->assertSee(url('/approvals/'.$assigned->id), false);
        $delegateResponse->assertDontSee(url('/approvals/'.$other->id), false);
        $delegateResponse->assertSee('via delegasi', false);
    }

    public function test_employee_auditor_and_inactive_membership_are_denied_the_assigned_list(): void
    {
        $tenant = $this->makeTenant('Tenant T12 Denied');
        [$employeeUser, $employee] = $this->makeMember($tenant, 'Employee');
        [$auditorUser, $auditor] = $this->makeMember($tenant, 'Auditor');

        $this->loginAs($employeeUser, $employee, $tenant);
        $this->get('/approvals')->assertForbidden();

        $this->actingAs($auditorUser);
        $this->withSession($this->sessionFor($tenant, $auditor));
        $this->get('/approvals')->assertForbidden();
    }

    public function test_invalid_query_sort_returns_422_without_data(): void
    {
        $tenant = $this->makeTenant('Tenant T12 Query');
        [$managerUser, $manager] = $this->makeMember($tenant, 'Manager');

        $this->loginAs($managerUser, $manager, $tenant);

        $this->get('/approvals?sort=evil')->assertStatus(422);
        $this->get('/approvals?sort=period')->assertStatus(422);
        $this->get('/approvals?per_page=1000')->assertStatus(422);
        $this->get('/approvals?unknown=1')->assertStatus(422);
    }

    public function test_tenant_switch_never_leaks_other_tenant_instances(): void
    {
        $alpha = $this->makeTenant('Tenant Alpha T12');
        $beta = $this->makeTenant('Tenant Beta T12');

        [$managerUser, $manager] = $this->makeMember($alpha, 'Manager');
        [$betaManagerUser, $betaManager] = $this->makeMember($beta, 'Manager');

        $alphaRule = $this->approvalRule($alpha);
        $this->approvalStep($alphaRule);
        $betaRule = $this->approvalRule($beta);
        $this->approvalStep($betaRule);

        $alphaInstance = $this->approvalInstance($alpha, $alphaRule, $manager);
        $betaInstance = $this->approvalInstance($beta, $betaRule, $betaManager);

        $this->registerSubjectForTenant($alpha, 'leave_request', 'leave', $alphaInstance->approvable_id);
        $this->registerSubjectForTenant($beta, 'leave_request', 'leave', $betaInstance->approvable_id);

        $this->loginAs($managerUser, $manager, $alpha);
        $response = $this->get('/approvals');

        $response->assertOk();
        $response->assertSee(url('/approvals/'.$alphaInstance->id), false);
        $response->assertDontSee(url('/approvals/'.$betaInstance->id), false);
    }

    public function test_sort_and_pagination_links_preserve_approval_query_parameters(): void
    {
        $tenant = $this->makeTenant('Tenant T12 Table Links');
        [$managerUser, $manager] = $this->makeMember($tenant, 'Manager');

        $rule = $this->approvalRule($tenant);
        $this->approvalStep($rule);

        for ($i = 0; $i < 26; $i++) {
            $instance = $this->approvalInstance($tenant, $rule, $manager);
            $this->registerSubjectForTenant($tenant, 'leave_request', 'leave', $instance->approvable_id);
        }

        $this->loginAs($managerUser, $manager, $tenant);

        $response = $this->get('/approvals?q=leave&status=all&feature=leave&sort=status&direction=asc&per_page=25&page=2');
        $response->assertOk();

        $html = (string) $response->getContent();

        $response->assertDontSee('data-demo-action="Urutkan', false);
        $response->assertSee('aria-sort="ascending"', false);

        $sortLinks = $this->tableLinkQueries($html, 'sort-button');

        // "Diajukan" column maps to submitted_at, not its display key.
        $submittedSort = $this->firstLinkMatching($sortLinks, ['sort' => 'submitted_at']);
        $this->assertNotNull($submittedSort);
        $this->assertSame('asc', $submittedSort['direction']);
        $this->assertSame('1', $submittedSort['page']);
        $this->assertSame('leave', $submittedSort['q']);
        $this->assertSame('all', $submittedSort['status']);
        $this->assertSame('leave', $submittedSort['feature']);
        $this->assertSame('25', $submittedSort['per_page']);

        $statusSort = $this->firstLinkMatching($sortLinks, ['sort' => 'status']);
        $this->assertNotNull($statusSort);
        $this->assertSame('desc', $statusSort['direction']);
        $this->assertSame('1', $statusSort['page']);

        $pageLinks = $this->tableLinkQueries($html, 'page-link');
        $previous = $this->firstLinkMatching($pageLinks, ['page' => '1']);
        $this->assertNotNull($previous);
        $this->assertSame('leave', $previous['q']);
        $this->assertSame('all', $previous['status']);
        $this->assertSame('leave', $previous['feature']);
        $this->assertSame('status', $previous['sort']);
        $this->assertSame('asc', $previous['direction']);
        $this->assertSame('25', $previous['per_page']);
    }

    /**
     * @return array<string, int|string>
     */
    private function sessionFor(Tenant $tenant, Membership $membership): array
    {
        return [
            'auth.tenant_id' => $tenant->id,
            'auth.membership_id' => $membership->id,
            'auth.membership_role' => (string) ($membership->getRoleNames()->first() ?? 'Employee'),
            'auth.tenant_name' => $tenant->name,
            'auth.authenticated_at' => now()->timestamp,
            'auth.absolute_expires_at' => now()->addHours(12)->timestamp,
        ];
    }
}
