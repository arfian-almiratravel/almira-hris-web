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
use Illuminate\Support\Carbon;
use Illuminate\Support\ViewErrorBag;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * T11 organization hub/master screens (contract §1/§2.6/§3.9).
 *
 * Each route renders its own screen: the hub, the org tree, the read-only
 * status enum list, and master list/create/edit. The shared partials
 * (`master-table`, `master-form`, `org-tree`, `status-list`) carry the
 * presentation; the controller only supplies contract-shaped arrays.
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

        return view('organization.structure', array_merge(
            $this->shell($request, 'Struktur organisasi', 'organization', [
                ['label' => 'Organisasi', 'href' => route('organization.index')],
                ['label' => 'Struktur', 'href' => null],
            ]),
            [
                'tree' => $this->organization->structure($includeArchived),
                'include_archived' => $includeArchived,
                'can' => ['manage' => TenantContext::can($membership, 'org.manage')],
                'hubHref' => route('organization.index'),
            ],
        ));
    }

    public function statuses(Request $request): View|SymfonyResponse
    {
        if (! $this->policy()->viewAny($request->user())) {
            return $this->forbidden($request);
        }

        $membership = $this->membership();

        return view('organization.statuses', array_merge(
            $this->shell($request, 'Status karyawan', 'organization', [
                ['label' => 'Organisasi', 'href' => route('organization.index')],
                ['label' => 'Status', 'href' => null],
            ]),
            [
                'statuses' => $this->organization->statuses(),
                'can' => ['manage' => TenantContext::can($membership, 'org.manage')],
                'hubHref' => route('organization.index'),
            ],
        ));
    }

    public function masterIndex(MasterIndexRequest $request, string $master): View|SymfonyResponse
    {
        if (! $this->policy()->viewAny($request->user())) {
            return $this->forbidden($request);
        }

        $data = $this->organization->paginate($master, $request->validated(), $this->membership());

        return view('organization.masters.index', array_merge(
            $this->shell($request, (string) $data['master']['label'], 'organization', [
                ['label' => 'Organisasi', 'href' => route('organization.index')],
                ['label' => $data['master']['label'], 'href' => null],
            ]),
            $data,
            [
                'hubHref' => route('organization.index'),
                'filtersAction' => route('organization.masters.index', ['master' => $master]),
                'listHref' => route('organization.masters.index', ['master' => $master]),
            ],
        ));
    }

    public function masterCreate(Request $request, string $master): View|SymfonyResponse
    {
        if (! $this->policy()->create($request->user())) {
            return $this->forbidden($request);
        }

        $data = $this->organization->formData($master, $this->membership());

        return view('organization.masters.create', array_merge(
            $this->shell($request, 'Tambah '.$data['master']['label'], 'organization', [
                ['label' => 'Organisasi', 'href' => route('organization.index')],
                ['label' => $data['master']['label'], 'href' => route('organization.masters.index', ['master' => $master])],
                ['label' => 'Tambah', 'href' => null],
            ]),
            $data,
            [
                'old' => (array) $request->session()->getOldInput(),
                'errors' => $this->formErrors($request),
                'hubHref' => route('organization.index'),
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

        $data = $this->organization->formData($master, $this->membership(), $model);
        $data['record'] = $this->withEffectiveDates($master, $model, $data['record']);

        return view('organization.masters.edit', array_merge(
            $this->shell($request, 'Edit '.$data['master']['label'], 'organization', [
                ['label' => 'Organisasi', 'href' => route('organization.index')],
                ['label' => $data['master']['label'], 'href' => route('organization.masters.index', ['master' => $master])],
                ['label' => 'Edit', 'href' => null],
            ]),
            $data,
            [
                'old' => (array) $request->session()->getOldInput(),
                'errors' => $this->formErrors($request),
                'hubHref' => route('organization.index'),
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

    /**
     * Org-unit edit forms need the effective window so the date inputs are
     * prefilled. The shared row shape does not include it, so add the values
     * from the already-loaded model (never a query in the view).
     *
     * @param  array<string, mixed>|null  $record
     * @return array<string, mixed>|null
     */
    private function withEffectiveDates(string $master, Model $model, ?array $record): ?array
    {
        if ($record === null || $master !== OrganizationService::ORG_UNITS) {
            return $record;
        }

        foreach (['effective_from', 'effective_to'] as $field) {
            $value = $model->getAttribute($field);
            $record[$field] = $value !== null ? Carbon::parse($value)->toDateString() : null;
        }

        return $record;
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
