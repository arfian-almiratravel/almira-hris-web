<?php

namespace App\Services\Reports;

use App\Models\AttendanceCorrection;
use App\Models\LeaveRequest;
use App\Models\Membership;
use App\Models\Notification;
use App\Models\ReportExport;
use App\Models\TenantContext;
use App\Models\User;
use App\Policies\AttendanceCorrectionPolicy;
use App\Policies\LeaveRequestPolicy;
use App\Policies\ReportPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;

/**
 * In-app notification read model (T15 contract §2.6/§3/§4, AC-T15-2/3).
 *
 * Notifications belong to exactly one active membership in the active tenant.
 * Every item link is regenerated on the server and its subject Policy is
 * rechecked at render and at open time, so a revoked permission cannot be
 * bypassed through a stale notification payload.
 */
final class NotificationService
{
    /**
     * @return array<string, mixed>
     */
    public function index(User $user, Membership $membership): array
    {
        $morph = (new Membership)->getMorphClass();

        /** @var LengthAwarePaginator<int, Notification> $paginator */
        $paginator = Notification::query()
            ->where('notifiable_type', $morph)
            ->where('notifiable_id', $membership->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(25, ['*'], 'page', max(1, (int) request()->query('page', 1)));

        $items = array_map(
            fn (Notification $notification): array => $this->item($user, $notification),
            $paginator->items(),
        );

        return [
            'title' => 'Notifikasi',
            'items' => $items,
            'unread_count' => $this->unreadCount($membership),
            'pagination' => [
                'page' => $paginator->currentPage(),
                'pages' => max(1, $paginator->lastPage()),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
                'total' => $paginator->total(),
            ],
            'can' => ['read_all' => $this->unreadCount($membership) > 0],
            'read_all_url' => route('notifications.read-all'),
            'emptyState' => [
                'title' => 'Tidak ada notifikasi',
                'description' => 'Semua notifikasi sudah dibaca atau belum ada pemberitahuan baru.',
            ],
            'denied' => false,
            'loading' => false,
            'pageError' => null,
        ];
    }

    public function unreadCount(Membership $membership): int
    {
        return $this->ownQuery($membership)->whereNull('read_at')->count();
    }

    /**
     * Idempotent mark-one-read. Returns true when this call changed the state.
     */
    public function markRead(Notification $notification): bool
    {
        if ($notification->read_at !== null) {
            return false;
        }

        $notification->forceFill([
            'read_at' => now(),
            'updated_at' => now(),
        ])->save();

        return true;
    }

    /**
     * Idempotent mark-all for the active membership/tenant only.
     */
    public function readAll(Membership $membership): int
    {
        return $this->ownQuery($membership)
            ->whereNull('read_at')
            ->update([
                'read_at' => now(),
                'updated_at' => now(),
            ]);
    }

    /**
     * Resolve the internal target of a notification and recheck its Policy.
     *
     * @return array{url: string|null, allowed: bool, missing: bool}
     */
    public function openTarget(User $user, Notification $notification): array
    {
        $subject = $this->resolveSubject($user, $notification->data);

        return [
            'url' => $subject['url'],
            'allowed' => $subject['allowed'],
            'missing' => $subject['missing'],
        ];
    }

    /**
     * Create one notification from an outbox consumer. The deterministic id
     * makes handler retries idempotent (no duplicate notification on replay).
     *
     * @param  array<string, string|int|float>  $dataMinimal
     */
    public function createForMembership(
        string $tenantId,
        string $membershipId,
        string $type,
        string $title,
        string $message,
        array $dataMinimal = [],
        ?string $subjectType = null,
        ?string $subjectId = null,
        ?string $idempotencySeed = null,
    ): ?Notification {
        $membership = Membership::query()
            ->where('tenant_id', $tenantId)
            ->whereKey($membershipId)
            ->first();

        if (! $membership instanceof Membership || ! $membership->isActive()) {
            return null;
        }

        $id = $idempotencySeed !== null
            ? Uuid::uuid5(Uuid::NAMESPACE_URL, 'almira.notification:'.$idempotencySeed)->toString()
            : (string) Str::uuid();

        $existing = Notification::query()->whereKey($id)->first();

        if ($existing instanceof Notification) {
            return $existing;
        }

        $data = [
            'title' => Str::limit($title, 120, ''),
            'message' => Str::limit($message, 500, ''),
            'data_minimal' => $this->minimalData($dataMinimal),
        ];

        if ($subjectType !== null && $subjectId !== null) {
            $data['subject_type'] = $subjectType;
            $data['subject_id'] = $subjectId;
        }

        $notification = new Notification;
        $notification->forceFill([
            'id' => $id,
            'tenant_id' => $tenantId,
            'type' => Str::limit($type, 255, ''),
            'notifiable_type' => (new Membership)->getMorphClass(),
            'notifiable_id' => $membershipId,
            'data' => $data,
            'read_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ])->save();

        return $notification;
    }

    /**
     * @return array<string, mixed>
     */
    private function item(User $user, Notification $notification): array
    {
        $data = $notification->data;
        $target = $this->resolveSubject($user, $data);
        $minimal = $data['data_minimal'] ?? [];

        return [
            'id' => $notification->id,
            'type' => $notification->type,
            'title' => isset($data['title']) ? (string) $data['title'] : 'Notifikasi',
            'message' => isset($data['message']) ? (string) $data['message'] : '',
            'data_minimal' => is_array($minimal) ? $this->minimalData($minimal) : [],
            'created_at' => $this->dateTime($notification->created_at),
            'read_at' => $this->dateTime($notification->read_at),
            'link_url' => $target['url'],
            'can_open' => $target['allowed'] && $target['url'] !== null,
            'read_url' => route('notifications.read', $notification),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{url: string|null, allowed: bool, missing: bool}
     */
    private function resolveSubject(User $user, array $data): array
    {
        $type = $data['subject_type'] ?? null;
        $id = $data['subject_id'] ?? null;

        if (! is_string($type) || ! is_string($id) || $id === '') {
            return ['url' => null, 'allowed' => false, 'missing' => true];
        }

        return match ($type) {
            'leave_request' => $this->leaveSubject($user, $id),
            'attendance_correction' => $this->attendanceCorrectionSubject($user, $id),
            'report_export' => $this->exportSubject($user, $id),
            default => ['url' => null, 'allowed' => false, 'missing' => true],
        };
    }

    /**
     * @return array{url: string|null, allowed: bool, missing: bool}
     */
    private function leaveSubject(User $user, string $id): array
    {
        $subject = LeaveRequest::query()->whereKey($id)->first();

        if (! $subject instanceof LeaveRequest) {
            return ['url' => null, 'allowed' => false, 'missing' => true];
        }

        return [
            'url' => route('leave.show', $subject),
            'allowed' => app(LeaveRequestPolicy::class)->view($user, $subject),
            'missing' => false,
        ];
    }

    /**
     * @return array{url: string|null, allowed: bool, missing: bool}
     */
    private function attendanceCorrectionSubject(User $user, string $id): array
    {
        $subject = AttendanceCorrection::query()->whereKey($id)->first();

        if (! $subject instanceof AttendanceCorrection) {
            return ['url' => null, 'allowed' => false, 'missing' => true];
        }

        return [
            'url' => route('attendance.corrections.show', $subject),
            'allowed' => app(AttendanceCorrectionPolicy::class)->view($user, $subject),
            'missing' => false,
        ];
    }

    /**
     * @return array{url: string|null, allowed: bool, missing: bool}
     */
    private function exportSubject(User $user, string $id): array
    {
        $subject = ReportExport::query()->whereKey($id)->first();

        if (! $subject instanceof ReportExport) {
            return ['url' => null, 'allowed' => false, 'missing' => true];
        }

        return [
            'url' => route('reports.exports.show', $subject),
            'allowed' => app(ReportPolicy::class)->viewExport($user, $subject),
            'missing' => false,
        ];
    }

    /**
     * @return Builder<Notification>
     */
    private function ownQuery(Membership $membership): Builder
    {
        return Notification::query()
            ->where('notifiable_type', (new Membership)->getMorphClass())
            ->where('notifiable_id', $membership->id);
    }

    /**
     * Keep only scalar, non-sensitive notification metadata.
     *
     * @param  array<array-key, mixed>  $data
     * @return array<string, string|int|float>
     */
    private function minimalData(array $data): array
    {
        $safe = [];

        foreach ($data as $key => $value) {
            if (! is_string($key) || preg_match('/(nik|npwp|salary|token|attachment|password|address|birth|email|phone)/i', $key) === 1) {
                continue;
            }

            if (is_string($value) || is_int($value) || is_float($value)) {
                $safe[$key] = is_string($value) ? Str::limit($value, 80, '') : $value;
            }
        }

        return $safe;
    }

    private function dateTime(?object $value): ?string
    {
        if ($value instanceof \DateTimeInterface) {
            return CarbonImmutable::instance($value)
                ->setTimezone(TenantContext::timezone())
                ->format('d-m-Y H:i');
        }

        return null;
    }
}
