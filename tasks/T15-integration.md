# T15-integration — Reports & Notifications End-to-End

- **Dep:** T15-FE, T15-BE.
- **Owner:** orchestrator + backend + blade-ui + QA.
- **Deliverable:** laporan/job/notifikasi memakai data nyata; download dan
  permission recheck terbukti.
- **Scope file:** glue route/controller/view, `backend/routes/web.php`,
  `backend/tests/Feature/Reports/**`.
- **Wajib:**
  - Uji laporan kosong/terisi, filter, field terlarang, tenant lain.
  - Uji permission dicabut sebelum download, link expired.
  - Uji job queued/running/failed/succeeded dan notifikasi read.
  - Hapus fixture production.
- **Acceptance:** W13/P18 pass; QA + reviewer PASS; UAT HR.
- **Verifikasi:** `php artisan test`, MySQL suite, `backend/scripts/verify.sh`.
- **Out of scope:** fitur baru, report builder, payroll.
