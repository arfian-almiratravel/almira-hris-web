# T13-BE — Attendance Backend

- **Dep:** T08, T11-BE, T12-BE, T13-contract.
- **Owner:** backend.
- **Deliverable:** shift, schedule assignment, attendance event append-only,
  correction dengan approval, period lock, work date/timezone.
- **Scope file:** `backend/app/Domain/Attendance/**`,
  `backend/app/Models/Attendance*.php`, `backend/app/Models/Shift.php`,
  `backend/app/Models/ScheduleAssignment.php`,
  `backend/app/Models/PeriodLock.php`,
  `backend/app/Http/Controllers/Web/AttendanceController.php`,
  `backend/app/Http/Requests/Attendance/**`,
  `backend/app/Policies/AttendancePolicy.php`,
  `backend/tests/Feature/Attendance/**`, `backend/tests/Integration/Attendance/**`.
- **Acceptance:** duplicate `client_event_id` satu event; overnight shift benar;
  locked period menolak koreksi; event asli immutable; tenant/authorization
  lulus; W04/P05.
- **Verifikasi:** `php artisan test`, MySQL suite, Pint, PHPStan.
- **Bukti:** domain/concurrency test + contoh perhitungan shift.
- **Out of scope:** UI, GPS/biometrik, mesin fingerprint production.
