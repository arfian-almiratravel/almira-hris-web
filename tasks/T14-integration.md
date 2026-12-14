# T14-integration — Leave End-to-End

- **Dep:** T14-FE, T14-BE.
- **Owner:** orchestrator + backend + blade-ui + QA.
- **Deliverable:** form cuti, saldo, approval, lampiran memakai data nyata;
  E2E test dan acceptance.
- **Scope file:** glue route/controller/view, `backend/routes/web.php`,
  `backend/tests/Feature/Leave/**`.
- **Wajib:**
  - Uji submit valid/invalid, overlap, saldo kurang, attachment invalid.
  - Uji approve/cancel/reversal idempotent dan concurrent approval.
  - Uji tenant lain, self-approval, permission denied.
  - Hapus fixture production.
- **Acceptance:** W05/W06 pass; saldo/ledger tepat; QA + reviewer PASS.
- **Verifikasi:** `php artisan test`, MySQL suite, `backend/scripts/verify.sh`,
  UAT HR.
- **Out of scope:** fitur baru, payroll.
