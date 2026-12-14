# T13-FE — Attendance UI

- **Dep:** T13-contract, T09.
- **Owner:** blade-ui.
- **Deliverable:** halaman attendance list/filter/KPI, shift display, correction
  form, locked state, empty/error/denied; fixture lokal.
- **Scope file:** `backend/resources/views/attendance/**`, komponen tabel/filter/
  form/status, CSS terkait, preview route lokal.
- **Wajib:**
  - Tampilkan work date/timezone jelas; bedakan scheduled vs actual.
  - KPI ringkas; status tidak hanya warna.
  - Form koreksi dengan alasan; error inline; state locked menjelaskan alasan.
  - Responsive/a11y; keyboard/focus.
- **Acceptance:** semua state contract; fixture local; `npm run build` + UI test
  lulus; screenshot.
- **Verifikasi:** `npm run build`, `php artisan test --filter=AttendanceUi`.
- **Out of scope:** domain event/correction, migration, Policy, route produksi.
