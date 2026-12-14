<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Membership;
use App\Models\User;
use App\Support\Navigation\AppNavigation;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Authenticated landing page. It renders the trusted tenant/membership context
 * established by the T06/T07 middleware and performs no domain queries; module
 * data belongs to the T11-T15 application services.
 */
class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $membership = $request->attributes->get('membership');
        abort_unless($membership instanceof Membership, 403);

        $name = $user instanceof User ? trim((string) $user->name) : '';
        $role = trim((string) session('auth.membership_role', 'Anggota'));
        $tenantName = trim((string) session('auth.tenant_name', 'Organisasi'));

        return view('dashboard', [
            'title' => 'Beranda',
            'active' => 'dashboard',
            'user' => [
                'name' => $name !== '' ? $name : 'Pengguna',
                'role' => $role !== '' ? $role : 'Anggota',
                'initials' => $this->initials($name),
            ],
            'tenant' => [
                'name' => $tenantName !== '' ? $tenantName : 'Organisasi',
                'meta' => null,
            ],
            'nav' => app(AppNavigation::class)->for($membership),
        ]);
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
