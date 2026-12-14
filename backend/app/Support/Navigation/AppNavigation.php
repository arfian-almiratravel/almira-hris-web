<?php

namespace App\Support\Navigation;

use App\Models\Membership;
use App\Models\TenantContext;
use Illuminate\Support\Facades\Route;

/**
 * Single source of truth for the authenticated sidebar.
 *
 * Permission checks are UI-only; every route/controller still enforces its
 * own Policy server-side.
 */
class AppNavigation
{
    /**
     * @return array<int, array{title:string,items:array<int,array<string,mixed>>}>
     */
    public function for(Membership $membership): array
    {
        $groups = [
            [
                'title' => 'Ringkasan',
                'items' => [
                    $this->item('dashboard', 'Beranda', route('app.dashboard'), 'building', true),
                ],
            ],
            [
                'title' => 'Kepegawaian',
                'items' => [
                    $this->item(
                        'employees',
                        'Karyawan',
                        route('employees.index'),
                        'user',
                        TenantContext::can($membership, 'employee.directory.view'),
                    ),
                    $this->item(
                        'organization',
                        'Organisasi',
                        route('organization.index'),
                        'building',
                        TenantContext::can($membership, 'org.view'),
                    ),
                ],
            ],
            [
                'title' => 'Waktu & cuti',
                'items' => [
                    $this->item(
                        'attendance',
                        'Absensi',
                        route('attendance.index'),
                        'clock',
                        TenantContext::can($membership, 'attendance.view'),
                    ),
                    $this->item(
                        'leave',
                        'Cuti & izin',
                        route('leave.index'),
                        'calendar',
                        TenantContext::can($membership, 'leave.view'),
                    ),
                    $this->item(
                        'approvals',
                        'Approval',
                        route('approvals.index'),
                        'check',
                        TenantContext::can($membership, 'approval.view'),
                    ),
                ],
            ],
            [
                'title' => 'Laporan',
                'items' => [
                    $this->item(
                        'reports',
                        'Laporan',
                        route('reports.index'),
                        'file',
                        TenantContext::can($membership, 'report.view')
                            || TenantContext::can($membership, 'report.job.view'),
                    ),
                    $this->item(
                        'jobs',
                        'Job & export',
                        route('reports.jobs'),
                        'queue',
                        TenantContext::can($membership, 'report.job.view'),
                    ),
                ],
            ],
            [
                'title' => 'Administrasi',
                'items' => [
                    $this->item(
                        'notifications',
                        'Notifikasi',
                        route('notifications.index'),
                        'inbox',
                        TenantContext::can($membership, 'notification.view'),
                    ),
                ],
            ],
        ];

        // Development aid only; Route::has() keeps production free of a 404 link.
        if (Route::has('design-system.index')) {
            $groups[] = [
                'title' => 'Pengembangan',
                'items' => [
                    $this->item('design-system', 'Katalog komponen', route('design-system.index'), 'inbox', true),
                ],
            ];
        }

        return array_values(array_filter(array_map(function (array $group): array {
            $group['items'] = array_values(array_filter(
                $group['items'],
                static fn (array $item): bool => $item['visible'] !== false,
            ));

            return $group;
        }, $groups), static fn (array $group): bool => $group['items'] !== []));
    }

    /**
     * @return array{key:string,label:string,href:string,icon:string,visible:bool}
     */
    private function item(string $key, string $label, string $href, string $icon, bool $visible): array
    {
        return [
            'key' => $key,
            'label' => $label,
            'href' => $href,
            'icon' => $icon,
            'visible' => $visible,
        ];
    }
}
