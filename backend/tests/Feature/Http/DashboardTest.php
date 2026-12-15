<?php

namespace Tests\Feature\Http;

use App\Models\AttendanceEvent;
use App\Models\AuditEvent;
use App\Models\Employee;
use App\Models\EmployeePrivate;
use App\Models\Invitation;
use App\Models\LeaveAccount;
use App\Models\LeavePolicy;
use App\Models\LeaveRequest;
use App\Models\Membership;
use App\Models\Notification;
use App\Models\ScheduleAssignment;
use App\Models\Shift;
use App\Models\Tenant;
use App\Models\TenantContext;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class DashboardTest extends HttpTestCase
{
    public function test_authenticated_member_sees_trusted_tenant_and_user_context(): void
    {
        $tenant = $this->makeTenant('Tenant Dashboard');
        [$user, $membership] = $this->makeMember($tenant);

        $response = $this->actingAs($user)
            ->withSession($this->sessionContext($tenant, $membership, 'Employee'))
            ->get('/app');

        $response->assertOk();
        $response->assertSee('data-dashboard', false);
        $response->assertSee('Beranda');
        $response->assertSee('Tenant Dashboard');
        $response->assertSee($user->name);
        $response->assertSee('Employee');
        $response->assertSee('data-auth-user-menu', false);
        $response->assertSee('action="'.route('logout').'"', false);
    }

    public function test_dashboard_redirects_when_the_session_tenant_context_is_missing(): void
    {
        $tenant = $this->makeTenant();
        [$user] = $this->makeMember($tenant);

        // Authenticated but with no trusted membership/tenant session keys.
        $this->actingAs($user)->get('/app')->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_dashboard_domain_queries_are_tenant_scoped_and_never_touch_private_profile(): void
    {
        $this->seed(PermissionSeeder::class);

        $tenant = $this->makeTenant('Tenant Query Log');
        [$adminUser, $adminMembership] = $this->makeMember($tenant);
        $adminMembership->syncRoles(['Admin']);

        $this->seedDashboardData($tenant, $adminMembership);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->actingAs($adminUser)
            ->withSession($this->sessionContext($tenant, $adminMembership, 'Admin'))
            ->get('/app')
            ->assertOk();

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertNotEmpty($queries);

        // Every domain table read must stay tenant-scoped (fail-closed) and the
        // private employee profile must never be touched by the dashboard.
        $domainTables = [
            'employees',
            'employment_assignments',
            'attendance_events',
            'attendance_corrections',
            'schedule_assignments',
            'shifts',
            'leave_requests',
            'leave_accounts',
            'leave_policies',
            'leave_ledger',
            'approval_instances',
            'invitations',
            'notifications',
            'audit_events',
            'delegations',
            'report_exports',
        ];

        $domainQueries = 0;

        foreach ($queries as $entry) {
            $sql = strtolower((string) ($entry['query'] ?? ''));

            $this->assertStringNotContainsString('employee_private', $sql, "Dashboard must not query employee_private: {$sql}");

            foreach ($domainTables as $table) {
                if (preg_match('/\b'.preg_quote($table, '/').'\b/', $sql) !== 1) {
                    continue;
                }

                $domainQueries++;

                $this->assertMatchesRegularExpression(
                    '/(?:`tenant_id`|"tenant_id"|tenant_id)\s*[=<>]/i',
                    $sql,
                    "Dashboard query for [{$table}] must filter on tenant_id: {$sql}",
                );
            }
        }

        $this->assertGreaterThanOrEqual(3, $domainQueries, 'Expected the dashboard to execute tenant-scoped domain queries.');
    }

    public function test_dashboard_view_and_partials_contain_no_database_access(): void
    {
        $files = array_merge(
            [resource_path('views/dashboard.blade.php')],
            File::allFiles(resource_path('views/dashboard')),
        );

        $this->assertNotEmpty($files);

        foreach ($files as $file) {
            $path = is_string($file) ? $file : $file->getPathname();
            $source = (string) file_get_contents($path);

            foreach (['DB::', '::query(', '->where(', '->get()', 'Model::'] as $needle) {
                $this->assertStringNotContainsString($needle, $source, "Dashboard view [{$path}] must not contain [{$needle}].");
            }
        }
    }

    private function seedDashboardData(Tenant $tenant, Membership $adminMembership): void
    {
        $today = TenantContext::runWithoutTenant(fn (): string => now('Asia/Jakarta')->toDateString());

        $employee = Employee::factory()->create([
            'tenant_id' => $tenant->id,
            'employee_number' => 'EMP-LOG-1',
            'full_name' => 'Synthetic Dashboard Employee',
            'status' => 'active',
            'version' => 1,
        ]);

        EmployeePrivate::factory()->create([
            'tenant_id' => $tenant->id,
            'employee_id' => $employee->id,
            'nik_encrypted' => 'NIK-QUERY-LOG-SECRET',
            'npwp_encrypted' => 'NPWP-QUERY-LOG-SECRET',
        ]);

        $shift = new Shift;
        $shift->forceFill([
            'tenant_id' => $tenant->id,
            'name' => 'Reguler',
            'start_time' => '08:00:00',
            'end_time' => '17:00:00',
            'spans_next_day' => false,
            'break_minutes' => 60,
            'effective_from' => '2020-01-01',
            'effective_to' => null,
            'archived_at' => null,
        ])->save();

        $schedule = new ScheduleAssignment;
        $schedule->forceFill([
            'tenant_id' => $tenant->id,
            'employee_id' => $employee->id,
            'shift_id' => $shift->id,
            'work_date' => $today,
            'status' => ScheduleAssignment::STATUS_SCHEDULED,
        ])->save();

        $event = new AttendanceEvent;
        $event->forceFill([
            'tenant_id' => $tenant->id,
            'employee_id' => $employee->id,
            'client_event_id' => 'log-'.strtoupper(bin2hex(random_bytes(6))),
            'external_id' => null,
            'event_type' => AttendanceEvent::TYPE_CLOCK_IN,
            'occurred_at' => now()->utc()->format('Y-m-d H:i:s'),
            'received_at' => now()->utc()->format('Y-m-d H:i:s'),
            'work_date' => $today,
            'source' => AttendanceEvent::SOURCE_WEB,
            'source_ip' => null,
            'source_user_agent' => null,
            'corrects_event_id' => null,
            'status' => AttendanceEvent::STATUS_RECORDED,
        ])->save();

        $policy = new LeavePolicy;
        $policy->forceFill([
            'tenant_id' => $tenant->id,
            'code' => 'ANNUAL',
            'name' => 'Cuti Tahunan',
            'balance_type' => LeavePolicy::BALANCE_FIXED,
            'unit' => LeavePolicy::UNIT_DAY,
            'accrual_rule' => null,
            'expiry_rule' => null,
            'allow_negative' => false,
            'allow_half_day' => true,
            'allow_hour' => true,
            'default_grant' => '12.00',
            'effective_from' => '2020-01-01',
            'effective_to' => null,
            'version' => 1,
            'archived_at' => null,
        ])->save();

        $account = new LeaveAccount;
        $account->forceFill([
            'tenant_id' => $tenant->id,
            'employee_id' => $employee->id,
            'leave_policy_id' => $policy->id,
            'period_start' => $today,
            'period_end' => $today,
            'unit' => LeavePolicy::UNIT_DAY,
            'opening_balance' => '12.00',
            'balance_cache' => '12.00',
        ])->save();

        $request = new LeaveRequest;
        $request->forceFill([
            'tenant_id' => $tenant->id,
            'employee_id' => $employee->id,
            'leave_account_id' => $account->id,
            'leave_policy_id' => $policy->id,
            'leave_policy_version' => 1,
            'requester_membership_id' => $adminMembership->id,
            'requested_by_membership_id' => $adminMembership->id,
            'start_date' => $today,
            'end_date' => $today,
            'duration_type' => LeaveRequest::DURATION_FULL_DAY,
            'half_day_period' => null,
            'start_time' => null,
            'end_time' => null,
            'quantity' => '1.00',
            'unit' => LeavePolicy::UNIT_DAY,
            'request_type' => LeaveRequest::TYPE_LEAVE,
            'reason' => 'Keperluan sintetis.',
            'status' => LeaveRequest::STATUS_APPROVED,
            'version' => 1,
            'policy_snapshot' => $policy->snapshot(),
            'submitted_at' => now(),
            'decided_at' => now(),
            'cancellation_reason' => null,
            'cancelled_at' => null,
            'cancelled_by_membership_id' => null,
        ])->save();

        $notification = new Notification;
        $notification->forceFill([
            'id' => (string) Str::uuid(),
            'tenant_id' => $tenant->id,
            'type' => 'test.notification',
            'notifiable_type' => (new Membership)->getMorphClass(),
            'notifiable_id' => $adminMembership->id,
            'data' => ['title' => 'Notifikasi query log'],
            'read_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ])->save();

        $invited = Membership::factory()->create([
            'tenant_id' => $tenant->id,
            'user_id' => User::factory()->create()->id,
            'employee_id' => null,
            'status' => 'invited',
            'joined_at' => null,
        ]);

        $invitation = new Invitation;
        $invitation->forceFill([
            'tenant_id' => $tenant->id,
            'membership_id' => $invited->id,
            'email' => 'invite-log@example.invalid',
            'token_hash' => hash('sha256', Str::random(40)),
            'status' => 'invited',
            'expires_at' => now()->addHours(72),
            'accepted_at' => null,
            'invited_by_membership_id' => $adminMembership->id,
        ])->save();

        $audit = new AuditEvent;
        $audit->forceFill([
            'tenant_id' => $tenant->id,
            'actor_membership_id' => $adminMembership->id,
            'action' => 'dashboard.query_log',
            'entity_type' => 'employee',
            'entity_id' => $employee->id,
            'outcome' => AuditEvent::OUTCOME_SUCCESS,
            'correlation_id' => null,
            'changed_fields' => null,
            'ip_address' => null,
            'user_agent' => null,
        ])->save();
    }
}
