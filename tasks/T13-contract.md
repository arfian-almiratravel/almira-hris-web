# T13-contract — Attendance Contract

- **Dep:** T11-contract, T12-contract, A06 approved.
- **Owner:** orchestrator; review backend + blade-ui + QA.
- **Deliverable:** `docs/contracts/T13.md` berstatus `approved`.
- **Scope file:** `docs/contracts/T13.md`.
- **Wajib memuat:**
  - Route attendance list, filter tanggal/employee/status, correction form,
    schedule/shift view, period lock.
  - Role HR/Admin, Manager direct report, Employee self; field scope.
  - View data: attendance rows, KPI summary (on time/late/absent), shift,
    scheduled vs actual, correction status, lock status.
  - Form koreksi: event/work date, tipe, nilai lama/baru, alasan; validasi.
  - State: empty, loading, error, locked, duplicate, overnight, denied,
    correction pending/approved/rejected.
  - Redirect/flash; timezone tenant dan work date.
  - Acceptance W04/P05.
- **Acceptance:** contract approved; overnight dan lock eksplisit; tidak ada
  GPS/biometrik.
- **Bukti:** contract + review note.
- **Out of scope:** implementasi, mesin fingerprint production.
