# T13-integration — Attendance End-to-End

- **Dep:** T13-FE, T13-BE.
- **Owner:** orchestrator + backend + blade-ui + QA.
- **Deliverable:** attendance list/KPI/koreksi memakai data nyata; lock dan
  timezone benar; E2E test.
- **Scope file:** glue route/controller/view, `backend/routes/web.php`,
  `backend/tests/Feature/Attendance/**`.
- **Wajib:**
  - Uji event duplicate, overnight, locked correction, tenant lain.
  - Uji koreksi pending/approved/rejected dan audit.
  - Hapus fixture production.
- **Acceptance:** W04/P05 pass; UI state nyata; QA + reviewer PASS.
- **Verifikasi:** `php artisan test`, MySQL suite, `backend/scripts/verify.sh`.
- **Out of scope:** fitur baru, payroll, mesin fingerprint.
