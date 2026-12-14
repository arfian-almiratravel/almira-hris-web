<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Static component catalogue. No database access and no domain behaviour:
 * every row, badge and timeline entry below is synthetic demo data so the
 * reusable Blade UI kit can be reviewed in isolation (T09).
 *
 * The catalogue is a development aid and is intentionally limited to local
 * and testing environments; it returns 404 elsewhere.
 */
class ComponentCatalogController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless(app()->environment(['local', 'testing']), 404);

        return view('design-system.index', [
            'title' => 'Katalog komponen',
            'active' => 'design-system',
            'openDialog' => $request->query('dialog') === 'open',
            'tenant' => [
                'name' => 'Sintetis Nusantara',
                'meta' => 'Demo · data sintetis',
            ],
            'user' => [
                'name' => 'Rani Katalog',
                'role' => 'Admin (demo)',
                'initials' => 'RK',
            ],
            'nav' => $this->navigation(),
            'tableColumns' => $this->tableColumns(),
            'tableRows' => $this->tableRows(),
            'pagination' => [
                'page' => 2,
                'pages' => 5,
                'from' => 11,
                'to' => 20,
                'total' => 48,
            ],
            'filterFields' => $this->filterFields(),
            'catalogComponents' => $this->catalogComponents(),
            'statuses' => $this->statuses(),
            'attachments' => $this->attachments(),
            'approvalSteps' => $this->approvalSteps(),
            'jobs' => $this->jobs(),
            'wizardSteps' => $this->wizardSteps(),
            'fieldErrors' => [
                'full_name' => ['Nama lengkap wajib diisi.'],
                'email' => ['Format email tidak valid.'],
            ],
            'fieldIdMap' => [
                'full_name' => 'full_name',
                'email' => 'contact_email',
            ],
        ]);
    }

    /**
     * Grouped navigation. `visible => false` items are filtered out by the
     * AppShell component to demonstrate permission-aware rendering; hiding a
     * menu item is never authorization — Policies still decide server-side.
     *
     * @return array<int, array{title: string, items: array<int, array<string, mixed>>}>
     */
    private function navigation(): array
    {
        return [
            [
                'title' => 'Ringkasan',
                'items' => [
                    ['key' => 'home', 'label' => 'Beranda', 'href' => url('/'), 'icon' => 'building'],
                ],
            ],
            [
                'title' => 'Design system',
                'items' => [
                    ['key' => 'design-system', 'label' => 'Katalog komponen', 'href' => route('design-system.index'), 'icon' => 'inbox'],
                    ['key' => 'tokens', 'label' => 'Token & tipografi', 'href' => '#tokens', 'icon' => 'file'],
                    ['key' => 'components', 'label' => 'Komponen', 'href' => '#components', 'icon' => 'queue'],
                ],
            ],
            [
                'title' => 'Administrasi (contoh)',
                'items' => [
                    ['key' => 'employees', 'label' => 'Karyawan', 'href' => '#', 'icon' => 'user', 'disabled' => true],
                    ['key' => 'attendance', 'label' => 'Absensi', 'href' => '#', 'icon' => 'calendar', 'disabled' => true],
                    ['key' => 'audit', 'label' => 'Audit & pekerjaan', 'href' => '#', 'icon' => 'shield', 'visible' => false],
                ],
            ],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function tableColumns(): array
    {
        return [
            ['key' => 'name', 'label' => 'Nama', 'sortable' => true, 'sorted' => 'asc'],
            ['key' => 'unit', 'label' => 'Unit'],
            ['key' => 'status', 'label' => 'Status'],
            ['key' => 'updated', 'label' => 'Diperbarui', 'numeric' => true],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function tableRows(): array
    {
        return [
            [
                'id' => 'EMP-1042',
                'cells' => [
                    'name' => ['text' => 'Ayu Lestari', 'meta' => 'EMP-1042'],
                    'unit' => ['text' => 'People Ops'],
                    'status' => ['badge' => ['status' => 'success', 'label' => 'Aktif']],
                    'updated' => ['text' => '12 Des 2026'],
                ],
                'actions' => [
                    ['label' => 'Lihat', 'href' => '#', 'icon' => 'chevron-right', 'srSuffix' => 'Ayu Lestari'],
                ],
            ],
            [
                'id' => 'EMP-1043',
                'cells' => [
                    'name' => ['text' => 'Budi Santoso', 'meta' => 'EMP-1043'],
                    'unit' => ['text' => 'Finance'],
                    'status' => ['badge' => ['status' => 'success', 'label' => 'Aktif']],
                    'updated' => ['text' => '11 Des 2026'],
                ],
                'actions' => [
                    ['label' => 'Lihat', 'href' => '#', 'icon' => 'chevron-right', 'srSuffix' => 'Budi Santoso'],
                ],
            ],
            [
                'id' => 'EMP-1044',
                'cells' => [
                    'name' => ['text' => 'Citra Dewi', 'meta' => 'EMP-1044'],
                    'unit' => ['text' => 'Engineering'],
                    'status' => ['badge' => ['status' => 'warning', 'label' => 'Cuti']],
                    'updated' => ['text' => '10 Des 2026'],
                ],
                'actions' => [
                    ['label' => 'Lihat', 'href' => '#', 'icon' => 'chevron-right', 'srSuffix' => 'Citra Dewi'],
                ],
            ],
            [
                'id' => 'EMP-1045',
                'cells' => [
                    'name' => ['text' => 'Dimas Prakoso', 'meta' => 'EMP-1045'],
                    'unit' => ['text' => 'Sales'],
                    'status' => ['badge' => ['status' => 'danger', 'label' => 'Nonaktif']],
                    'updated' => ['text' => '9 Des 2026'],
                ],
                'actions' => [
                    ['label' => 'Lihat', 'href' => '#', 'icon' => 'chevron-right', 'srSuffix' => 'Dimas Prakoso'],
                ],
            ],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function filterFields(): array
    {
        return [
            [
                'name' => 'q',
                'label' => 'Cari komponen',
                'type' => 'search',
                'placeholder' => 'Nama komponen…',
                'debounce' => 300,
            ],
            [
                'name' => 'tone',
                'label' => 'Kategori',
                'type' => 'select',
                'placeholder' => 'Semua kategori',
                'options' => [
                    'navigasi' => 'Navigasi',
                    'data' => 'Data',
                    'form' => 'Formulir',
                    'status' => 'Status',
                ],
            ],
            [
                'name' => 'from',
                'label' => 'Dari tanggal',
                'type' => 'date',
            ],
            [
                'name' => 'to',
                'label' => 'Sampai tanggal',
                'type' => 'date',
            ],
        ];
    }

    /**
     * Client-side demo list for the debounced FilterBar. Real lists filter
     * server-side; this exists only in the static catalogue.
     *
     * @return array<int, array{name: string, category: string, keywords: string}>
     */
    private function catalogComponents(): array
    {
        return [
            ['name' => 'AppShell', 'category' => 'navigasi', 'keywords' => 'navigasi sidebar tenant'],
            ['name' => 'DataTable', 'category' => 'data', 'keywords' => 'tabel pagination sort'],
            ['name' => 'FilterBar', 'category' => 'data', 'keywords' => 'filter pencarian debounce'],
            ['name' => 'FormField', 'category' => 'form', 'keywords' => 'label error aria'],
            ['name' => 'Wizard', 'category' => 'form', 'keywords' => 'langkah draf review'],
            ['name' => 'StatusBadge', 'category' => 'status', 'keywords' => 'status label ikon'],
            ['name' => 'AttachmentPicker', 'category' => 'form', 'keywords' => 'lampiran unggah karantina'],
            ['name' => 'ApprovalTimeline', 'category' => 'status', 'keywords' => 'persetujuan delegasi'],
            ['name' => 'JobStatus', 'category' => 'status', 'keywords' => 'antrean pekerjaan korelasi'],
            ['name' => 'ConfirmDialog', 'category' => 'navigasi', 'keywords' => 'dialog fokus konfirmasi'],
            ['name' => 'EmptyState', 'category' => 'status', 'keywords' => 'kosong pemulihan'],
            ['name' => 'ErrorState', 'category' => 'status', 'keywords' => 'galat retry korelasi'],
        ];
    }

    /**
     * @return array<int, array{status: string, label: string}>
     */
    private function statuses(): array
    {
        return [
            ['status' => 'success', 'label' => 'Aktif'],
            ['status' => 'danger', 'label' => 'Ditolak'],
            ['status' => 'warning', 'label' => 'Menunggu'],
            ['status' => 'neutral', 'label' => 'Draf'],
            ['status' => 'accent', 'label' => 'Perlu tinjauan'],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function attachments(): array
    {
        return [
            ['name' => 'kontrak-kerja.pdf', 'size' => '1.8 MB', 'type' => 'PDF', 'state' => 'clean'],
            ['name' => 'bukti-transfer.png', 'size' => '640 KB', 'type' => 'PNG', 'state' => 'pending'],
            [
                'name' => 'berkas-tidak-diizinkan.exe',
                'size' => '120 KB',
                'type' => 'EXE',
                'state' => 'rejected',
                'error' => 'Jenis file tidak diizinkan oleh allowlist.',
            ],
            ['name' => 'dokumen-tambahan.pdf', 'size' => '9.4 MB', 'type' => 'PDF', 'state' => 'uploading', 'progress' => 64],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function approvalSteps(): array
    {
        return [
            [
                'title' => 'Pengajuan cuti',
                'actor' => 'Ayu Lestari',
                'role' => 'Karyawan',
                'decision' => 'approved',
                'time' => '10 Des 2026 09:12',
            ],
            [
                'title' => 'Persetujuan tingkat 1',
                'actor' => 'Budi Santoso',
                'role' => 'Manager',
                'decision' => 'approved',
                'time' => '10 Des 2026 14:03',
                'delegatedFrom' => 'Sari Wulandari',
                'reason' => 'Disetujui. Mohon pastikan serah terima pekerjaan sebelum tanggal mulai.',
            ],
            [
                'title' => 'Persetujuan HR (fallback)',
                'actor' => 'Rani Katalog',
                'role' => 'Admin/HR',
                'decision' => 'rejected',
                'time' => '11 Des 2026 08:40',
                'reason' => 'Saldo periode berjalan tidak mencukupi dan kebijakan tidak mengizinkan saldo negatif.',
            ],
            [
                'title' => 'Penyelesaian',
                'actor' => 'Sistem',
                'role' => 'Approval engine',
                'decision' => 'waiting',
            ],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function jobs(): array
    {
        return [
            [
                'name' => 'Sinkronisasi direktori',
                'status' => 'success',
                'correlation' => 'job_01JQ8Z3K4A7M2C',
                'time' => '12 Des 2026 08:00',
            ],
            [
                'name' => 'Pemindaian lampiran',
                'status' => 'running',
                'correlation' => 'job_01JQ8Z9F1B2N7D',
                'time' => '12 Des 2026 08:04',
            ],
            [
                'name' => 'Ekspor absensi bulanan',
                'status' => 'queued',
                'correlation' => 'job_01JQ90A5C8P3RE',
                'time' => '12 Des 2026 08:05',
            ],
            [
                'name' => 'Kirim email undangan',
                'status' => 'failure',
                'correlation' => 'job_01JQ90B7D9Q4SF',
                'time' => '12 Des 2026 08:06',
                'detail' => 'SMTP timeout setelah 3 percobaan. Percobaan ulang diizinkan untuk Admin.',
                'canRetry' => true,
            ],
            [
                'name' => 'Pembersihan file kedaluwarsa',
                'status' => 'failure',
                'correlation' => 'job_01JQ90C1E2R5TG',
                'time' => '12 Des 2026 08:07',
                'detail' => 'Menunggu izin admin; tombol coba ulang tidak ditampilkan.',
                'canRetry' => false,
            ],
        ];
    }

    /**
     * @return array<int, array{label: string, description: string}>
     */
    private function wizardSteps(): array
    {
        return [
            ['label' => 'Data pribadi', 'description' => 'Identitas dasar'],
            ['label' => 'Kepegawaian', 'description' => 'Unit & jabatan'],
            ['label' => 'Peran & akses', 'description' => 'Membership'],
            ['label' => 'Tinjau & kirim', 'description' => 'Review sebelum commit'],
        ];
    }
}
