# T11-contract — Employee & Organization Contract

- **Dep:** T03, T04, T09; A03/A04 approved.
- **Owner:** orchestrator; review oleh backend + blade-ui + QA.
- **Deliverable:** `docs/contracts/T11.md` berstatus `approved`.
- **Scope file:** `docs/contracts/T11.md` saja.
- **Wajib memuat:**
  - Route directory/detail/create wizard 4 tahap/edit/archive; filter, sort,
    pagination, search.
  - Role Admin/HR, Manager direct report, Employee self; field masking.
  - View data: paginator, filter state, `can` flags, employee detail, private
    fields masked, org/job/level/grade refs, assignment history, invite status.
  - Form: personal, employment, invite; field, tipe, required, validasi,
    pesan error; tidak ada payroll profile di R1.
  - State: loading, empty, filtered-empty, error, denied, duplicate,
    stale/conflict, success.
  - Redirect/flash setelah create/update/archive/invite.
  - Acceptance W02/W03 dan AC terkait.
- **Acceptance:** contract disetujui tiga reviewer; tidak ada field ambigu;
  field payroll tidak muncul; semua state punya perilaku.
- **Bukti:** link contract + catatan review.
- **Out of scope:** implementasi FE/BE, migration, view.
