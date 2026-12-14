<?php

namespace App\Http\Controllers\Web;

use App\Domain\Approval\ApprovalEngine;
use App\Domain\Approval\ApprovalPresenter;
use App\Domain\Approval\ApprovalRequestContext;
use App\Domain\Approval\Exceptions\AlreadyDecidedException;
use App\Domain\Approval\Exceptions\ApprovalException;
use App\Domain\Approval\Exceptions\ApprovalNotFoundException;
use App\Domain\Approval\Exceptions\ApprovalRuleMissingException;
use App\Domain\Approval\Exceptions\DelegationExpiredException;
use App\Domain\Approval\Exceptions\NoEligibleApproverException;
use App\Domain\Approval\Exceptions\SelfApprovalException;
use App\Domain\Approval\Exceptions\StaleVersionException;
use App\Domain\Approval\Exceptions\StalledApprovalException;
use App\Domain\Approval\Exceptions\SubjectHandlerMissingException;
use App\Domain\Approval\Exceptions\SubjectNotFoundException;
use App\Domain\Approval\Exceptions\UnauthorizedApprovalException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Approval\ApprovalApproveRequest;
use App\Http\Requests\Approval\ApprovalCancelRequest;
use App\Http\Requests\Approval\ApprovalDecisionRequest;
use App\Http\Requests\Approval\ApprovalIndexRequest;
use App\Http\Requests\Approval\ApprovalRejectRequest;
use App\Models\ApprovalInstance;
use App\Models\AuditEvent;
use App\Models\Delegation;
use App\Models\Membership;
use App\Models\TenantContext;
use App\Policies\ApprovalInstancePolicy;
use App\Services\Audit\AuditContext;
use App\Services\Audit\AuditService;
use App\Services\Audit\AuditTransactionSafetyException;
use App\Services\Outbox\IdempotencyConflictException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * T12 approval screens and decisions (contract §1–§6).
 *
 * Thin controller: Form Requests validate, Policy/engine authorize, the engine
 * owns the atomic decision transaction. Views are FE-owned; this class only
 * supplies contract-shaped arrays.
 */
class ApprovalController extends Controller
{
    public function __construct(
        private readonly ApprovalEngine $engine,
        private readonly ApprovalPresenter $presenter,
        private readonly AuditService $audit,
    ) {}

    public function index(ApprovalIndexRequest $request): View|SymfonyResponse
    {
        $membership = $this->membership();
        $policy = $this->policy();

        if (! $policy->viewAssigned($request->user())) {
            return $this->forbidden($request, 'Daftar approval hanya tersedia untuk approver atau delegate aktif.', 'approval.index');
        }

        $data = $this->presenter->index($request, $membership, $request->validated());

        return view('approvals.index', array_merge(
            $this->presenter->shell($request, $membership, 'Approval', 'approvals', [
                ['label' => 'Beranda', 'href' => url('/')],
                ['label' => 'Approval', 'href' => null],
            ]),
            $data,
        ));
    }

    public function show(Request $request, string $approvalInstance): View|SymfonyResponse
    {
        $instance = $this->findInstance($request, $approvalInstance, 'approval.show');
        $policy = $this->policy();
        $membership = $this->membership();

        if (! $policy->view($request->user(), $instance)) {
            if ($this->hasInactiveDelegation($instance, $membership)) {
                return $this->detailWithError(
                    $request,
                    $instance,
                    'Delegasi Anda untuk pengajuan ini tidak aktif atau sudah berakhir. Anda tidak dapat memutuskan pengajuan ini.',
                    409,
                    'approval.show',
                    true,
                    'expired-delegation',
                );
            }

            return $this->forbidden($request, 'Anda tidak memiliki izin untuk membuka detail approval ini.', 'approval.show', $instance->id);
        }

        if ($instance->isStalled()) {
            return $this->detailWithError(
                $request,
                $instance,
                'Langkah approval ini tidak lagi aktif (stalled). Tidak ada form keputusan; Admin/HR dapat membatalkan sebagai pemulihan.',
                409,
                'approval.show',
                true,
                'step-inactive',
            );
        }

        return $this->detail($request, $instance);
    }

    public function approve(ApprovalApproveRequest $request, string $approvalInstance): RedirectResponse|SymfonyResponse
    {
        return $this->decide(
            $request,
            $approvalInstance,
            ApprovalEngine::DECISION_APPROVED,
            (string) ($request->validated()['reason'] ?? ''),
        );
    }

    public function reject(ApprovalRejectRequest $request, string $approvalInstance): RedirectResponse|SymfonyResponse
    {
        return $this->decide(
            $request,
            $approvalInstance,
            ApprovalEngine::DECISION_REJECTED,
            (string) $request->validated()['reason'],
        );
    }

    public function cancel(ApprovalCancelRequest $request, string $approvalInstance): RedirectResponse|SymfonyResponse
    {
        $instance = $this->findInstance($request, $approvalInstance, 'approval.cancel');
        $actor = $this->membership();
        $validated = $request->validated();

        if (! $this->policy()->view($request->user(), $instance)) {
            if ($this->hasInactiveDelegation($instance, $actor)) {
                return $this->detailWithError(
                    $request,
                    $instance,
                    'Delegasi Anda untuk pengajuan ini tidak aktif atau sudah berakhir.',
                    409,
                    'approval.cancel',
                    true,
                    'expired-delegation',
                );
            }

            return $this->forbidden($request, 'Anda tidak memiliki izin untuk membatalkan approval ini.', 'approval.cancel', $instance->id);
        }

        try {
            $result = $this->engine->cancel(
                instance: $instance,
                actor: $actor,
                expectedVersion: (int) $validated['expected_version'],
                idempotencyKey: (string) $validated['idempotency_key'],
                reason: (string) $validated['reason'],
                context: $this->context($request),
            );
        } catch (ApprovalException $exception) {
            return $this->handleFailure($request, $instance, $exception, 'approval.cancel');
        } catch (IdempotencyConflictException) {
            return $this->detailWithError($request, $instance, 'Idempotency key sudah dipakai untuk permintaan lain. Muat ulang halaman.', 409, 'approval.cancel');
        }

        session()->flash('status', 'Approval dibatalkan.');

        return redirect()->route('approvals.show', $result->instance);
    }

    private function decide(
        ApprovalDecisionRequest $request,
        string $approvalInstance,
        string $decision,
        string $reason,
    ): RedirectResponse|SymfonyResponse {
        $action = $decision === ApprovalEngine::DECISION_APPROVED ? 'approval.approve' : 'approval.reject';
        $instance = $this->findInstance($request, $approvalInstance, $action);
        $actor = $this->membership();
        $validated = $request->validated();

        if (! $this->policy()->view($request->user(), $instance)) {
            if ($this->hasInactiveDelegation($instance, $actor)) {
                return $this->detailWithError(
                    $request,
                    $instance,
                    'Delegasi Anda untuk pengajuan ini tidak aktif atau sudah berakhir.',
                    409,
                    $action,
                    true,
                    'expired-delegation',
                );
            }

            return $this->forbidden($request, 'Anda bukan approver aktif untuk pengajuan ini.', $action, $instance->id);
        }

        try {
            $result = $this->engine->decide(
                instance: $instance,
                actor: $actor,
                decision: $decision,
                expectedVersion: (int) $validated['expected_version'],
                idempotencyKey: (string) $validated['idempotency_key'],
                reason: $reason !== '' ? $reason : null,
                context: $this->context($request),
            );
        } catch (ApprovalException $exception) {
            return $this->handleFailure($request, $instance, $exception, $action);
        } catch (IdempotencyConflictException) {
            return $this->detailWithError($request, $instance, 'Idempotency key sudah dipakai untuk permintaan lain. Muat ulang halaman.', 409, $action);
        }

        session()->flash('status', $decision === ApprovalEngine::DECISION_APPROVED
            ? 'Pengajuan disetujui.'
            : 'Pengajuan ditolak.');

        return redirect()->route('approvals.show', $result->instance);
    }

    private function handleFailure(
        Request $request,
        ApprovalInstance $instance,
        ApprovalException $exception,
        string $action,
    ): SymfonyResponse {
        return match (true) {
            $exception instanceof SelfApprovalException => $this->detailWithError(
                $request,
                $instance,
                'Anda tidak dapat menyetujui atau menolak pengajuan Anda sendiri. Self-approval selalu ditolak dan dicatat audit.',
                403,
                $action,
                true,
                'self-approval',
            ),
            $exception instanceof StaleVersionException => $this->detailWithStale($request, $instance, $exception, $action),
            $exception instanceof AlreadyDecidedException => $this->detailWithError(
                $request,
                $instance,
                $exception->getMessage(),
                409,
                $action,
                true,
                'already-decided',
            ),
            $exception instanceof StalledApprovalException => $this->detailWithError(
                $request,
                $instance,
                $exception->getMessage(),
                409,
                $action,
                true,
                'step-inactive',
            ),
            $exception instanceof DelegationExpiredException => $this->detailWithError(
                $request,
                $instance,
                $exception->getMessage(),
                409,
                $action,
                true,
                'expired-delegation',
            ),
            $exception instanceof ApprovalRuleMissingException,
            $exception instanceof NoEligibleApproverException,
            $exception instanceof SubjectHandlerMissingException,
            $exception instanceof SubjectNotFoundException => $this->detailWithError(
                $request,
                $instance,
                $exception->getMessage(),
                $exception->httpStatus(),
                $action,
                true,
                'disabled',
            ),
            $exception instanceof UnauthorizedApprovalException => $this->forbidden($request, $exception->getMessage(), $action, $instance->id),
            $exception instanceof ApprovalNotFoundException => $this->notFound($request, $action, $instance->id),
            default => $this->detailWithError($request, $instance, $exception->getMessage(), $exception->httpStatus(), $action),
        };
    }

    private function detail(Request $request, ApprovalInstance $instance): View
    {
        $membership = $this->membership();
        $can = $this->canFlags($request, $instance, $membership);

        $data = $this->presenter->detail($instance, $membership, $can);

        return view('approvals.show', array_merge(
            $this->presenter->shell($request, $membership, 'Detail approval', 'approvals', $data['breadcrumbs'] ?? []),
            $data,
        ));
    }

    private function detailWithError(
        Request $request,
        ApprovalInstance $instance,
        string $message,
        int $status = 409,
        ?string $action = null,
        bool $recordDenied = true,
        string $state = 'disabled',
    ): SymfonyResponse {
        if ($recordDenied) {
            $this->recordDenied($request, $action ?? 'approval.show', $instance->id);
        }

        $membership = $this->membership();
        $can = $this->canFlags($request, $instance, $membership);
        $data = $this->presenter->detail($instance, $membership, $can, [
            'message' => $message,
            'correlation' => $this->correlation($request),
            'retryHref' => route('approvals.show', $instance),
        ]);
        $data['decisionState'] = $state;

        return response()->view('approvals.show', array_merge(
            $this->presenter->shell($request, $membership, 'Detail approval', 'approvals', $data['breadcrumbs'] ?? [], $data['pageError']),
            $data,
        ), $status);
    }

    private function detailWithStale(
        Request $request,
        ApprovalInstance $instance,
        StaleVersionException $exception,
        string $action,
    ): SymfonyResponse {
        $this->recordDenied($request, $action, $instance->id);

        $membership = $this->membership();
        $can = $this->canFlags($request, $instance, $membership);
        $reloadHref = $exception->reloadHref() ?? route('approvals.show', $instance);
        $stale = [
            'currentVersion' => $exception->currentVersion(),
            'updatedAt' => $exception->updatedAt(),
            'reloadHref' => $reloadHref,
        ];
        $data = $this->presenter->detail($instance, $membership, $can, [
            'message' => $exception->getMessage(),
            'correlation' => $this->correlation($request),
            'retryHref' => $reloadHref,
        ], $stale);
        $data['decisionState'] = 'stale';

        return response()->view('approvals.show', array_merge(
            $this->presenter->shell($request, $membership, 'Detail approval', 'approvals', $data['breadcrumbs'] ?? [], $data['pageError']),
            $data,
        ), 409);
    }

    /**
     * @return array{act:bool,cancel:bool,view_subject:bool}
     */
    private function canFlags(Request $request, ApprovalInstance $instance, Membership $actor): array
    {
        $policy = $this->policy();
        $pending = $instance->isPending();
        $act = $pending && $policy->act($request->user(), $instance);
        $recovery = $instance->isStalled() && TenantContext::can($actor, 'approval.cancel.recovery');
        $cancelRole = TenantContext::can($actor, 'approval.cancel.recovery');

        $viewSubject = $instance->requesterMembershipId() === $actor->id
            || $instance->resolved_approver_membership_id === $actor->id
            || $instance->activeDelegationMembershipId() === $actor->id
            || $recovery;

        return [
            'act' => $act,
            'cancel' => $pending && (($act && $cancelRole) || $recovery),
            'view_subject' => $viewSubject,
        ];
    }

    private function hasInactiveDelegation(ApprovalInstance $instance, Membership $actor): bool
    {
        $resolved = $instance->resolved_approver_membership_id;

        if ($resolved === null) {
            return false;
        }

        $delegation = Delegation::query()
            ->forTenant($instance->tenant_id)
            ->where('delegator_membership_id', $resolved)
            ->where('delegate_membership_id', $actor->id)
            ->orderByDesc('starts_at')
            ->first();

        if (! $delegation instanceof Delegation) {
            return false;
        }

        return $delegation->feature !== $instance->feature()
            || $delegation->status !== Delegation::STATUS_ACTIVE
            || ! $delegation->isActiveAt();
    }

    private function findInstance(Request $request, string $id, string $action): ApprovalInstance
    {
        $instance = ApprovalInstance::query()->whereKey($id)->first();

        if (! $instance instanceof ApprovalInstance) {
            $this->recordDenied($request, $action, $id);

            abort(404);
        }

        return $instance;
    }

    private function membership(): Membership
    {
        $membership = TenantContext::membership();

        if (! $membership instanceof Membership) {
            abort(404);
        }

        return $membership;
    }

    private function policy(): ApprovalInstancePolicy
    {
        return app(ApprovalInstancePolicy::class);
    }

    private function context(Request $request): ApprovalRequestContext
    {
        return new ApprovalRequestContext(
            correlationId: $this->correlation($request),
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
        );
    }

    private function correlation(Request $request): ?string
    {
        $correlation = $request->attributes->get('correlation_id');

        return is_string($correlation) && $correlation !== '' ? $correlation : null;
    }

    private function recordDenied(Request $request, string $action, ?string $entityId = null): void
    {
        if (! TenantContext::hasTenant()) {
            return;
        }

        $context = new AuditContext(
            action: $action,
            tenantId: TenantContext::tenantId(),
            actorMembershipId: TenantContext::membershipId(),
            entityType: $entityId !== null ? 'approval_instance' : null,
            entityId: $entityId,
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

    private function forbidden(
        Request $request,
        string $message,
        string $action,
        ?string $entityId = null,
    ): Response {
        $this->recordDenied($request, $action, $entityId);

        return response()->view('errors.t11-403', [
            'pageError' => [
                'message' => $message,
                'correlation' => $this->correlation($request),
                'retryHref' => url('/approvals'),
            ],
            'flash' => ['status' => [], 'error' => null, 'warning' => null],
        ], 403);
    }

    private function notFound(Request $request, string $action, ?string $entityId = null): never
    {
        $this->recordDenied($request, $action, $entityId);

        abort(404);
    }
}
