# T09-Fix-T11 — DataTable Query Preservation

- **Dep:** T09, T11-FE-1/2/3.
- **Owner:** backend/blade-ui (satu worker; shared component owner).
- **Deliverable:** DataTable mempertahankan filter/search/sort saat sort dan
  pagination; tombol sort menjadi link nyata; tidak ada `data-demo-action` untuk
  kolom sortable.
- **Scope file:**
  - `backend/resources/views/components/data-table.blade.php`
  - `backend/resources/views/components/t11/data-table.blade.php` (jika perlu)
  - `backend/app/Domain/Employee/EmployeePresenter.php`
  - `backend/app/Domain/Approval/ApprovalPresenter.php`
  - `backend/app/Domain/Attendance/AttendancePresenter.php`
  - `backend/app/Domain/Leave/LeavePresenter.php`
  - `backend/app/Services/Reports/ReportQueryService.php`
  - test terkait di `backend/tests/Feature/**`
- **Wajib:**
  - Tambahkan `sort_key` pada column contract agar `name` bisa memetakan ke
    `full_name`, dst.
  - Sort link memakai `request()->fullUrlWithQuery(['sort' => ..., 'direction' => ..., 'page' => 1])`.
  - Pagination memakai `fullUrlWithQuery(['page' => ...])` sehingga filter,
    search, sort, dan per_page tetap terbawa.
  - Pertahankan `aria-sort` dan label aksesibel.
  - Jangan mengubah desain/komponen shared lain.
- **Acceptance:**
  - Dari `/employees?q=...&status=...&sort=...`, pindah halaman tidak
    menghilangkan query.
  - Klik sort tidak menghilangkan filter/search dan reset ke halaman 1.
  - Test baru mencakup query preservation untuk minimal T11 dan satu tabel T12–T15.
- **Verifikasi:** `php artisan test`, Pint, PHPStan; cek manual URL.
- **Out of scope:** redesign tabel, route baru, data baru.
