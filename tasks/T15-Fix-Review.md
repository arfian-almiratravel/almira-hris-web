# T15-Fix-Review — Reports & Notifications Review Findings

- **Status:** ready
- **Dep:** T15-FE, T15-BE (in review), T09-Fix-T11 accepted.
- **Owner:** backend + blade-ui; QA/reviewer final.
- **Tujuan:** memperbaiki temuan reviewer T15 sebelum T15 dinyatakan accepted.

## Scope file

- `backend/resources/views/reports/**`
- `backend/resources/views/notifications/**`
- `backend/app/Http/Controllers/Web/ReportController.php`
- `backend/app/Http/Controllers/Web/NotificationController.php`
- `backend/app/Services/Reports/**`
- `backend/app/Http/Requests/Reports/**`
- `backend/tests/Feature/Reports/**`, `backend/tests/Feature/Notifications/**`
- `backend/tests/Feature/Ui/ReportUiTest.php`
- `backend/database/migrations/**` hanya jika duplicate-export guard butuh
  kolom/index baru.

Jangan mengedit shared DataTable/layout/routes T11–T14 tanpa koordinasi.

## Temuan dan perbaikan wajib

### HIGH — Reset filter 422

- `resources/views/reports/attendance.blade.php`: `$resetHref` harus memakai
  `route('reports.attendance', ['date_from' => ..., 'date_to' => ...])` dengan
  rentang default/current filter yang valid.
- `resources/views/reports/leave.blade.php`: `$resetHref` harus memakai
  `route('reports.leave', ['year' => ...])`.
- Tambahkan test yang mengklik/mengikuti reset link dan memastikan 200, bukan
  422.

### HIGH — Notifikasi “Buka” bypass route

- `notifications/index.blade.php` jangan memakai `$linkUrl` langsung.
- Gunakan `route('notifications.open', $notification)` agar audit + recheck izin
  di `NotificationController::open()` berjalan.
- Pastikan notifikasi yang sudah tidak berizin tetap 403/404 dan tercatat.
- Test: open route dipanggil, audit event ada, permission revoked ditolak.

### HIGH — Duplicate export race

- `ReportExportService::request()` saat ini hanya `lockForUpdate()` pada query
  yang bisa kosong.
- Tambahkan guard unik/idempotency:
  - opsi A: kolom nullable `active_key` unik yang diisi saat status
    queued/running dan dikosongkan saat selesai; atau
  - opsi B: gunakan `idempotency_records` dengan unique
    `(tenant_id, actor, operation, key)`.
- Teruskan `idempotency_key` dari request/form; replay mengembalikan export yang
  sama; payload berbeda dengan key sama harus conflict.
- Test konkurensi/duplikasi; jangan hanya test sekuensial.

### MEDIUM — Pagination notifikasi dan jobs

- `notifications/index.blade.php`: tambahkan link halaman dengan
  `fullUrlWithQuery(['page' => ...])`, bukan hanya teks ringkasan.
- `reports/partials/jobs-table.blade.php`: render pagination jobs; saat ini
  service memakai `paginate(25)` tetapi halaman >1 tidak terjangkau.
- Pertahankan filter/query saat pindah halaman.

### MEDIUM/HIGH — Materialisasi laporan attendance

- `ReportQueryService::attendanceRows()` mengambil seluruh schedule/event lalu
  membangun semua baris di PHP sebelum dipotong.
- Hindari OOM pada dataset besar:
  - paginate/chunk query di database, atau
  - batasi rentang/default dan dokumentasikan batas;
  - ukur dengan dataset sintetis 10.000 employee (A12).
- Jangan mengubah hasil/urutan yang sudah diuji tanpa test pembanding.

### LOW — Konsistensi

- `permissionRevoked` jangan hardcode `false`; turunkan dari service/policy.
- `idempotency_key` yang diterima harus diteruskan ke service.
- Samakan drift komponen `x-t15` dengan komponen T09 yang dipakai.

## Acceptance

- Reset filter attendance/leave tidak menghasilkan 422.
- “Buka” notifikasi melewati `notifications.open`, audit dan recheck izin
  berjalan.
- Pagination notifikasi/jobs berfungsi dan mempertahankan query.
- Duplicate export dicegah oleh unique/idempotency guard; test konkurensi lulus.
- Laporan attendance tidak memuat seluruh dataset ke memori tanpa batas.
- `ReportUiTest` diperluas: reset, open, pagination, duplicate export,
  permission revoked.
- QA + reviewer final PASS; tidak ada critical/high terbuka.

## Verifikasi

```powershell
php artisan test --filter=Report
php artisan test --filter=Notification
php artisan test --filter=ReportUiTest
.\vendor\bin\pint --test
.\vendor\bin\phpstan analyse
```

Untuk uji 10k employee, gunakan dataset sintetis dan catat waktu/memori.

## Out of scope

- Report builder P19, payroll, chart, mobile.
- Perubahan shared DataTable/layout.
