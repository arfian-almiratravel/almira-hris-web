# T12-FE — Approval UI

- **Dep:** T12-contract, T09.
- **Owner:** blade-ui.
- **Deliverable:** halaman daftar approval, detail request, timeline, dialog
  approve/reject/cancel, state stale/denied/empty; fixture lokal.
- **Scope file:** `backend/resources/views/approvals/**`, komponen
  `approval-timeline`, `confirm-dialog`, `status-badge`, CSS terkait, preview
  route lokal.
- **Wajib:**
  - Hanya assignment yang berhak tampil (UI; server tetap otoritatif).
  - Timeline step/actor/decision/time/reason; delegated actor terlihat.
  - Dialog konfirmasi spesifik; double-submit guard; fokus kembali.
  - State pending/approved/rejected/cancelled/stale/denied/empty.
- **Acceptance:** semua state contract; responsive/a11y; fixture local;
  `npm run build` + UI test lulus; screenshot.
- **Verifikasi:** `npm run build`, `php artisan test --filter=ApprovalUi`.
- **Out of scope:** domain approval, Policy, migration, route produksi.
