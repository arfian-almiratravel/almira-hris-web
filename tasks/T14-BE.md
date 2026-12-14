# T14-BE — Leave Backend

- **Dep:** T08, T10, T11-BE, T12-BE, T14-contract.
- **Owner:** backend.
- **Deliverable:** policy version, account, ledger, request draft/submit/approve/
  reject/cancel/reversal, attachment, saldo otoritatif; test.
- **Scope file:** `backend/app/Domain/Leave/**`, `backend/app/Models/Leave*.php`,
  `backend/app/Http/Controllers/Web/LeaveController.php`,
  `backend/app/Http/Requests/Leave/**`, `backend/app/Policies/LeavePolicy.php`,
  `backend/tests/Feature/Leave/**`, `backend/tests/Integration/Leave/**`.
- **Acceptance:** validasi policy/date/reason; overlap/saldo; approve/cancel
  idempotent; ledger tepat sekali; attachment aturan; tenant/authorization
  lulus; W05/W06.
- **Verifikasi:** `php artisan test`, MySQL suite (ledger/concurrency), Pint,
  PHPStan.
- **Bukti:** golden fixture saldo + concurrency test + audit sample.
- **Out of scope:** UI, payroll deduction, encashment.
