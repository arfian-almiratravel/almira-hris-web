<?php

namespace Tests\Feature\Notifications;

use App\Models\AuditEvent;
use App\Models\LeaveRequest;
use App\Models\Notification;
use App\Models\OutboxEvent;
use App\Models\TenantContext;
use App\Services\Outbox\OutboxService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Feature\Reports\ReportsTestCase;

class NotificationTest extends ReportsTestCase
{
    public function test_notification_centre_only_lists_own_membership_and_tenant(): void
    {
        $tenant = $this->makeTenant('Tenant Alpha');
        $other = $this->makeTenant('Tenant Beta');

        [$ownerUser, $ownerMembership] = $this->makeMember($tenant, 'Employee');
        [, $otherMembership] = $this->makeMember($tenant, 'Employee');
        [, $betaMembership] = $this->makeMember($other, 'Employee');

        $this->makeNotification($tenant, $ownerMembership, [
            'title' => 'Milik sendiri',
            'data_minimal' => ['Aman' => 'ok', 'NIK' => '123456789'],
        ]);
        $this->makeNotification($tenant, $otherMembership, ['title' => 'Milik orang lain']);
        $this->makeNotification($other, $betaMembership, ['title' => 'Milik tenant lain']);

        $this->loginAs($ownerUser, $ownerMembership, $tenant);
        $this->get(route('notifications.index'))
            ->assertOk()
            ->assertSee('Milik sendiri')
            ->assertSee('Aman')
            ->assertDontSee('Milik orang lain')
            ->assertDontSee('Milik tenant lain')
            ->assertDontSee('123456789')
            ->assertSee('1 belum dibaca');
    }

    public function test_read_is_owner_only_and_idempotent(): void
    {
        $tenant = $this->makeTenant('Tenant Alpha');
        $other = $this->makeTenant('Tenant Beta');

        [$ownerUser, $ownerMembership] = $this->makeMember($tenant, 'Employee');
        [, $otherMembership] = $this->makeMember($tenant, 'Employee');
        [, $betaMembership] = $this->makeMember($other, 'Employee');

        $own = $this->makeNotification($tenant, $ownerMembership);
        $otherNotification = $this->makeNotification($tenant, $otherMembership);
        $crossTenant = $this->makeNotification($other, $betaMembership);

        $this->loginAs($ownerUser, $ownerMembership, $tenant);
        $this->post(route('notifications.read', $own))->assertRedirect();
        $first = TenantContext::runWithoutTenant(fn (): ?string => Notification::query()->withoutGlobalScopes()->findOrFail($own->id)->read_at?->toDateTimeString());

        $this->post(route('notifications.read', $own))->assertRedirect();
        $second = TenantContext::runWithoutTenant(fn (): ?string => Notification::query()->withoutGlobalScopes()->findOrFail($own->id)->read_at?->toDateTimeString());

        $this->assertNotNull($first);
        $this->assertSame($first, $second);
        $this->post(route('notifications.read', $otherNotification))->assertForbidden();
        $this->post(route('notifications.read', $crossTenant))->assertNotFound();
    }

    public function test_read_all_only_updates_active_membership_and_tenant(): void
    {
        $tenant = $this->makeTenant('Tenant Alpha');
        $other = $this->makeTenant('Tenant Beta');

        [$ownerUser, $ownerMembership] = $this->makeMember($tenant, 'Employee');
        [, $otherMembership] = $this->makeMember($tenant, 'Employee');
        [, $betaMembership] = $this->makeMember($other, 'Employee');

        $own = $this->makeNotification($tenant, $ownerMembership);
        $otherNotification = $this->makeNotification($tenant, $otherMembership);
        $crossTenant = $this->makeNotification($other, $betaMembership);

        $this->loginAs($ownerUser, $ownerMembership, $tenant);
        $this->post(route('notifications.read-all'))->assertRedirect(route('notifications.index'));

        $this->assertNotNull(TenantContext::runWithoutTenant(fn (): ?string => Notification::query()->withoutGlobalScopes()->findOrFail($own->id)->read_at?->toDateTimeString()));
        $this->assertNull(TenantContext::runWithoutTenant(fn (): ?string => Notification::query()->withoutGlobalScopes()->findOrFail($otherNotification->id)->read_at?->toDateTimeString()));
        $this->assertNull(TenantContext::runWithoutTenant(fn (): ?string => Notification::query()->withoutGlobalScopes()->findOrFail($crossTenant->id)->read_at?->toDateTimeString()));
    }

    public function test_open_rechecks_subject_permission_and_missing_subject(): void
    {
        $tenant = $this->makeTenant('Tenant Alpha');

        $ownerEmployee = $this->makeEmployee($tenant, 'EMP-001', 'Owner Employee');
        $otherEmployee = $this->makeEmployee($tenant, 'EMP-002', 'Other Employee');

        [$ownerUser, $ownerMembership] = $this->makeMember($tenant, 'Employee', $ownerEmployee);
        [, $otherMembership] = $this->makeMember($tenant, 'Employee', $otherEmployee);

        $policy = $this->makePolicy($tenant);

        $ownAccount = $this->makeAccount($tenant, $ownerEmployee, $policy);
        $ownRequest = $this->makeRequest($tenant, $ownerEmployee, $policy, $ownAccount, $ownerMembership, $ownerMembership);

        $otherAccount = $this->makeAccount($tenant, $otherEmployee, $policy);
        $otherRequest = $this->makeRequest($tenant, $otherEmployee, $policy, $otherAccount, $otherMembership, $otherMembership);

        $allowed = $this->makeNotification($tenant, $ownerMembership, [
            'subject_type' => 'leave_request',
            'subject_id' => $ownRequest->id,
        ]);
        $denied = $this->makeNotification($tenant, $ownerMembership, [
            'subject_type' => 'leave_request',
            'subject_id' => $otherRequest->id,
        ]);
        $missing = $this->makeNotification($tenant, $ownerMembership, [
            'subject_type' => 'leave_request',
            'subject_id' => (string) Str::ulid(),
        ]);

        $this->loginAs($ownerUser, $ownerMembership, $tenant);

        $this->get(route('notifications.open', $allowed))->assertRedirect(route('leave.show', $ownRequest));
        $this->get(route('notifications.open', $denied))->assertForbidden();
        $this->get(route('notifications.open', $missing))->assertNotFound();

        $this->get(route('notifications.index'))
            ->assertOk()
            ->assertSee('Buka')
            ->assertSee('subjek', false);
    }

    public function test_leave_approval_outbox_creates_one_minimal_notification_after_publish(): void
    {
        Queue::fake();

        $tenant = $this->makeTenant('Tenant Alpha');
        [$ownerUser, $ownerMembership] = $this->makeMember($tenant, 'Employee');
        $employee = $ownerMembership->employee ?? $this->makeEmployee($tenant, 'EMP-001', 'Owner Employee');
        $ownerMembership->forceFill(['employee_id' => $employee->id])->save();

        $policy = $this->makePolicy($tenant);
        $account = $this->makeAccount($tenant, $employee, $policy);
        $request = $this->makeRequest(
            $tenant,
            $employee,
            $policy,
            $account,
            $ownerMembership,
            $ownerMembership,
            ['status' => LeaveRequest::STATUS_APPROVED],
        );

        $event = TenantContext::runForTenant($tenant->id, fn (): OutboxEvent => app(OutboxService::class)->enqueue(
            tenantId: $tenant->id,
            eventType: 'leave.request.approved',
            payload: [
                'leave_request_id' => $request->id,
                'employee_id' => $employee->id,
                'quantity' => '3.00',
            ],
        ));

        $this->assertSame(0, TenantContext::runWithoutTenant(fn (): int => Notification::query()->withoutGlobalScopes()->count()));

        $this->assertTrue(app(OutboxService::class)->publish($event->id, $tenant->id));
        $this->assertFalse(app(OutboxService::class)->publish($event->id, $tenant->id));

        $notifications = TenantContext::runWithoutTenant(fn (): Collection => Notification::query()->withoutGlobalScopes()->get());
        $this->assertCount(1, $notifications);

        $notification = $notifications->first();
        $this->assertSame($ownerMembership->id, $notification->notifiable_id);
        $this->assertSame('leave.request.approved', $notification->type);
        $this->assertSame('leave_request', $notification->data['subject_type'] ?? null);
        $this->assertStringNotContainsString('NIK', json_encode($notification->data, JSON_THROW_ON_ERROR));

        $this->loginAs($ownerUser, $ownerMembership, $tenant);
        $this->get(route('notifications.index'))->assertOk()->assertSee('Pengajuan cuti disetujui');
    }

    public function test_read_and_open_audit_include_notification_entity_id(): void
    {
        $tenant = $this->makeTenant('Tenant Alpha');
        $employee = $this->makeEmployee($tenant, 'EMP-001', 'Owner Employee');
        [$user, $membership] = $this->makeMember($tenant, 'Employee', $employee);
        $policy = $this->makePolicy($tenant);
        $account = $this->makeAccount($tenant, $employee, $policy);
        $request = $this->makeRequest($tenant, $employee, $policy, $account, $membership, $membership);

        $notification = $this->makeNotification($tenant, $membership, [
            'subject_type' => 'leave_request',
            'subject_id' => $request->id,
        ]);

        $this->loginAs($user, $membership, $tenant);
        $this->post(route('notifications.read', $notification))->assertRedirect();
        $this->get(route('notifications.open', $notification))->assertRedirect(route('leave.show', $request));

        $audits = TenantContext::runWithoutTenant(fn (): Collection => AuditEvent::query()
            ->withoutGlobalScopes()
            ->whereIn('action', ['notifications.read', 'notifications.open'])
            ->get());

        $this->assertCount(2, $audits);

        foreach ($audits as $audit) {
            $this->assertSame('notification', $audit->entity_type);
            $this->assertSame($notification->auditEntityId(), $audit->entity_id);
            $this->assertSame(26, strlen((string) $audit->entity_id));
        }
    }
}
