# T12-contract — Approval Contract

- **Dep:** T11-contract, A04 approved.
- **Owner:** orchestrator; review backend + blade-ui + QA.
- **Deliverable:** `docs/contracts/T12.md` berstatus `approved`.
- **Scope file:** `docs/contracts/T12.md`.
- **Wajib memuat:**
  - Route list approval, detail, approve/reject/cancel; filter status/feature.
  - Role approver sesuai assignment; self-approval deny; delegation.
  - View data: pending list, detail request, approval timeline, `can_act`,
    expected version, delegation actor.
  - Form keputusan: decision, reason, expected version; validasi.
  - State: pending, approved, rejected, cancelled, stale/conflict, denied,
    expired delegation, no eligible approver.
  - Redirect/flash dan audit metadata.
  - Acceptance W06/P08.
- **Acceptance:** contract approved; satu keputusan per step; versi/stale
  eksplisit; tidak ada field payroll.
- **Bukti:** contract + review note.
- **Out of scope:** implementasi, multi-level kompleks di luar A04.
