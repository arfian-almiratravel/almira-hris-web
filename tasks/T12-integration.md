# T12-integration — Approval End-to-End

- **Dep:** T12-FE, T12-BE.
- **Owner:** orchestrator + backend + blade-ui + QA.
- **Deliverable:** approval list/detail memakai data nyata; aksi approve/reject/
  cancel tersambung; timeline dan state nyata.
- **Scope file:** glue route/controller/view, `backend/routes/web.php`,
  `backend/tests/Feature/Approval/**`.
- **Wajib:**
  - Uji approve/reject/cancel, stale version, self-approval, delegation.
  - Uji tenant lain, role salah, dua approver concurrent.
  - Hapus fixture dari production; preview hanya local/testing.
- **Acceptance:** W06/P08 pass; saldo/status tidak berubah ganda; audit ada;
  QA + reviewer PASS.
- **Verifikasi:** `php artisan test`, MySQL concurrency, `backend/scripts/verify.sh`.
- **Out of scope:** fitur baru, payroll.
