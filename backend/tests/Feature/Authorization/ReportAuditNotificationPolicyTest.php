<?php

namespace Tests\Feature\Authorization;

use App\Models\Tenant;
use App\Policies\AuditEventPolicy;
use App\Policies\NotificationPolicy;
use App\Policies\ReportJobPolicy;
use App\Policies\ReportPolicy;
use Tests\Feature\Authorization\Support\OwnedByMembershipStub;
use Tests\Feature\Authorization\Support\TenantResourceStub;

class ReportAuditNotificationPolicyTest extends AuthorizationTestCase
{
    private Tenant $alpha;

    private Tenant $beta;

    protected function setUp(): void
    {
        parent::setUp();

        $this->alpha = $this->makeTenant('Tenant Alpha');
        $this->beta = $this->makeTenant('Tenant Beta');
    }

    public function test_report_permissions_follow_the_role_matrix(): void
    {
        $policy = new ReportPolicy;

        foreach (['Admin', 'HR', 'Manager', 'Employee'] as $role) {
            [$user, $membership] = $this->makeMember($this->alpha, $role);
            $this->activate($user, $membership);

            $this->assertTrue($policy->viewAny($user), $role);
            $this->assertTrue($policy->export($user), $role);
        }

        [$auditor, $auditorMembership] = $this->makeMember($this->alpha, 'Auditor');
        $this->activate($auditor, $auditorMembership);

        $this->assertFalse($policy->viewAny($auditor));
        $this->assertFalse($policy->export($auditor));
    }

    public function test_job_metadata_is_admin_and_auditor_only_and_retry_is_admin_only(): void
    {
        $policy = new ReportJobPolicy;
        $job = new TenantResourceStub($this->alpha->id);

        foreach (['Admin' => true, 'Auditor' => true, 'HR' => false, 'Manager' => false, 'Employee' => false] as $role => $expected) {
            [$user, $membership] = $this->makeMember($this->alpha, $role);
            $this->activate($user, $membership);

            $this->assertSame($expected, $policy->viewAny($user), $role);
            $this->assertSame($expected, $policy->view($user, $job), $role);
            $this->assertSame($role === 'Admin', $policy->retry($user, $job), $role);
        }

        [$admin, $adminMembership] = $this->makeMember($this->alpha, 'Admin');
        $this->activate($admin, $adminMembership);

        $this->assertFalse($policy->view($admin, new TenantResourceStub($this->beta->id)));
        $this->assertFalse($policy->retry($admin, new TenantResourceStub($this->beta->id)));
    }

    public function test_audit_metadata_is_admin_and_auditor_only(): void
    {
        $policy = new AuditEventPolicy;
        $event = new TenantResourceStub($this->alpha->id);

        foreach (['Admin' => true, 'Auditor' => true, 'HR' => false, 'Manager' => false, 'Employee' => false] as $role => $expected) {
            [$user, $membership] = $this->makeMember($this->alpha, $role);
            $this->activate($user, $membership);

            $this->assertSame($expected, $policy->viewAny($user), $role);
            $this->assertSame($expected, $policy->view($user, $event), $role);
        }
    }

    public function test_notifications_are_owned_by_one_membership_in_the_active_tenant(): void
    {
        $policy = new NotificationPolicy;

        [$owner, $ownerMembership] = $this->makeMember($this->alpha, 'Employee');
        [$other, $otherMembership] = $this->makeMember($this->alpha, 'Employee');

        $own = new OwnedByMembershipStub($this->alpha->id, $ownerMembership->id);
        $otherNotification = new OwnedByMembershipStub($this->alpha->id, $otherMembership->id);
        $crossTenant = new OwnedByMembershipStub($this->beta->id, $ownerMembership->id);

        $this->activate($owner, $ownerMembership);

        $this->assertTrue($policy->viewAny($owner));
        $this->assertTrue($policy->view($owner, $own));
        $this->assertTrue($policy->read($owner, $own));
        $this->assertTrue($policy->open($owner, $own));
        $this->assertTrue($policy->readAll($owner));
        $this->assertFalse($policy->view($owner, $otherNotification));
        $this->assertFalse($policy->view($owner, $crossTenant));

        $this->activate($other, $otherMembership);
        $this->assertFalse($policy->view($other, $own));
    }
}
