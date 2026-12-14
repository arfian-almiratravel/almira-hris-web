# T15-BE — Reports & Notifications Backend

- **Dep:** T10, T13-BE, T14-BE, T15-contract.
- **Owner:** backend.
- **Deliverable:** query laporan absensi/cuti field-scoped, job status/retry,
  download berizin, notifikasi in-app dan scope.
- **Scope file:** `backend/app/Http/Controllers/Web/ReportController.php`,
  `backend/app/Http/Controllers/Web/NotificationController.php`,
  `backend/app/Services/Reports/**`, `backend/app/Jobs/**`,
  `backend/app/Notifications/**`, `backend/app/Policies/ReportPolicy.php`,
  `backend/tests/Feature/Reports/**`, `backend/tests/Feature/Notifications/**`.
- **Acceptance:** field permission pada query/export; permission dicabut
  sebelum download ditolak; job retry idempotent; notifikasi memeriksa izin
  lagi; tenant isolation; W13/P18.
- **Verifikasi:** `php artisan test`, MySQL suite, Pint, PHPStan.
- **Bukti:** test akses/revocation + contoh laporan + job retry.
- **Out of scope:** UI, report builder, email/push production.
