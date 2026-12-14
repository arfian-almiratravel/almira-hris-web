<?php

namespace App\Http\Controllers\Web;

use App\Domain\Employee\EmployeeReferenceData;
use App\Domain\Employee\Exceptions\ConflictException;
use App\Domain\Employee\OrganizationService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organization\MasterArchiveRequest;
use App\Http\Requests\Organization\MasterIndexRequest;
use App\Http\Requests\Organization\MasterStoreRequest;
use App\Http\Requests\Organization\MasterUpdateRequest;
use App\Models\AuditEvent;
use App\Models\Membership;
use App\Models\TenantContext;
use App\Policies\OrganizationPolicy;
use App\Services\Audit\AuditContext;
use App\Services\Audit\AuditService;
use App\Services\Audit\AuditTransactionSafetyException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\ViewErrorBag;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * T11 organization hub/master screens (contract §1/§2.6/§3.9).
 *
 * The accepted FE slice delivered the master partials and a screen but
 * no dedicated production Blade page for master list/create/edit/structure/
 * statuses. Routes and contract-shaped data are implemented here; rendering
 * continues through the production organization hub until integration adds
 * those views (reported as an integration blocker, views are not edited here).
 */
class OrganizationController extends Controller
{
    public function __construct(
        private readonly OrganizationService $organization,
        private readonly EmployeeReferenceData $reference,
        private readonly AuditService $audit,
    ) {}

    public function index(Request $request): View|SymfonyResponse
    {
        if (! $this->policy()->viewAny($request->user())) {
            return $this->forbidden($request);
        }

        $membership = $this->membership();

        return view('organization.index', array_merge(
            $this->shell($request, 'Master organisasi', 'organization', [
                ['label' => 'Organisasi', 'href' => null],
            ]),
            [
                'masters' => $this->organization->hub(),
                'can' => ['manage' => TenantContext::can($membership, 'org.manage')],
                'structureHref' => route('organization.structure'),
                'statusesHref' => route('organization.statuses'),
            ],
        ));
    }

    public function structure(Request $request): View|SymfonyResponse
    {
        if (! $this->policy()->viewAny($request->user())) {
            return $this->forbidden($request);
        }

        $includeArchived = $request->boolean('include_archived');
        $membership = $this->membership();

        return view('organization.index', array_merge(
            $this->shell($request, 'Struktur organisasi', 'organization', [
                ['label' => 'Organisasi', 'href' => route('organization.index')],
                ['label' => 'Struktur', 'href' => null],
            ]),
            [
                'masters' => [],
                'tree' => $this->organization->structure($includeArchived),
                'include_archived' => $includeArchived,
                'can' => ['manage' => TenantContext::can($membership, 'org.manage')],
                'structureHref' => route('organization.structure'),
                'statusesHref' => route('organization.statuses'),
            ],
        ));
    }

    public function statuses(Request $request): View|SymfonyResponse
    {
        if (! $this->policy()->viewAny($request->user())) {
            return $this->forbidden($request);
        }

        $membership = $this->membership();

        return view('organization.index', array_merge(
            $this->shell($request, 'Status karyawan', 'organization', [
                ['label' => 'Organisasi', 'href' => route('organization.index')],
                ['label' => 'Status', 'href' => null],
            ]),
            [
                'masters' => [],
                'statuses' => $this->organization->statuses(),
                'can' => ['manage' => TenantContext::can($membership, 'org.manage')],
                'structureHref' => route('organization.structure'),
                'statusesHref' => route('organization.statuses'),
            ],
        ));
    }

    public function masterIndex(MasterIndexRequest $request, string $master): View|SymfonyResponse
    {
        if (! $this->policy()->viewAny($request->user())) {
            return $this->forbidden($request);
        }

        $data = $this->organization->paginate($master, $request->validated(), $this->membership());

        return view('organization.index', array_merge(
            $this->shell($request, (string) $data['master']['label'], 'organization', [
                ['label' => 'Organisasi', 'href' => route('organization.index')],
                ['label' => $data['master']['label'], 'href' => null],
            ]),
            $data,
            ['masters' => [], 'structureHref' => route('organization.structure'), 'statusesHref' => route('organization.statuses')],
        ));
    }

    public function masterCreate(Request $request, string $master): View|SymfonyResponse
    {
        if (! $this->policy()->create($request->user())) {
            return $this->forbidden($request);
        }

        return view('organization.index', array_merge(
            $this->shell($request, 'Tambah master', 'organization', [
                ['label' => 'Organisasi', 'href' => route('organization.index')],
                ['label' => 'Tambah master', 'href' => null],
            ]),
            $this->organization->formData($master, $this->membership()),
            [
                'old' => (array) $request->session()->getOldInput(),
                'errors' => $this->formErrors($request),
                'masters' => [],
                'structureHref' => route('organization.structure'),
                'statusesHref' => route('organization.statuses'),
            ],
        ));
    }

    public function masterStore(MasterStoreRequest $request, string $master): RedirectResponse|SymfonyResponse
    {
        if (! $this->policy()->create($request->user())) {
            return $this->forbidden($request);
        }

        $this->organization->create($master, $request->validated(), $this->membership());

        return redirect()
            ->route('organization.masters.index', ['master' => $master])
            ->with('status', 'Master disimpan.');
    }

    public function masterEdit(Request $request, string $master, string $record): View|SymfonyResponse
    {
        $model = $this->findMasterRecord($master, $record);

        if (! $this->policy()->update($request->user(), $model)) {
            return $this->forbidden($request);
        }

        return view('organization.index', array_merge(
            $this->shell($request, 'Edit master', 'organization', [
                ['label' => 'Organisasi', 'href' => route('organization.index')],
                ['label' => 'Edit master', 'href' => null],
            ]),
            $this->organization->formData($master, $this->membership(), $model),
            [
                'old' => (array) $request->session()->getOldInput(),
                'errors' => $this->formErrors($request),
                'usage_count' => 0,
                'masters' => [],
                'structureHref' => route('organization.structure'),
                'statusesHref' => route('organization.statuses'),
            ],
        ));
    }

    public function masterUpdate(MasterUpdateRequest $request, string $master, string $record): RedirectResponse|SymfonyResponse
    {
        $model = $this->findMasterRecord($master, $record);

        if (! $this->policy()->update($request->user(), $model)) {
            return $this->forbidden($request);
        }

        $this->organization->update($master, $model, $request->validated(), $this->membership());

        return redirect()
            ->route('organization.masters.index', ['master' => $master])
            ->with('status', 'Master disimpan.');
    }

    public function masterArchive(MasterArchiveRequest $request, string $master, string $record): RedirectResponse|SymfonyResponse
    {
        $model = $this->findMasterRecord($master, $record);

        if (! $this->policy()->archive($request->user(), $model)) {
            return $this->forbidden($request);
        }

        try {
            $this->organization->archive(
                $master,
                $model,
                (string) $request->validated()['archive_reason'],
                $this->membership(),
            );
        } catch (ConflictException $exception) {
            return $this->conflict($request, $exception);
        }

        return redirect()
            ->route('organization.masters.index', ['master' => $master])
            ->with('status', 'Master diarsipkan.');
    }

    private function membership(): Membership
    {
        $membership = TenantContext::membership();

        if (! $membership instanceof Membership) {
            abort(404);
        }

        return $membership;
    }

    private function policy(): OrganizationPolicy
    {
        return app(OrganizationPolicy::class);
    }

    /**
     * @param  array<int, array{label:string,href:string|null}>  $breadcrumbs
     * @return array<string, mixed>
     */
    private function shell(Request $request, string $title, string $active, array $breadcrumbs): array
    {
        return $this->reference->shell($request, $this->membership(), $title, $active, $breadcrumbs);
    }

    /**
     * @return array<string, list<string>>
     */
    private function formErrors(Request $request): array
    {
        $bag = $request->session()->get('errors');

        return $bag instanceof ViewErrorBag ? $bag->getBag('default')->getMessages() : [];
    }

    private function findMasterRecord(string $master, string $id): Model
    {
        try {
            return $this->organization->findRecord($master, $id);
        } catch (ModelNotFoundException) {
            $this->recordDenied($id);

            abort(404);
        }
    }

    private function recordDenied(?string $entityId = null): void
    {
        if (! TenantContext::hasTenant()) {
            return;
        }

        $correlation = request()->attributes->get('correlation_id');

        $context = new AuditContext(
            action: 'organization.access.denied',
            tenantId: TenantContext::tenantId(),
            actorMembershipId: TenantContext::membershipId(),
            entityType: $entityId !== null ? 'organization_master' : null,
            entityId: $entityId,
            correlationId: is_string($correlation) ? $correlation : null,
            ipAddress: request()->ip(),
            userAgent: request()->userAgent(),
        );

        try {
            $this->audit->recordDenied($context);
        } catch (AuditTransactionSafetyException) {
            if (app()->environment('testing')) {
                $this->audit->record($context->withOutcome(AuditEvent::OUTCOME_DENIED));
            }
        }
    }

    private function forbidden(Request $request): Response
    {
        $this->recordDenied();

        $correlation = $request->attributes->get('correlation_id');

        return response()->view('errors.t11-403', [
            'pageError' => [
                'message' => 'Akses ditolak.',
                'correlation' => is_string($correlation) ? $correlation : null,
                'retryHref' => url('/organization'),
            ],
            'flash' => ['status' => [], 'error' => null, 'warning' => null],
        ], 403);
    }

    private function conflict(Request $request, ConflictException $exception): Response
    {
        $correlation = $request->attributes->get('correlation_id');

        return response()->view('errors.t11-409', [
            'pageError' => [
                'message' => $exception->getMessage(),
                'correlation' => is_string($correlation) ? $correlation : null,
                'retryHref' => $exception->reloadHref ?? url('/organization'),
            ],
            'stale' => null,
            'flash' => ['status' => [], 'error' => null, 'warning' => null],
        ], 409);
    }
}
