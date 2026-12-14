# T15-FE — Reports & Notifications UI

- **Dep:** T15-contract, T09, T13-FE, T14-FE.
- **Owner:** blade-ui.
- **Deliverable:** halaman laporan absensi/cuti, job status, notification center,
  download state, empty/error/denied; fixture lokal.
- **Scope file:** `backend/resources/views/reports/**`,
  `backend/resources/views/notifications/**`, komponen tabel/filter/job-status/
  status-badge, CSS terkait. Tidak membuat route aplikasi/preview.
- **Wajib:**
  - Filter date/branch/status; tabel server-side style.
  - Job status queued/running/succeeded/failed dengan correlation/retry UI.
  - Notification list scoped, read/unread, link yang memeriksa izin.
  - Download state: preparing/expired/denied.
  - Responsive/a11y; tidak ada fixture/mock di jalur produksi.
- **Acceptance:** semua state contract tampil di route produksi; `npm run build`
  + `ReportUiTest` lulus; tidak ada data-preview; screenshot.
- **Verifikasi:** `npm run build`, `php artisan test --filter=ReportUi`.
- **Out of scope:** query/report domain, job backend, Policy, route produksi.
