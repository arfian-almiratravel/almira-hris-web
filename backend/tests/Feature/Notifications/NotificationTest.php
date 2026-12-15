<?php

namespace Tests\Feature\Notifications;

use App\Models\AuditEvent;
use App\Models\LeaveRequest;
use App\Models\Notification;
use App\Models\OutboxEvent;
use App\Models\TenantContext;
use App\Services\Outbox\OutboxService;
use App\Services\Reports\NotificationService;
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

    public function test_read_all_is_audited_idempotent_and_tenant_scoped(): void
    {
        $tenant = $this->makeTenant('Tenant Alpha');
        $other = $this->makeTenant('Tenant Beta');

        [$ownerUser, $ownerMembership] = $this->makeMember($tenant, 'Employee');
        [, $otherMembership] = $this->makeMember($tenant, 'Employee');
        [, $betaMembership] = $this->makeMember($other, 'Employee');

        $first = $this->makeNotification($tenant, $ownerMembership);
        $second = $this->makeNotification($tenant, $ownerMembership);
        $otherNotification = $this->makeNotification($tenant, $otherMembership);
        $crossTenant = $this->makeNotification($other, $betaMembership);

        $this->loginAs($ownerUser, $ownerMembership, $tenant);

        $this->post(route('notifications.read-all'))
            ->assertRedirect(route('notifications.index'))
            ->assertSessionHas('status', 'Semua notifikasi ditandai dibaca.');

        $firstReadAt = TenantContext::runWithoutTenant(fn (): ?string => Notification::query()->withoutGlobalScopes()->findOrFail($first->id)->read_at?->toDateTimeString());
        $secondReadAt = TenantContext::runWithoutTenant(fn (): ?string => Notification::query()->withoutGlobalScopes()->findOrFail($second->id)->read_at?->toDateTimeString());

        $this->assertNotNull($firstReadAt);
        $this->assertNotNull($secondReadAt);
        $this->assertNull(TenantContext::runWithoutTenant(fn (): ?string => Notification::query()->withoutGlobalScopes()->findOrFail($otherNotification->id)->read_at?->toDateTimeString()));
        $this->assertNull(TenantContext::runWithoutTenant(fn (): ?string => Notification::query()->withoutGlobalScopes()->findOrFail($crossTenant->id)->read_at?->toDateTimeString()));

        // Replay does not rewrite read timestamps.
        $this->post(route('notifications.read-all'))->assertRedirect(route('notifications.index'));
        $this->assertSame($firstReadAt, TenantContext::runWithoutTenant(fn (): ?string => Notification::query()->withoutGlobalScopes()->findOrFail($first->id)->read_at?->toDateTimeString()));

        $audits = TenantContext::runWithoutTenant(fn (): Collection => AuditEvent::query()
            ->withoutGlobalScopes()
            ->where('action', 'notifications.read_all')
            ->where('outcome', AuditEvent::OUTCOME_SUCCESS)
            ->get());

        $this->assertCount(2, $audits);

        foreach ($audits as $audit) {
            $this->assertSame($ownerMembership->id, $audit->actor_membership_id);
            $this->assertSame($tenant->id, $audit->tenant_id);
            $this->assertNull($audit->entity_type);
            $this->assertNull($audit->entity_id);
        }

        $this->get(route('notifications.index'))
            ->assertOk()
            ->assertSee('0 belum dibaca');
    }

    public function test_open_denied_missing_and_export_subject_audit_and_recheck_permission(): void
    {
        $tenant = $this->makeTenant('Tenant Alpha');
        $other = $this->makeTenant('Tenant Beta');

        $ownerEmployee = $this->makeEmployee($tenant, 'EMP-OPEN-1', 'Owner Employee');
        $otherEmployee = $this->makeEmployee($tenant, 'EMP-OPEN-2', 'Other Employee');

        [$ownerUser, $ownerMembership] = $this->makeMember($tenant, 'Employee', $ownerEmployee);
        [, $otherMembership] = $this->makeMember($tenant, 'Employee', $otherEmployee);
        [, $betaMembership] = $this->makeMember($other, 'Employee');

        $policy = $this->makePolicy($tenant);
        $otherAccount = $this->makeAccount($tenant, $otherEmployee, $policy);
        $otherRequest = $this->makeRequest($tenant, $otherEmployee, $policy, $otherAccount, $otherMembership, $otherMembership);

        $export = $this->makeReportExport($tenant, $ownerMembership);

        $denied = $this->makeNotification($tenant, $ownerMembership, [
            'subject_type' => 'leave_request',
            'subject_id' => $otherRequest->id,
        ]);
        $missing = $this->makeNotification($tenant, $ownerMembership, [
            'subject_type' => 'leave_request',
            'subject_id' => (string) Str::ulid(),
        ]);
        $exportNotification = $this->makeNotification($tenant, $ownerMembership, [
            'subject_type' => 'report_export',
            'subject_id' => $export->id,
        ]);
        $crossTenant = $this->makeNotification($other, $betaMembership, ['title' => 'Beta only']);

        $this->loginAs($ownerUser, $ownerMembership, $tenant);

        $this->get(route('notifications.open', $denied))->assertForbidden();
        $this->assertNotificationAudit('notifications.open.denied', AuditEvent::OUTCOME_DENIED, $denied, 1);

        $this->get(route('notifications.open', $missing))->assertNotFound();
        $this->assertNotificationAudit('notifications.open.missing', AuditEvent::OUTCOME_DENIED, $missing, 1);

        $this->get(route('notifications.open', $exportNotification))
            ->assertRedirect(route('reports.exports.show', $export));
        $this->assertNotificationAudit('notifications.open', AuditEvent::OUTCOME_SUCCESS, $exportNotification, 1);

        $this->get(route('notifications.open', $crossTenant))->assertNotFound();
        $this->post(route('notifications.read', $crossTenant))->assertNotFound();

        // Permission to the export subject is rechecked; revoking role blocks open.
        $ownerMembership->syncRoles(['Auditor']);
        $this->get(route('notifications.open', $exportNotification))->assertForbidden();
        $this->assertNotificationAudit('notifications.open.denied', AuditEvent::OUTCOME_DENIED, $exportNotification, 1);

        $this->get(route('notifications.index'))
            ->assertOk()
            ->assertDontSee(route('notifications.open', ['notification' => $exportNotification->id]), false)
            ->assertDontSee('Beta only');
    }

    public function test_notification_payload_is_minimal_on_render_and_write(): void
    {
        $tenant = $this->makeTenant('Tenant Alpha');
        [$ownerUser, $ownerMembership] = $this->makeMember($tenant, 'Employee');
        $policy = $this->makePolicy($tenant);
        $account = $this->makeAccount($tenant, $ownerEmployee = $this->makeEmployee($tenant, 'EMP-PAYLOAD-1', 'Payload Owner'), $policy);
        $ownerMembership->forceFill(['employee_id' => $ownerEmployee->id])->save();
        $request = $this->makeRequest($tenant, $ownerEmployee, $policy, $account, $ownerMembership, $ownerMembership);

        $notification = $this->makeNotification($tenant, $ownerMembership, [
            'title' => 'Payload aman',
            'message' => 'Pesan aman.',
            'data_minimal' => [
                'Aman' => 'ok',
                'kode' => 'EXPORT-1',
                'NIK' => '3201RAHASIA',
                'npwp' => '09RAHASIA',
                'salary' => '99999999',
                'token' => 'secret-token',
                'attachment' => 'lampiran.pdf',
                'password' => 'secret-password',
                'email' => 'secret@example.invalid',
                'phone' => '081200000000',
                'address' => 'Alamat rahasia',
                'birth_date' => '1990-01-01',
            ],
            'subject_type' => 'leave_request',
            'subject_id' => $request->id,
        ]);

        $this->loginAs($ownerUser, $ownerMembership, $tenant);

        $page = $this->get(route('notifications.index'))
            ->assertOk()
            ->assertSee('Payload aman')
            ->assertSee('Aman: ok')
            ->assertSee('kode: EXPORT-1')
            ->assertDontSee('3201RAHASIA')
            ->assertDontSee('09RAHASIA')
            ->assertDontSee('99999999')
            ->assertDontSee('secret-token')
            ->assertDontSee('lampiran.pdf')
            ->assertDontSee('secret-password')
            ->assertDontSee('secret@example.invalid')
            ->assertDontSee('081200000000')
            ->assertDontSee('Alamat rahasia')
            ->assertDontSee('1990-01-01');

        $items = $page->viewData('items');
        $rendered = collect($items)->firstWhere('id', $notification->id);

        $this->assertIsArray($rendered);
        $this->assertSame(['Aman' => 'ok', 'kode' => 'EXPORT-1'], $rendered['data_minimal']);

        $json = (string) json_encode($items, JSON_THROW_ON_ERROR);

        foreach (['3201RAHASIA', '09RAHASIA', '99999999', 'secret-token', 'lampiran.pdf', 'secret-password', 'secret@example.invalid', '081200000000', 'Alamat rahasia', '1990-01-01'] as $secret) {
            $this->assertStringNotContainsString($secret, $json);
        }

        // Write path also strips sensitive keys and is idempotent per seed.
        $created = TenantContext::runForTenant(
            $tenant->id,
            fn (): ?Notification => app(NotificationService::class)->createForMembership(
                tenantId: $tenant->id,
                membershipId: $ownerMembership->id,
                type: 'reports.export.ready',
                title: 'Export siap',
                message: 'Export sintetis selesai.',
                dataMinimal: ['kode' => 'EXPORT-2', 'NIK' => '3201RAHASIA', 'salary' => '123'],
                subjectType: 'leave_request',
                subjectId: $request->id,
                idempotencySeed: 'payload-seed-1',
            ),
            $ownerMembership,
            'Asia/Jakarta',
        );

        $this->assertInstanceOf(Notification::class, $created);
        $this->assertSame(['kode' => 'EXPORT-2'], $created->data['data_minimal']);

        $replay = TenantContext::runForTenant(
            $tenant->id,
            fn (): ?Notification => app(NotificationService::class)->createForMembership(
                tenantId: $tenant->id,
                membershipId: $ownerMembership->id,
                type: 'reports.export.ready',
                title: 'Export siap',
                message: 'Export sintetis selesai.',
                dataMinimal: ['kode' => 'EXPORT-2', 'NIK' => '3201RAHASIA', 'salary' => '123'],
                subjectType: 'leave_request',
                subjectId: $request->id,
                idempotencySeed: 'payload-seed-1',
            ),
            $ownerMembership,
            'Asia/Jakarta',
        );

        $this->assertInstanceOf(Notification::class, $replay);
        $this->assertSame($created->id, $replay->id);
        $this->assertSame(2, TenantContext::runWithoutTenant(fn (): int => Notification::query()->withoutGlobalScopes()->count()));
    }

    private function assertNotificationAudit(string $action, string $outcome, Notification $notification, int $expected): void
    {
        $count = TenantContext::runWithoutTenant(fn (): int => AuditEvent::query()
            ->withoutGlobalScopes()
            ->where('action', $action)
            ->where('outcome', $outcome)
            ->where('entity_type', 'notification')
            ->where('entity_id', $notification->auditEntityId())
            ->count());

        $this->assertSame($expected, $count);
    }
}
