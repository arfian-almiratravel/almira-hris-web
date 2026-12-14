# 01 — Register Keputusan (A01–A12)

Status: hidup. Setiap perubahan harus dicatat dengan tanggal, keputusan, dan
pemberi keputusan. Jangan mengubah keputusan secara diam-diam di kode.

## Ringkasan

| ID | Topik | Status | Keputusan / rekomendasi | Blocker untuk |
|---|---|---|---|---|
| A01 | Scope rilis | **APPROVED** | Web dulu; R1 = fondasi + karyawan + absensi + cuti + approval. Payroll/mobile ditunda. | — |
| A02 | Repo, toolchain, versi | **APPROVED (2026-12-11)** | Laravel 13, PHP 8.4, MySQL 8.4 LTS, Node 24, Composer 2.11; compose `almira-hris`; dev `artisan serve` 8081; build image proyek di T04 + pull `node:24-bookworm-slim`. Rincian `docs/09-docker.md`. | — |
| A03 | Identity, membership, PK, email uniqueness | **APPROVED (R1, 2026-12-11)** | `users` global + `memberships` per tenant; email login unik global; employee link opsional; PK ULID CHAR(26); Spatie role pada membership tanpa teams; employee_number unik per tenant. | — |
| A04 | Role matrix, scope atasan, approval, delegasi, self-approval | **APPROVED (R1, 2026-12-11)** | Admin/HR/Manager/Employee (+Auditor opsional); direct reports; satu level approval; delegasi time-bound; self-approval selalu ditolak; field sensitif per brief. | — |
| A05 | Payroll, currency, pajak/BPJS/THR | **DEFERRED** | Tidak ada payroll di R1. Dibuka sebelum R2. | R2 |
| A06 | Metode absensi, koreksi, lock, timezone/shift | **APPROVED (R1, 2026-12-11)** | Web clock + manual HR + CSV; tanpa GPS/biometrik; koreksi dengan approval; lock bulanan; overnight shift; clock_in/out. | — |
| A07 | Jenis/unit cuti, accrual, expiry, half-day, negative balance | **APPROVED (R1, 2026-12-11)** | Fixed/anniversary/unlimited; unit hari; half-day disiapkan; negative default ditolak; ledger sumber saldo; lampiran 5×10 MB. | — |
| A08 | Storage, scanner, mail/push, queue/cache/session driver | **APPROVED (R1, 2026-12-11)** | Local private storage dev; scanner status + stub dev; Mailpit; queue/cache/session database; tanpa Redis; produksi diputuskan sebelum deploy. | — |
| A09 | Mobile minimum OS, signing, store | **DEFERRED** | Mobile bukan R1. | R3 |
| A10 | Session/token TTL, reset/invitation, MFA | **APPROVED (R1, 2026-12-11)** | Database session; idle 8 jam/absolute 12 jam; rotasi; throttle; reset 60 menit; invitation 72 jam; MFA deferred. | — |
| A11 | Migrasi data riil | **DEFERRED** | Tidak ada migrasi produksi di R1; hanya data sintetis. | R1 selesai |
| A12 | SLA/SLO, kapasitas, RPO/RTO | **OPEN** | Konflik target: PRD 99,5% + list p95 ≤2 dtk vs arsitektur lama 99,9% + API p95 <500 ms. Tetapkan satu set sebelum T24. | T24/T25 |

## Detail keputusan

### A01 — Scope (APPROVED)

- Tanggal: 11 Desember 2026.
- Keputusan pengguna: kerjakan web lebih dulu; R1 cukup fondasi + karyawan +
  absensi + cuti + approval.
- Konsekuensi: payroll, mobile, reimbursement, pinjaman, aset, lifecycle,
  produktivitas, report builder, dan integrasi tidak dikerjakan di R1.
- Rujukan: `docs/00-scope.md`.

### A02 — Repo dan toolchain (APPROVED 2026-12-11)

- Repo: `D:\almira-hris-web` (disetujui).
- Stack R1 yang disetujui:
  - Laravel **13.x** (stabil 2026-03; security sampai 2028-03).
  - PHP **8.4**, Composer **2.11**, MySQL **8.4 LTS**, Node **24 LTS**, npm 12.
  - Queue/cache/session = **database**; tanpa Redis.
  - Dev web: `php artisan serve` port **8081**; DB host opsional `127.0.0.1:3307`;
    Mailpit opsional.
  - FPM/nginx produksi **deferred**; bukan T04.
- Compose project **`almira-hris`**; network/volume/port terpisah; tanpa
  `container_name`; jangan menyentuh `wadesk`/`hrmgo`.
- Image app: baseline lokal `serversideup/php:8.4-cli`; T04 membangun image
  proyek dari base itu (Dockerfile proyek). Pull `node:24-bookworm-slim`
  disetujui untuk service build.
- CI vendor, hosting, browser minimum belum diputuskan; bukan blocker T04,
  tetapi harus dicatat saat T04. Jangan mengunci CI tanpa verifikasi.
- T02 tidak membuat `docker-compose.yml` final atau aplikasi Laravel.

### A03 — Identity dan membership (APPROVED R1, 2026-12-11)

1. **User global, membership per tenant.** `users` menyimpan identitas login;
   `memberships` menghubungkan user ke tenant dan menyimpan status/role.
   Satu user boleh menjadi anggota beberapa tenant.
2. **Email login unik global.** `users.email` unik; login memakai email global.
   `employee_private.email` opsional dan boleh berbeda dari email login.
   Duplikasi dicek case-insensitive (normalisasi lowercase).
3. **Employee link opsional.** `memberships.employee_id` nullable; employee
   boleh ada tanpa user sampai diundang. Admin/auditor boleh punya membership
   tanpa employee. Unique `(tenant_id, user_id)`; satu employee maksimal satu
   membership aktif per tenant.
4. **PK ULID CHAR(26).** Semua entity domain memakai ULID (Laravel `HasUlids`).
   Tambahkan unique `(tenant_id, id)`; FK komposit `(tenant_id, <entity>_id)`
   untuk relasi berisiko lintas tenant (employee, leave_account, leave_request,
   leave_ledger, approval, attendance).
5. **Spatie role pada membership, tanpa teams mode.** Role/permission global
   didefinisikan sekali; assignment ditempel ke `memberships` (bukan `users`).
   Tenant scope berasal dari membership. Cache izin per membership; reset saat
   tenant/peran berubah.
6. **Employee number unik per tenant**; tenant lain boleh memakai nomor sama.
7. Status membership: `invited`, `active`, `inactive`; hanya `active` yang
   boleh mengakses. Nonaktif mencabut session.

### A04 — Role dan approval (APPROVED R1, 2026-12-11)

**Role R1:** Admin, HR, Manager/Approver, Employee; Auditor opsional (read-only
audit). Tidak ada role Finance/Payroll di R1.

| Aksi | Admin | HR | Manager | Employee | Auditor |
|---|---|---|---|---|---|
| Kelola tenant/user/role | ✓ | — | — | — | — |
| Master org/job/grade/status | ✓ | ✓ | — | — | — |
| Employee CRUD + field privat | ✓ | ✓ | — | — | — |
| Lihat directory | ✓ | ✓ | direct report | diri | — |
| Absensi manual/import/koreksi | ✓ | ✓ | approve correction direct report | clock + request sendiri | — |
| Kebijakan/akun/saldo cuti | ✓ | ✓ | — | — | — |
| Ajukan cuti | ✓ | ✓ | ✓ | ✓ | — |
| Approve cuti | fallback | fallback | direct report | — | — |
| Lihat audit/job | ✓ | — | — | — | ✓ |

- **Scope atasan:** direct reports via `employment_assignments.manager_employee_id`
  pada assignment aktif. Org subtree ditunda; `job_level.rank` bukan otorisasi.
- **Level approval:** satu level untuk R1; model `approval_steps.sequence`
  disiapkan untuk multi-level tanpa migrasi besar.
- **Routing/fallback:** manager aktif → HR → Admin → submit ditolak dengan
  pesan jelas. Tidak ada request orphan. Instance approval menyimpan approver
  hasil routing (`resolved_approver_membership_id`, `resolved_from`) agar
  fallback dapat diaudit dan diputuskan.
- **Delegasi:** time-bounded, per fitur (`leave`, `attendance_correction`);
  status active/revoked/expired; delegate membership aktif + berizin; tidak
  boleh self-delegation; satu delegasi aktif per delegator/fitur. Decision
  mencatat aktor, `acted_for_membership_id`, dan `delegation_id` agar delegate
  dapat memutuskan atas nama approver dan tetap diaudit.
- **Self-approval:** selalu ditolak server-side, termasuk multi-role.
- **Reject:** alasan wajib; approve komentar opsional.
- **Cancel/reversal:** employee boleh cancel sebelum cuti mulai; HR boleh
  cancel/reverse dengan alasan kapan pun; setelah mulai hanya HR. Reversal
  membuat entri ledger kompensasi, bukan edit/hapus.
- **Field sensitif:** directory = nama, employee number, org, job, status.
  HR/Admin = field privat (NIK/NPWP terenkripsi, tanggal lahir, alamat,
  emergency contact, email/phone pribadi). Manager = subset aman; bukan
  NIK/NPWP/alamat/emergency contact. Employee = profil sendiri yang aman.
  Salary/compensation tidak ada di R1.
- **Audit/job access:** Admin + Auditor opsional; HR tidak otomatis.

### A06 — Absensi (APPROVED R1, 2026-12-11)

- **Sumber:** web clock (karyawan), input manual HR, import CSV. Tanpa
  fingerprint/GPS/biometrik/mobile.
- **Clock luar kantor:** diizinkan di R1; IP/user agent dicatat; geo-fence
  ditunda.
- **Koreksi:** karyawan mengajukan untuk event sendiri; HR dapat membuat;
  approval manager direct report (fallback HR); self-approval ditolak; koreksi
  approved membuat event/record baru; event asli immutable.
- **Period lock:** bulanan per tenant; koreksi ke periode locked ditolak
  server-side termasuk POST langsung. HR dapat unlock dengan alasan + audit.
- **Shift:** overnight didukung; `work_date` = tanggal lokal shift start; waktu
  UTC; timezone tenant untuk tampilan.
- **Event type:** `clock_in`/`clock_out`; break dari `shifts.break_minutes`,
  bukan event break terpisah.
- **Idempotency:** `client_event_id` unik per tenant; import memakai external
  ID; retry tidak menggandakan.
- **Schedule master:** shift + schedule assignment CRUD; unique
  `(tenant_id, employee_id, work_date)` untuk assignment aktif; arsip.

### A07 — Cuti (APPROVED R1, 2026-12-11)

- **Jenis/unit:** policy-driven; seed annual/sick/unpaid; unit **hari** untuk
  R1. Model hour/half-day disiapkan; aktivasi per policy.
- **Balance type:** fixed (tahun kalender), anniversary (tanggal join),
  unlimited.
- **Accrual:** grant awal periode + adjustment manual; accrual bulanan lewat
  `accrual_rule` JSON tidak default.
- **Expiry:** akhir periode; carry-over default **off**; jika aktif harus
  eksplisit dan tercatat di ledger.
- **Half-day:** `duration_type=half_day` + sesi AM/PM; validasi + ledger siap;
  UI mengikuti policy.
- **Negative balance:** default **ditolak**; hanya `allow_negative` atau
  adjustment HR berizin dengan alasan + audit.
- **Ledger:** sumber otoritatif; `balance_cache` hanya cache; `event_key` unik;
  approve/cancel/reversal tepat sekali.
- **Approval:** satu level (A04); approve final mendebit ledger; reject tidak.
- **Overlap:** tidak boleh overlap dengan request aktif (submitted/approved)
  untuk employee yang sama, lintas policy; half-day memakai interval.
- **Eligibility:** employee aktif; syarat masa kerja/join date per policy;
  saldo cukup kecuali unlimited/allow_negative.
- **Lampiran:** maksimal 5 file, 10 MB/file, allowlist JPG/JPEG/PNG/PDF/CSV/
  XLSX; nama dinormalisasi; checksum; private; scan; tidak diunduh sebelum
  clean.

### A08 — Storage dan infrastruktur (APPROVED R1, 2026-12-11)

- **Storage:** dev local private (`storage/app/private`), tanpa URL publik.
  Produksi object storage privat; diputuskan sebelum deploy.
- **Scanner:** `scan_status` pending/clean/rejected. Dev stub menandai clean
  setelah validasi MIME/ukuran; produksi wajib ClamAV/ICAP. File pending/
  rejected tidak disajikan. Stub adalah risiko yang dicatat.
- **Mail:** dev Mailpit; produksi SMTP/penyedia mail; test tidak mengirim email
  nyata.
- **Queue:** database (`jobs`, `failed_jobs`); outbox untuk event domain;
  worker `php artisan queue:work`; retry/backoff/dead-letter.
- **Cache/session:** database; tanpa Redis.
- **File:** limit A07; checksum; normalized name; `expires_at`; cleanup job;
  download berizin + audit; recheck izin saat download.

### A10 — Session (APPROVED R1, 2026-12-11)

- **Driver:** database session.
- **TTL:** idle 8 jam, absolute 12 jam; server-side; rotasi saat login dan
  tenant switch.
- **Cookie:** Secure, HttpOnly, SameSite=Lax; tanpa remember me di R1.
- **Throttle:** 5 percobaan/menit per email+IP; lockout 15 menit; pesan generik.
- **Reset password:** broker Laravel; token sekali pakai; expiry 60 menit;
  invalidasi semua session user setelah reset.
- **Invitation:** aksi eksplisit; signed token; expiry 72 jam; set password;
  membership `invited` sampai diterima; audit.
- **Logout:** mencabut session aktif; reset/role change/deactivation mencabut
  semua session user.
- **MFA/step-up:** deferred; sediakan hook kebijakan.
- **Tenant switch:** rotasi session, bersihkan cache izin, jangan bawa data
  tenant lama.

### A12 — Performa (OPEN)

Catat konflik dan jangan memilih diam-diam:

- PRD: availability 99,5%, list p95 ≤2 detik, 50 concurrent, 10.000 employee.
- Arsitektur lama: availability 99,9%, API p95 <500 ms.
- Keduanya target usulan, bukan hasil ukur. Tetapkan satu set sebelum load test.

## Log keputusan

| Tanggal | ID | Keputusan | Oleh |
|---|---|---|---|
| 2026-12-11 | A01 | Web first; R1 fondasi + karyawan + absensi + cuti + approval | Pengguna |
| 2026-12-11 | A02 | Repo `D:\almira-hris-web` | Pengguna |
| 2026-12-11 | A02 | Usulan toolchain T02: Laravel 13/PHP 8.4/MySQL 8.4 LTS/Node 24; compose `almira-hris` terpisah; menunggu persetujuan | Orchestrator |
| 2026-12-11 | A02 | Toolchain check: Node/npm/Git ada; PHP/Composer/MySQL host tidak ada; Docker 29.9.3 + Compose 5.7.0 tersedia | `scripts/setup.ps1` |
| 2026-12-11 | A02 | **APPROVED**: Laravel 13/PHP 8.4/MySQL 8.4 LTS/Node 24; compose `almira-hris`; dev 8081; build image T04 + pull node 24 | Pengguna |
| 2026-12-11 | A03 | **APPROVED R1**: user global + membership; email login unik global; employee link opsional; ULID; role pada membership | Pengguna |
| 2026-12-11 | A04 | **APPROVED R1**: Admin/HR/Manager/Employee (+Auditor); direct reports; satu level; delegasi; self-approval deny | Pengguna |
| 2026-12-11 | A06 | **APPROVED R1**: web clock + manual + CSV; tanpa GPS; koreksi approval; lock bulanan; overnight | Pengguna |
| 2026-12-11 | A07 | **APPROVED R1**: fixed/anniversary/unlimited; unit hari; half-day disiapkan; negative default deny; ledger | Pengguna |
| 2026-12-11 | A08 | **APPROVED R1**: local private storage; scanner status; Mailpit; queue/cache/session database | Pengguna |
| 2026-12-11 | A10 | **APPROVED R1**: database session; idle 8j/absolute 12j; reset 60m; invitation 72m; MFA deferred | Pengguna |
