<?php

namespace Tests\Feature\Authorization;

use App\Models\Grade;
use App\Models\JobLevel;
use App\Models\JobPosition;
use App\Models\OrgUnit;
use App\Policies\GradePolicy;
use App\Policies\JobLevelPolicy;
use App\Policies\JobPositionPolicy;
use App\Policies\OrgUnitPolicy;

class OrganizationPolicyTest extends AuthorizationTestCase
{
    public function test_admin_and_hr_can_manage_every_master(): void
    {
        $alpha = $this->makeTenant('Tenant Alpha');
        $org = OrgUnit::factory()->create(['tenant_id' => $alpha->id]);
        $job = JobPosition::factory()->create(['tenant_id' => $alpha->id]);
        $level = JobLevel::factory()->create(['tenant_id' => $alpha->id]);
        $grade = Grade::factory()->create(['tenant_id' => $alpha->id]);

        foreach ([$this->makeMember($alpha, 'Admin'), $this->makeMember($alpha, 'HR')] as [$user, $membership]) {
            $this->activate($user, $membership);

            foreach ([
                [new OrgUnitPolicy, $org],
                [new JobPositionPolicy, $job],
                [new JobLevelPolicy, $level],
                [new GradePolicy, $grade],
            ] as [$policy, $record]) {
                $this->assertTrue($policy->viewAny($user));
                $this->assertTrue($policy->view($user, $record));
                $this->assertTrue($policy->create($user));
                $this->assertTrue($policy->update($user, $record));
                $this->assertTrue($policy->archive($user, $record));
            }
        }
    }

    public function test_manager_employee_and_auditor_cannot_manage_masters(): void
    {
        $alpha = $this->makeTenant('Tenant Alpha');
        $org = OrgUnit::factory()->create(['tenant_id' => $alpha->id]);
        $policy = new OrgUnitPolicy;

        foreach (['Manager', 'Employee', 'Auditor'] as $role) {
            [$user, $membership] = $this->makeMember($alpha, $role);
            $this->activate($user, $membership);

            $this->assertFalse($policy->viewAny($user));
            $this->assertFalse($policy->view($user, $org));
            $this->assertFalse($policy->create($user));
            $this->assertFalse($policy->update($user, $org));
            $this->assertFalse($policy->archive($user, $org));
        }
    }

    public function test_cross_tenant_master_is_denied_even_for_admin(): void
    {
        $alpha = $this->makeTenant('Tenant Alpha');
        $beta = $this->makeTenant('Tenant Beta');
        $betaOrg = OrgUnit::factory()->create(['tenant_id' => $beta->id]);

        [$user, $membership] = $this->makeMember($alpha, 'Admin');
        $this->activate($user, $membership);

        $policy = new OrgUnitPolicy;

        $this->assertFalse($policy->view($user, $betaOrg));
        $this->assertFalse($policy->update($user, $betaOrg));
        $this->assertFalse($policy->archive($user, $betaOrg));
    }
}
