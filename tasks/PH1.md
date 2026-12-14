# PH1 — Fondasi Laravel dan UI

Tujuan fase: aplikasi Laravel/MySQL berjalan, akses dan tenant scope teruji,
UI kit siap, audit/file/queue baseline ada. **Belum ada fitur HR penuh.**

## T04 — Inisialisasi Laravel/Blade dan pipeline

- **Dep:** T02, T03.
- **Deliverable:** `backend/` Laravel dari versi yang disetujui; lockfile;
  `.env.example` tanpa secret; Pint/PHPStan; CI; health endpoint non-sensitif;
  build aset.
- **Scope file:** `backend/**`, `scripts/**`, `README.md`.
- **Langkah:** buat project, konfigurasi MySQL, set app key lokal, pasang
  formatter/static analysis, buat health route, pipeline install/build/test.
- **Acceptance:** install dari lockfile dan build aset berhasil di environment
  bersih; health merespons; tidak ada secret; `php artisan test` awal lulus.
- **Bukti:** log install/build, versi, health response, CI run.
- **Out of scope:** fitur domain, migration final.

## T05 — Migration fondasi MySQL dan fixture sintetis

- **Dep:** T03, T04.
- **Deliverable:** migration identity/membership, tabel paket auth/permission,
  organisasi/karyawan awal; seeder dua tenant sintetis.
- **Scope file:** `backend/database/**`, `backend/app/Models/**`.
- **Acceptance:** `migrate:fresh` dan upgrade rehearsal lulus; FK/unique menolak
  referensi salah; dua tenant dengan role/employee berbeda; tidak ada password
  produksi.
- **Bukti:** migration status, test constraint, seed output tersanitasi.
- **Out of scope:** seluruh tabel transaksi (T11–T14).

## T06 — Session web dan lifecycle auth

- **Dep:** T05.
- **Deliverable:** login/logout, throttle, rotasi session, CSRF, reset password,
  akun/membership nonaktif ditolak; TTL sesuai A10.
- **Scope file:** `backend/app/Http/**`, `backend/routes/web.php`,
  `backend/resources/views/auth/**`, `backend/tests/Feature/Auth/**`.
- **Acceptance:** valid/invalid login, session rotation, logout, CSRF, inactive,
  reset token sekali pakai teruji.
- **Bukti:** feature test + catatan cookie flags.
- **Out of scope:** Sanctum/mobile, MFA.

## T07 — Spatie/Policies dan tenant scope

- **Dep:** T06.
- **Deliverable:** role/permission R1, Policy per entity, tenant-scoped query,
  cache reset, test allow/deny.
- **Scope file:** `backend/app/Policies/**`, `backend/app/Models/**`,
  `backend/app/Http/Middleware/**`, `backend/config/permission.php`,
  `backend/tests/Feature/Authorization/**`.
- **Acceptance:** setiap aksi R1 punya allow/deny; tenant lain, non-owner,
  inactive user, self-approval ditolak; raw query/job scope diuji.
- **Bukti:** matrix role/resource/channel + test result.
- **Out of scope:** role matrix final A04 jika belum diputuskan (blocked).

## T08 — Route web, Form Request, error standard

- **Dep:** T03, T07.
- **Deliverable:** route map web R1, Form Request, validation error HTML,
  403/404/409/422/500, pagination/filter/sort server-side.
- **Scope file:** `backend/routes/web.php`, `backend/app/Http/**`,
  `backend/tests/Feature/Http/**`.
- **Acceptance:** route sesuai scope; validasi server; error state teruji;
  tidak ada query di view; pagination max.
- **Bukti:** route list, feature test, contoh response error.
- **Out of scope:** API `/api/v1` (mobile nanti).

## T09 — Blade design tokens dan komponen reusable

- **Dep:** T04.
- **Deliverable:** `tokens.css`, Inter, AppShell, DataTable, FilterBar, FormField,
  Wizard, StatusBadge, AttachmentPicker, ApprovalTimeline, JobStatus,
  ConfirmDialog; halaman katalog komponen; responsive.
- **Scope file:** `backend/resources/**`, `backend/public/**`,
  `backend/app/Http/Controllers/Web/ComponentCatalogController.php`.
- **Acceptance:** checklist design system; state loading/empty/error/disabled;
  keyboard/focus/kontras/text scaling/reduced motion; viewport 390/768/desktop.
- **Bukti:** katalog + screenshot lokal + checklist.
- **Out of scope:** dark mode, library chart.

## T10 — Audit, file privat, queue dan outbox baseline

- **Dep:** T05, T07.
- **Deliverable:** audit event, file object + private storage, job status/retry,
  outbox after commit, scan status placeholder, redaksi log.
- **Scope file:** `backend/app/Services/Audit/**`, `backend/app/Services/Files/**`,
  `backend/app/Jobs/**`, `backend/database/migrations/**`,
  `backend/tests/Feature/Audit/**`, `backend/tests/Feature/Files/**`.
- **Acceptance:** rollback tidak mengirim event sukses; replay tidak menduplikasi;
  job tenant A tidak memakai konteks B; file belum clean tidak dapat diunduh;
  log tanpa token/PII.
- **Bukti:** integration test + contoh audit/log tersanitasi.
- **Out of scope:** provider storage/scanner production (A08).

## Exit gate PH1

- T04–T10 accepted.
- Aplikasi bisa login, tenant scope dan Policy terbukti, UI kit siap.
- Belum ada klaim fitur HR selesai.
