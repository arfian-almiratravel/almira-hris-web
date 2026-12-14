# T14-contract — Leave Contract

- **Dep:** T11-contract, T12-contract, A07/A08 approved.
- **Owner:** orchestrator; review backend + blade-ui + QA.
- **Deliverable:** `docs/contracts/T14.md` berstatus `approved`.
- **Scope file:** `docs/contracts/T14.md`.
- **Wajib memuat:**
  - Route time-off list, create, detail, cancel; filter status/year.
  - Role Employee self, Manager approval, HR admin; field scope.
  - View data: balance per policy, request rows, detail, approval timeline,
    attachment metadata, `can_cancel`.
  - Form: employee, policy, date, duration type, reason (≤200), delegate,
    attachments (≤5, ≤10 MB, tipe allowlist).
  - State: empty, loading, error, insufficient balance, overlap, invalid
    attachment, stale, cancellation/reversal, denied.
  - Redirect/flash; saldo dari server.
  - Acceptance W05/W06.
- **Acceptance:** contract approved; saldo/ledger eksplisit; attachment aturan
  jelas; tidak ada payroll deduction.
- **Bukti:** contract + review note.
- **Out of scope:** implementasi, payroll, encashment.
