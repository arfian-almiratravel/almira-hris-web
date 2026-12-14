# T12-BE — Approval Engine Backend

- **Dep:** T07, T10, T11-BE, T12-contract.
- **Owner:** backend.
- **Deliverable:** approval rule/step/instance/delegation/decision; snapshot
  routing saat submit; keputusan atomic dengan version check; list scoped.
- **Scope file:** `backend/app/Domain/Approval/**`,
  `backend/app/Models/Approval*.php`, `backend/app/Models/Delegation.php`,
  `backend/app/Http/Controllers/Web/ApprovalController.php`,
  `backend/app/Http/Requests/Approval/**`,
  `backend/app/Policies/ApprovalPolicy.php`,
  `backend/tests/Feature/Approval/**`, `backend/tests/Integration/Approval/**`.
- **Acceptance:** approver salah/nonaktif/self/stale ditolak; satu keputusan
  per step; concurrent hanya satu sukses; delegation expired ditolak; audit
  tercatat; W06/P08.
- **Verifikasi:** `php artisan test`, MySQL concurrency suite, Pint, PHPStan.
- **Bukti:** concurrency test + matrix allow/deny + audit sample.
- **Out of scope:** UI, payroll approval, multi-level di luar A04.
