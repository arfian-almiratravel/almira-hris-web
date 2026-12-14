# T14-FE — Leave UI

- **Dep:** T14-contract, T09.
- **Owner:** blade-ui.
- **Deliverable:** halaman saldo cuti, daftar request, form pengajuan, detail +
  timeline, attachment picker, state saldo kurang/overlap/error; fixture lokal.
- **Scope file:** `backend/resources/views/leave/**`, komponen form/tabel/
  attachment/timeline, CSS terkait, preview route lokal.
- **Wajib:**
  - Saldo dari server (fixture) dengan unit jelas; jangan hitung di UI.
  - Form reason counter 200; attachment count/size/type feedback.
  - State submit, disabled, error, denied, stale, cancellation.
  - Responsive/a11y; keyboard/focus.
- **Acceptance:** semua state contract; fixture local; `npm run build` + UI test
  lulus; screenshot.
- **Verifikasi:** `npm run build`, `php artisan test --filter=LeaveUi`.
- **Out of scope:** ledger/domain/Policy/migration, route produksi.
