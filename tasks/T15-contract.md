# T15-contract — Reports & Notifications Contract

- **Dep:** T13-contract, T14-contract.
- **Owner:** orchestrator; review backend + blade-ui + QA.
- **Deliverable:** `docs/contracts/T15.md` berstatus `approved`.
- **Scope file:** `docs/contracts/T15.md`.
- **Wajib memuat:**
  - Route laporan absensi, laporan cuti, job status, notifikasi in-app,
    download/export.
  - Role HR/Admin, Manager scoped, Employee self; field permission.
  - View data: filter date/branch/status, rows, summary, job status,
    notification list/read state, download metadata.
  - State: empty, loading, error, denied, expired download, permission revoked,
    job queued/running/failed/succeeded.
  - Redirect/flash; notification bukan sumber status otoritatif.
  - Acceptance W13/P18 dan AC-T15.
- **Acceptance:** contract approved; scope/field permission eksplisit; download
  recheck saat akses; tidak ada report builder.
- **Bukti:** contract + review note.
- **Out of scope:** implementasi, report builder, email/push production.
