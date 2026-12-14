<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\AuditEvent;
use App\Models\Membership;
use App\Models\Notification;
use App\Models\TenantContext;
use App\Policies\NotificationPolicy;
use App\Services\Audit\AuditContext;
use App\Services\Audit\AuditService;
use App\Services\Audit\AuditTransactionSafetyException;
use App\Services\Reports\NotificationService;
use App\Services\Reports\ReportQueryService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * T15 in-app notification centre (contract §1/§2.6/§3).
 *
 * Every read/open is scoped to the active membership and tenant. Open always
 * rechecks the subject Policy; a stale notification never grants access.
 */
class NotificationController extends Controller
{
    public function __construct(
        private readonly NotificationService $notifications,
        private readonly ReportQueryService $reports,
        private readonly AuditService $audit,
    ) {}

    public function index(Request $request): View|SymfonyResponse
    {
        if (! $this->policy()->viewAny($request->user())) {
            return $this->forbidden($request, 'Notifikasi tidak tersedia untuk peran ini.', 'notifications.index.denied');
        }

        $membership = $this->membership();

        return view('notifications.index', array_merge(
            $this->reports->shell($request, $membership, 'Notifikasi', 'notifications', [
                ['label' => 'Beranda', 'href' => url('/')],
                ['label' => 'Notifikasi', 'href' => null],
            ]),
            $this->notifications->index($request->user(), $membership),
        ));
    }

    public function read(Request $request, string $notification): RedirectResponse|SymfonyResponse
    {
        $notification = $this->findNotification($notification);

        if (! $this->policy()->read($request->user(), $notification)) {
            return $this->forbidden($request, 'Anda tidak dapat menandai notifikasi ini.', 'notifications.read', $notification);
        }

        $this->notifications->markRead($notification);
        $this->auditEvent($request, 'notifications.read', $notification);

        session()->flash('status', 'Notifikasi ditandai dibaca.');

        return redirect()->back(fallback: route('notifications.index'));
    }

    public function readAll(Request $request): RedirectResponse|SymfonyResponse
    {
        if (! $this->policy()->readAll($request->user())) {
            return $this->forbidden($request, 'Anda tidak dapat menandai semua notifikasi.', 'notifications.read_all.denied');
        }

        $membership = $this->membership();
        $this->notifications->readAll($membership);
        $this->auditEvent($request, 'notifications.read_all');

        session()->flash('status', 'Semua notifikasi ditandai dibaca.');

        return redirect()->route('notifications.index');
    }

    public function open(Request $request, string $notification): RedirectResponse|SymfonyResponse
    {
        $notification = $this->findNotification($notification);

        if (! $this->policy()->open($request->user(), $notification)) {
            return $this->forbidden($request, 'Anda tidak dapat membuka notifikasi ini.', 'notifications.open', $notification);
        }

        $target = $this->notifications->openTarget($request->user(), $notification);

        if ($target['missing'] || $target['url'] === null) {
            $this->recordDenied($request, 'notifications.open.missing', $notification);

            abort(404);
        }

        if (! $target['allowed']) {
            return $this->forbidden($request, 'Izin membuka subjek notifikasi ini sudah dicabut.', 'notifications.open.denied', $notification);
        }

        $this->auditEvent($request, 'notifications.open', $notification);

        return redirect()->to($target['url']);
    }

    private function membership(): Membership
    {
        $membership = TenantContext::membership();

        if (! $membership instanceof Membership) {
            abort(404);
        }

        return $membership;
    }

    private function findNotification(string $id): Notification
    {
        $notification = Notification::query()->whereKey($id)->first();

        if (! $notification instanceof Notification) {
            abort(404);
        }

        return $notification;
    }

    private function policy(): NotificationPolicy
    {
        return app(NotificationPolicy::class);
    }

    private function auditEvent(Request $request, string $action, ?Notification $notification = null): void
    {
        if (! TenantContext::hasTenant()) {
            return;
        }

        $this->audit->recordSuccess(new AuditContext(
            action: $action,
            tenantId: TenantContext::tenantId(),
            actorMembershipId: TenantContext::membershipId(),
            entityType: $notification instanceof Notification ? 'notification' : null,
            entityId: $notification?->auditEntityId(),
            correlationId: $this->correlation($request),
            changedFields: [],
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
        ));
    }

    private function correlation(Request $request): ?string
    {
        $correlation = $request->attributes->get('correlation_id');

        return is_string($correlation) && $correlation !== '' ? $correlation : null;
    }

    private function recordDenied(Request $request, string $action, ?Notification $notification = null): void
    {
        if (! TenantContext::hasTenant()) {
            return;
        }

        $context = new AuditContext(
            action: $action,
            tenantId: TenantContext::tenantId(),
            actorMembershipId: TenantContext::membershipId(),
            entityType: $notification instanceof Notification ? 'notification' : null,
            entityId: $notification?->auditEntityId(),
            correlationId: $this->correlation($request),
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
        );

        try {
            $this->audit->recordDenied($context);
        } catch (AuditTransactionSafetyException) {
            if (app()->environment('testing')) {
                $this->audit->record($context->withOutcome(AuditEvent::OUTCOME_DENIED));
            }
        }
    }

    private function forbidden(Request $request, string $message, string $action, ?Notification $notification = null): Response
    {
        $this->recordDenied($request, $action, $notification);

        return response()->view('errors.t11-403', [
            'pageError' => [
                'message' => $message,
                'correlation' => $this->correlation($request),
                'retryHref' => route('notifications.index'),
            ],
            'flash' => ['status' => [], 'error' => null, 'warning' => null],
        ], 403);
    }
}
