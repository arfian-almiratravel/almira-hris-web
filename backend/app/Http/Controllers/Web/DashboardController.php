<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Membership;
use App\Models\User;
use App\Services\Dashboard\DashboardService;
use App\Support\Navigation\AppNavigation;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Authenticated landing page. The trusted tenant/membership context is
 * established by the membership/session/tenant middleware; the dashboard
 * service then aggregates only the data the caller is permitted and scoped to
 * see (tenant-wide, direct reports, or self). No tenant id is read from input.
 */
class DashboardController extends Controller
{
    public function __construct(
        private readonly DashboardService $dashboard,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $membership = $request->attributes->get('membership');
        abort_unless($membership instanceof Membership, 403);

        $name = $user instanceof User ? trim((string) $user->name) : '';
        $sessionRole = trim((string) session('auth.membership_role', ''));
        $tenantName = trim((string) session('auth.tenant_name', 'Organisasi'));

        $data = $this->dashboard->build($membership);

        // Prefer the server-resolved role from the active membership; the
        // session label is only a fallback for memberships without a role.
        $serverRole = trim((string) ($data['role_label'] ?? ''));
        $role = $serverRole !== '' && $serverRole !== 'Anggota'
            ? $serverRole
            : ($sessionRole !== '' ? $sessionRole : 'Anggota');

        return view('dashboard', array_merge($data, [
            'title' => 'Beranda',
            'active' => 'dashboard',
            'user' => [
                'name' => $name !== '' ? $name : 'Pengguna',
                'role' => $role,
                'initials' => $this->initials($name),
            ],
            'tenant' => [
                'name' => $tenantName !== '' ? $tenantName : 'Organisasi',
                'meta' => $data['scope_label'] ?? null,
            ],
            'nav' => app(AppNavigation::class)->for($membership),
        ]));
    }

    private function initials(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];
        $first = substr((string) ($parts[0] ?? ''), 0, 1);
        $second = substr((string) ($parts[1] ?? ''), 0, 1);
        $initials = strtoupper($first.$second);

        return $initials !== '' ? $initials : 'A';
    }
}
