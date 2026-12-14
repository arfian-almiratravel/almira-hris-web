# T11-integration — Employee & Organization End-to-End

- **Dep:** T11-FE, T11-BE.
- **Owner:** orchestrator + backend + blade-ui + QA.
- **Deliverable:** FE tersambung ke controller/data nyata; preview/fixture
  dihapus dari jalur produksi; E2E test dan acceptance W02/W03.
- **Scope file:** glue route/controller/view yang disepakati,
  `backend/routes/web.php`, `backend/tests/Feature/Employee/**`.
- **Wajib:**
  - Ganti fixture dengan data server; error validasi nyata.
  - Uji create wizard, duplicate, field masking, assignment, archive.
  - Uji tenant lain 404/403, role denied, stale/conflict.
  - Hapus mock route/data dari production; preview hanya local/testing.
- **Acceptance:** W02/W03 pass; UI state nyata; negative test lulus; screenshot
  lokal; QA + reviewer PASS.
- **Verifikasi:** `php artisan test`, MySQL suite, `npm run build`,
  `backend/scripts/verify.sh`, UAT HR.
- **Out of scope:** fitur baru, payroll, mobile.
