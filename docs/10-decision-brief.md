# 10 — Decision Brief T03 (A03/A04/A06/A07/A08/A10)

Status: **DISETUJUI 2026-12-11**. Keputusan final dicatat di
`docs/01-decisions.md`; `docs/03-data-dictionary.md` sudah final R1. Dokumen ini
menjadi catatan brief/opsi.

Cara pakai: setujui **bundel rekomendasi** (bagian 7) atau jawab per item.
Jika satu item belum dijawab, item itu tetap OPEN dan task terkait tetap
`blocked`.

---

## A03 — Identity, membership, PK, email

### Pertanyaan

1. Apakah satu user global boleh menjadi anggota beberapa tenant?
2. Apakah email login unik global atau per tenant?
3. Apakah setiap employee wajib punya user/membership?
4. PK memakai ULID, UUID, atau auto-increment?
5. Role ditempel ke user atau membership? Spatie teams mode atau bukan?
6. Apakah employee number unik per tenant (konfirmasi invariant)?

### Opsi dan rekomendasi

| Isu | Opsi | Rekomendasi R1 | Alasan |
|---|---|---|---|
| Model identity | (a) `users` global + `memberships` per tenant + `employee_id` opsional; (b) user per tenant; (c) IdP eksternal saja | **(a)** | Satu login, multi-tenant siap; admin/auditor bisa tanpa employee; employee bisa ada tanpa login sampai diundang |
| Email login | (a) unik global; (b) unik per tenant; (c) global + alias per tenant | **(a) unik global** | Login sederhana, tidak perlu tenant selector; mencegah duplikasi akun. `employee_private.email` tetap bisa beda/opsional |
| Employee ↔ user | (a) opsional; (b) wajib; (c) employee tidak pernah login | **(a) opsional** | HR tetap bisa mencatat karyawan tanpa akun; undangan eksplisit; auditor/admin tanpa employee |
| PK | (a) ULID CHAR(26); (b) UUID CHAR(36); (c) BIGINT | **(a) ULID** | Sortable, tidak mudah ditebak, ramah URL; Laravel `HasUlids` |
| Role | (a) Spatie role ditempel ke `membership`, tanpa teams; (b) Spatie teams `tenant_id`; (c) pivot custom | **(a)** | Membership sudah tenant-scoped; role global didefinisikan sekali; cache per membership; lebih sedikit kompleksitas |
| Employee number | unik per tenant | **konfirmasi** | Invariant existing; tenant lain boleh nomor sama |

### Dampak

- T05: tabel `tenants`, `users`, `memberships`, `roles/permissions` (Spatie),
  `employee_id` nullable + unique `(tenant_id, user_id)`.
- T06: login memakai email global; tenant aktif dari membership; switch tenant
  merotasi session dan membersihkan cache izin.
- T07: Policy menerima user + membership aktif; role dicek pada membership,
  bukan user global.
- T11: employee boleh dibuat tanpa membership; undangan terpisah.
- Audit actor = `membership_id`, bukan `user_id` saja.

---

## A04 — Role matrix, scope atasan, approval, delegasi, self-approval

### Pertanyaan

1. Role final R1 apa saja?
2. Atasan melihat direct report atau seluruh subtree?
3. Satu level approval atau multi-level?
4. Delegasi: fitur, periode, pencabutan?
5. Self-approval selalu ditolak?
6. Field sensitif apa yang disembunyikan dari HR/atasan/employee?

### Rekomendasi R1

**Role:** `Admin`, `HR`, `Manager/Approver`, `Employee`; `Auditor` opsional
read-only audit. Tidak ada role Finance/Payroll di R1.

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
| Lihat audit | ✓ | — | — | — | ✓ |

**Scope atasan:** direct reports untuk R1, memakai
`employment_assignments.manager_employee_id` pada assignment aktif. Org subtree
ditunda; jangan menganggap `job_level.rank` sebagai otorisasi.

**Level approval:** satu level untuk R1. Model `approval_rules`/`approval_steps`
tetap punya `sequence` agar multi-level bisa ditambah tanpa migrasi besar.

**Routing/fallback:** approver = manager aktif employee. Jika manager adalah
pemohon, tidak aktif, atau tidak ada: naik ke HR; jika HR pemohon: Admin; jika
tidak ada approver sah: submit ditolak dengan pesan jelas (tidak ada request
orphan).

**Delegasi:** time-bounded, per fitur (`leave`, `attendance_correction`),
status active/revoked/expired; delegate harus membership aktif dan punya izin;
tidak boleh self-delegation; delegate tidak boleh menyetujui request sendiri.
Satu delegasi aktif per delegator/fitur; delegasi baru mencabut yang lama.

**Self-approval:** selalu ditolak server-side, termasuk jika user memegang
beberapa role. Tidak ada pengecualian R1.

**Field sensitif:**
- Directory umum: nama, employee number, org unit, job, status.
- HR/Admin: field privat (NIK/NPWP terenkripsi, tanggal lahir, alamat,
  emergency contact, email/phone pribadi).
- Manager: subset aman (nama, kontak kerja bila perlu); **bukan** NIK/NPWP/
  alamat/emergency contact.
- Employee: profil sendiri, field aman.
- Salary/compensation: tidak ada di R1; jangan dimodelkan sebagai field yang
  bisa bocor.
- Field masking di DTO/allowlist; bukan `null` placeholder.

### Dampak

- T07: Policy per entity + field allowlist; test allow/deny per role.
- T12: approval step, delegasi, fallback; test self-approval/delegasi expired.
- T14: cuti memakai approver manager; HR fallback.
- T11: field privat dipisah dari DTO directory.

---

## A06 — Absensi, koreksi, period lock, timezone/shift

### Pertanyaan

1. Sumber event: web clock, mesin fingerprint, import CSV, manual HR?
2. Boleh clock dari luar kantor?
3. Siapa yang boleh mengajukan/menyetujui koreksi?
4. Period lock harian/mingguan/bulanan?
5. Shift lintas tengah malam dan timezone?
6. Apakah break event terpisah?

### Rekomendasi R1

- **Sumber:** web clock (karyawan), input manual HR, import CSV. Tanpa
  fingerprint/GPS/biometrik/mobile. Setiap event punya `source`.
- **Clock luar kantor:** diizinkan di R1 (tanpa geo-fence), tetapi IP/user agent
  dicatat; pembatasan lokasi adalah kebijakan tenant lanjutan.
- **Koreksi:** karyawan dapat mengajukan koreksi untuk event sendiri; HR dapat
  membuat koreksi; approval oleh manager direct report (fallback HR); self-
  approval ditolak. Koreksi approved membuat event/record baru; event asli
  immutable.
- **Period lock:** bulanan per tenant (kalender bulan). Setelah lock, koreksi
  ditolak server-side, termasuk POST langsung. HR dapat unlock dengan alasan
  dan audit (opsional; jika tidak, koreksi harus menunggu periode berikutnya).
- **Shift:** dukung lintas tengah malam; `work_date` = tanggal lokal shift
  start, bukan tanggal UTC; simpan waktu UTC, tampilkan timezone tenant.
- **Event type:** `clock_in`/`clock_out`; break dihitung dari
  `shifts.break_minutes`, bukan event break terpisah di R1.
- **Idempotency:** `client_event_id` unik per tenant; import memakai external
  ID; retry tidak menggandakan.

### Dampak

- T13: `shifts`, `schedule_assignments`, `attendance_events`,
  `attendance_corrections`, `period_locks`; test overnight + lock.
- T05: index unik `(tenant_id, client_event_id)`.
- T08/T09: form clock/koreksi dan tampilan status.
- Acceptance: AC-P05-1..8.

---

## A07 — Kebijakan cuti, saldo, approval, lampiran

### Pertanyaan

1. Jenis cuti dan unit (hari/jam)?
2. Fixed/anniversary/unlimited; accrual dan expiry?
3. Half-day?
4. Negative balance?
5. Approval dan reversal setelah approved?
6. Lampiran: jumlah, ukuran, tipe?

### Rekomendasi R1

- **Jenis/unit:** policy-driven; seed `annual`, `sick`, `unpaid`; unit **hari**
  untuk R1. Model `hour` dan `half_day` disiapkan, tetapi UI/aktivasi hanya
  jika policy mengizinkan.
- **Balance type:** fixed (tahun kalender), anniversary (tanggal join),
  unlimited. Accrual default: grant di awal periode + adjustment manual.
  Accrual bulanan bisa lewat `accrual_rule` JSON, tidak default.
- **Expiry:** akhir periode; carry-over default **off**; jika diaktifkan,
  kebijakan harus eksplisit dan ledger mencatat.
- **Half-day:** model `duration_type=half_day` + sesi AM/PM; validasi dan
  ledger disiapkan. Jika UI belum siap, minimal domain/test siap.
- **Negative balance:** default **ditolak**; hanya policy `allow_negative` atau
  adjustment HR berizin dengan alasan dan audit.
- **Ledger:** saldo otoritatif = ledger; `balance_cache` hanya cache; setiap
  mutasi punya `event_key` unik; approve/cancel/reversal tepat sekali.
- **Approval:** satu level (A04); approve final mendebit ledger; reject tidak.
- **Cancel/reversal:** employee boleh cancel sebelum mulai; HR boleh
  cancel/reverse dengan alasan; approved cancellation membuat entri kompensasi,
  bukan edit/hapus debit lama.
- **Overlap:** tidak boleh overlap dengan request aktif (submitted/approved)
  untuk employee yang sama, lintas policy; half-day memakai interval.
- **Eligibility:** employee aktif; syarat masa kerja/join date per policy;
  saldo cukup kecuali unlimited/allow_negative.
- **Lampiran:** maksimal **5 file**, **10 MB/file**, allowlist
  JPG/JPEG/PNG/PDF/CSV/XLSX; nama dinormalisasi; checksum; private; scan status;
  tidak dapat diunduh sebelum clean. Batas final dapat diubah sebagai keputusan
  produk, bukan asumsi.

### Dampak

- T14: `leave_policies`, `leave_accounts`, `leave_requests`, `leave_ledger`;
  transaksi approve + ledger + audit + outbox.
- T05: unique policy version, account period, ledger event key.
- T10: file metadata + scan; download berizin.
- Acceptance: AC-P06-1..7, AC-P07-1..8.

---

## A08 — Storage, scanner, mail, queue/cache/session

### Pertanyaan

1. Storage lokal atau object storage?
2. Scanner nyata atau status stub?
3. Mail dev/production?
4. Queue driver: database atau Redis?
5. Cache/session driver?

### Rekomendasi R1

- **Storage:** dev `local` private (`storage/app/private`), tanpa URL publik.
  Produksi: object storage privat + signed/berizin; diputuskan sebelum deploy.
- **Scanner:** kolom `scan_status` `pending/clean/rejected`. Dev memakai stub
  yang menandai `clean` setelah validasi MIME/ukuran; produksi wajib
  ClamAV/ICAP sebelum file dapat diunduh. File `pending`/`rejected` tidak
  disajikan. Stub adalah risiko yang dicatat, bukan bukti aman produksi.
- **Mail:** dev memakai Mailpit (SMTP lokal); produksi SMTP/penyedia mail;
  jangan mengirim email nyata dari test.
- **Queue:** **database** (`jobs`, `failed_jobs`); outbox untuk event domain;
  worker `php artisan queue:work`; retry/backoff/dead-letter.
- **Cache/session:** **database** (tanpa Redis). Session table MySQL; cache
  table MySQL. Redis tidak wajib dan tidak dipakai di R1.
- **File:** limit A07; checksum; normalized name; expires_at; cleanup job;
  audit download.

### Dampak

- T10: `file_objects`, `audit_events`, `outbox_events`, `idempotency_records`,
  jobs/failed_jobs/sessions/cache.
- Compose: tidak perlu Redis; mailpit opsional.
- T14: lampiran cuti memakai file service.
- Acceptance: AC-P18-1..7, AC-X07, AC-X13, AC-X14.

---

## A10 — Session, reset/invitation, MFA

### Pertanyaan

1. Session idle/absolute TTL?
2. Cookie flags dan remember me?
3. Reset password dan invitation?
4. MFA/step-up?
5. Throttle dan invalidasi session?

### Rekomendasi R1

- **Driver:** database session.
- **TTL:** idle **8 jam**, absolute **12 jam**; enforced server-side; rotasi
  session saat login dan tenant switch.
- **Cookie:** `Secure`, `HttpOnly`, `SameSite=Lax`; tanpa remember me di R1
  (atau remember me ditunda).
- **Throttle:** login 5 percobaan/menit per email+IP; lockout 15 menit; pesan
  generik.
- **Reset password:** broker Laravel, token sekali pakai, expiry 60 menit;
  invalidasi semua session user setelah reset.
- **Invitation:** aksi eksplisit, signed token, expiry 72 jam, set password;
  membership status `invited` sampai diterima; audit.
- **Logout:** mencabut session aktif; password reset/role change/deactivation
  mencabut semua session user.
- **MFA/step-up:** **deferred** di R1; dicatat sebagai risiko. Sediakan hook
  kebijakan agar bisa ditambahkan tanpa mengubah model inti.
- **Tenant switch:** rotasi session, bersihkan cache izin, jangan bawa data
  tenant lama.

### Dampak

- T06: konfigurasi session, middleware, reset/invitation, throttle.
- T05: tabel `sessions`, `password_reset_tokens`, invitation token.
- Acceptance: AC-P01-1..7, AC-X08.

---

## 7. Bundel rekomendasi (disetujui 2026-12-11)

Disetujui seluruhnya pada 2026-12-11; dicatat di `docs/01-decisions.md`:

1. **A03:** user global + membership per tenant; email login unik global;
   employee link opsional; PK ULID; Spatie role pada membership tanpa teams.
2. **A04:** role Admin/HR/Manager/Employee (+Auditor opsional); direct reports;
   satu level approval; delegasi time-bound; self-approval selalu ditolak;
   field sensitif per tabel di atas.
3. **A06:** web clock + manual HR + CSV; tanpa GPS/biometrik; koreksi dengan
   approval; lock bulanan; overnight shift; clock_in/out.
4. **A07:** policy fixed/anniversary/unlimited; unit hari; half-day disiapkan;
   negative balance default ditolak; ledger sumber saldo; lampiran 5×10 MB.
5. **A08:** local private storage dev; scanner status + stub dev; Mailpit;
   queue/cache/session database; tanpa Redis.
6. **A10:** database session; idle 8 jam/absolute 12 jam; rotasi; throttle;
   reset 60 menit; invitation 72 jam; MFA deferred.

`docs/03-data-dictionary.md` sudah difinalkan dan A03/A04/A06/A07/A08/A10
dicatat **APPROVED (R1)** di `docs/01-decisions.md`.

## 8. Catatan konflik/risiko

- Email global unik dapat menolak dua orang berbeda di tenant berbeda yang
  memakai alamat sama; jika ini kebutuhan bisnis, pilih unik per tenant dan
  tambahkan tenant selector/login flow.
- Direct reports saja berarti manager tidak melihat seluruh subtree; jika HR
  membutuhkan subtree, perlu keputusan terpisah dan query scope tambahan.
- Scanner stub dev **bukan** kontrol produksi; file production tidak boleh
  disajikan sebelum scanner nyata.
- `php artisan serve` cukup untuk dev/UAT awal, bukan produksi; FPM/nginx dan
  worker terpisah diputuskan sebelum deploy.
- A12 performance/availability masih OPEN dan tidak menjadi gate R1 sampai
  target disetujui.
