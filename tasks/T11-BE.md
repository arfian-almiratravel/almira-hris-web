# T11-BE — Employee & Organization Backend

- **Dep:** T05, T07, T10, T11-contract.
- **Owner:** backend.
- **Deliverable:** master org/job/level/grade; employee create/update/archive;
  private fields; assignment history; invite eksplisit; Policy dan test.
- **Scope file:** `backend/app/Domain/Employee/**`, `backend/app/Models/**`,
  `backend/database/migrations/**`,
  `backend/app/Http/Controllers/Web/EmployeeController.php`,
  `backend/app/Http/Controllers/Web/OrganizationController.php`,
  `backend/app/Http/Requests/Employee/**`, `backend/app/Http/Requests/Organization/**`,
  `backend/app/Policies/EmployeePolicy.php`, `backend/app/Policies/OrganizationPolicy.php`,
  `backend/tests/Feature/Employee/**`, `backend/tests/Feature/Organization/**`,
  `backend/tests/Integration/Employee/**`.
- **Acceptance:** duplicate employee number/email per tenant ditolak; field
  sensitif tidak masuk DTO/HTML umum; wizard create atomik (tidak parsial);
  assignment tidak overlap; archive tidak merusak history; tenant isolation
  dan authorization lulus; W02/W03.
- **Verifikasi:** `php artisan test`, MySQL suite, Pint, PHPStan.
- **Bukti:** test result + matrix allow/deny + contoh query scoped.
- **Out of scope:** Blade view/CSS, payroll profile, email production.
