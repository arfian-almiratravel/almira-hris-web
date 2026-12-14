# IMPLEMENTATION PLAN — Almira HRIS

Tanggal baseline: **10 Desember 2026**. Status: **rencana untuk review, bukan implementasi selesai**.

Stack dan design system telah disetujui pengguna. Fase rilis, detail schema, estimasi, penanggung jawab dan keputusan terbuka di bawah belum disetujui. Semua checklist implementasi dimulai kosong; status pilot tidak diwariskan ke Laravel/Flutter.

## 1. Project overview dan objectives

Bangun HRIS independen dengan website Laravel Blade dan aplikasi Flutter Android/iOS, menggunakan satu backend Laravel dan MySQL. Tujuannya adalah pengelolaan karyawan, kehadiran, cuti, persetujuan, payroll dan layanan mandiri yang konsisten lintas kanal, dengan akses data terbatas sesuai pengguna/perusahaan.

### 1.1 Sumber dan urutan otoritas
1. [PRD induk](PRD.md): P01–P20, aturan bisnis, validasi, state machine dan gerbang penerimaan.
2. [PRD Website](PRD-WEBSITE.md): W01–W14; [PRD Mobile](PRD-MOBILE.md): M01–M07.
3. [Keputusan stack](technical/10-approved-stack.md): S01–S08, stack disetujui dan batas transisi.
4. [Design system](DESIGN_SYSTEM.md) dan [spesifikasi UI](UI-SPEC.md): bahasa visual dan adaptasi platform.
5. [BRD](BRD.md), [audit alur](FLOW-DATABASE-AUDIT.md), [gap register](GAPS.md), [traceability](TRACEABILITY.md), [model data](technical/03-data-model.md), [OpenAPI parsial](technical/openapi.yaml).
6. [Pilot README](../almira-hris-codebase/README.md), [cakupan alur pilot](../almira-hris-codebase/docs/FLOW-COVERAGE.csv), [kode pilot](../almira-hris-codebase/app.py), [schema pilot](../almira-hris-codebase/migrations/001.sql), [laporan tes lama](../almira-hris-codebase/docs/TEST-RESULTS.md).

Rancangan PostgreSQL/OIDC historis tidak mengalahkan keputusan Laravel/MySQL. Konflik kebutuhan diselesaikan pada PRD induk kemudian diteruskan ke turunannya. Dokumen ini menentukan urutan pekerjaan, bukan mengesahkan kebijakan HR/payroll baru.

### 1.2 Baseline yang diverifikasi
| Fakta | Bukti dan batas verifikasi |
|---|---|
| Folder pilot berisi Python/SQLite | `app.py`, `migrations/001.sql`, `static/`, `test_app.py`, Dockerfile dan compose tersedia; direktori ini bukan project Laravel/Flutter |
| Schema pilot mempunyai 10 tabel | DDL dijalankan pada SQLite in-memory saat penyusunan; introspeksi tabel berhasil. Tidak membuktikan schema MySQL atau integritas data produksi |
| Cuti/absensi/payroll pilot masih sederhana | Kode memakai cuti hari kalender, saldo contoh, absensi harian dan payroll gaji dasar tanpa potongan; portal employee ditolak oleh handler pilot |
| Tujuh tes pilot pernah lulus | Hasil 8 Desember tercatat pada percakapan dan pelacak; tidak dijalankan ulang dalam pekerjaan dokumentasi ini |
| Pelacak memiliki S01–S08 belum diimplementasikan | Pelacak dibaca saat penyusunan; owner belum ditetapkan. Status sebagian pada F01/F03/F10/F12/F19/F31/F32 adalah cakupan pilot |
| PRD induk, dua turunan, design system tersedia | Dokumen sumber dibaca; bukan bukti UI selesai |
| SQL PostgreSQL lama bukan target MySQL | Ditandai historis pada keputusan stack dan model data |

Pencarian terbatas pada paket analisis dan folder pilot yang diketahui. Tidak menyatakan tidak ada repository lain di komputer. Versi/toolchain PHP, Composer, MySQL, Flutter, Xcode, server deployment, akun store dan data produksi **belum diperiksa**. Tidak ada klaim build, rilis, migration MySQL atau uji perangkat berhasil.

Pembaca schema otomatis gagal mengenali DDL pilot; verifikasi pengganti memakai engine SQLite in-memory. Tidak dilakukan optimasi indeks berbasis beban karena query/beban target belum ada.

### 1.3 Objectives yang dapat diukur
- Semua kebutuhan yang dipilih untuk satu rilis mempunyai task, acceptance scenario, hasil verifikasi dan penerimaan pemilik proses.
- Mutasi cuti/approval melalui web dan mobile menghasilkan state dan jurnal yang sama; replay tidak menggandakan perubahan.
- Matriks izin rilis mempunyai uji allow/deny, termasuk lintas tenant, bukan pemilik data dan payroll self-approval.
- Migration berjalan pada MySQL bersih dan upgrade dataset sintetis; restore diuji sebelum rilis.
- Website mengikuti design system; Flutter menggunakan token visual sepadan dengan adaptasi aksesibilitas platform.
- Android/iOS memiliki bukti build dan uji perangkat sebelum kanal tersebut dinyatakan siap rilis.

## 2. Scope dan out of scope

### 2.1 Scope produk dan paket rilis usulan
| Paket | Lingkup | Pemetaan | Batas |
|---|---|---|---|
| R0 fondasi | Keputusan, repo, schema, autentikasi, tenant, izin, UI kit, audit/queue | P01/P18; S01/S03/S04 | Bukan rilis operasional |
| R1 pilot inti | Organisasi, karyawan, absensi, kebijakan cuti, approval, lampiran, laporan dasar; Flutter profil/absensi/cuti/approval/notifikasi | P02–P08/P18; W02–W06/W13; M01–M05/M07 | Lingkup kebijakan disetujui dahulu; payroll/slip tidak boleh dianggap tersedia |
| R2 payroll dan slip | Kompensasi, kalkulasi tervalidasi, review/finalisasi, publikasi slip, mobile slip, laporan berizin | P12–P14; W09–W10; M06 | Payroll riil diblokir sampai aturan hukum dan contoh hasil disetujui |
| R3 perluasan | Lembur/piket, reimbursement/pinjaman, aset/lifecycle, konten, laporan lanjutan, integrasi | P09–P11/P15–P17/P19–P20 | Tiap modul punya gate sendiri; tidak otomatis satu rilis besar |

Pembagian R1/R2 adalah usulan sequencing, bukan penurunan prioritas P14 atau penghapusan M06. Jika pengguna menghendaki seluruh M01–M07 pada rilis mobile pertama, rilis itu menunggu R2. Sumber penghitungan payroll yang dibutuhkan (misalnya lembur) harus selesai sebelum payroll yang memakainya dirilis, walaupun modul tersebut ditulis pada kelompok perluasan.

### 2.2 Tidak termasuk baseline implementasi awal
- Backend mobile terpisah, microservices, koneksi Flutter langsung ke MySQL atau API generik pembuka tabel.
- Menyalin proprietary source/assets Talenta, mengambil database target, atau menganggap observasi UI sebagai kontrak backend.
- Dark mode, offline mutation/sync, GPS/biometrik, clock device dan SSO/OIDC sampai ada keputusan tambahan.
- Transfer dana otomatis dari finalisasi payroll. Modul pembayaran/rekonsiliasi adalah domain terpisah dengan approval/provider tersendiri.
- Migrasi data produksi, pengiriman undangan/notifikasi eksternal, publikasi store dan deployment produksi sebelum lingkup serta otorisasi tindakan disepakati.
- Klaim kesetaraan seluruh Talenta atau semua 37 flow selesai hanya karena menu tersedia.

## 3. Technical stack dan architecture

### 3.1 Keputusan tetap dan pilihan yang belum final
| Bagian | Keputusan disetujui | Belum final |
|---|---|---|
| Backend/web | Laravel + Blade, modular monolith | Versi PHP/Laravel, starter auth, library CSS/JS |
| Database | MySQL/InnoDB, Laravel migrations | Versi, identifier, collation, timezone/session settings, hosting |
| Mobile | Flutter Android/iOS | Versi SDK, state management, networking, minimum OS |
| Auth | Session web; Sanctum device tokens mobile | TTL, reset/invitation, MFA/step-up implementation, kebijakan perangkat |
| Authorization | Spatie Permission + Laravel Policies | Teams vs membership mapping, namespace guard, role matrix final |
| Async | Laravel Queue, service domain bersama | Queue/cache/session driver, scheduler topology, retry budget |
| Visual | DESIGN_SYSTEM, Inter, light mode | Paket ikon/chart, aset font dan lisensi, implementasi komponen |
| Delivery | HTTPS, storage privat | Infrastruktur, mail/push provider, CI vendor, signing/store accounts |

```mermaid
flowchart TD
  W[Browser: Blade] --> SW[Session + CSRF]
  M[Flutter Android / iOS] --> API[HTTPS API /api/v1 + Sanctum]
  SW --> AUTH[Membership + tenant + Spatie + Policies]
  API --> AUTH
  AUTH --> APP[Shared application services]
  APP --> DB[(MySQL/InnoDB)]
  APP --> OBJ[Private file storage]
  APP --> OUT[Transactional outbox]
  OUT --> Q[Laravel Queue workers]
  Q --> DB
  Q --> N[Notification/report adapters]
  APP --> AUD[Audit and redacted telemetry]
```

Controller tipis; validasi request, Policies dan resource field allowlist di boundary, transaksi dan invariants di application service. Blade tidak perlu HTTP request ke API sendiri. Tidak ada perhitungan saldo/gaji otoritatif di klien. Worker memulihkan dan memeriksa scope, lalu membersihkannya setelah job; permission cache tidak boleh bocor antar tenant.

Modul: Identity/Access, Organization, Employee, Attendance, Leave, Approval, Payroll, Documents, Reports, Notifications/Audit. Pemisahan modul berupa namespace/folder internal, bukan service independen. Outbox diperlukan saat perubahan domain dan pengiriman event harus konsisten; job dispatch biasa tidak diasumsikan atomik dengan commit data.

## 4. Database schema dan data flow

### 4.1 Schema aktual versus schema rencana
Pilot memakai `tenants`, `users`, `sessions`, `employees`, `leaves`, `ledger`, `attendance`, `payroll`, `payroll_items`, `audit`. `employees` mencampur organisasi teks, salary integer dan saldo; users mempunyai satu tenant/role. Struktur ini bukan schema akhir yang harus disalin mentah.

Tabel berikut adalah **model logis usulan**, bukan migration siap jalan atau bukti database sudah ada. Nama/tipe/nullable final disahkan pada T03 sebelum T05. Tidak menulis DDL MySQL dalam dokumen ini.

| Kelompok / tabel usulan | Field/relasi inti | Constraint dan indeks kandidat | Keputusan / verifikasi |
|---|---|---|---|
| `tenants`, `users`, `memberships` | Tenant timezone/status; user identity/password hash; membership user–tenant/status | Unique membership `(tenant_id,user_id)`; FK user/tenant; indeks status sesuai query | Identitas global vs tenant email; identifier dan uniqueness email A03 |
| Session, Sanctum dan tabel Spatie | Session user; hashed device token; roles/permissions serta pivots sesuai paket | Ikuti migration paket kompatibel; scope role tenant dan cache; tidak menduplikasi permission model | Jangan memaksakan nama tabel/pivot sebelum versi dan teams mode dipilih |
| `org_units`, reference catalogs | Parent/unit type/code; branch/job/grade/status | Unique `(tenant_id,code)`; parent satu tenant, tidak siklus | Jenis master wajib dan riwayat efektif A04 |
| `employees`, `employee_private`, `assignments` | Employee number/status; private fields; org/job/manager/effective range; link membership bila ada | Unique `(tenant_id,employee_number)`; FK scoped; satu relasi employee per membership sesuai kebijakan | Akun tidak otomatis karyawan; data sensitif terpisah; overlap assignment diserialisasi |
| `compensations`, component/rule versions | Employee, amount/currency, start/end, policy snapshot | Indeks `(tenant_id,employee_id,effective_from)`; range tidak overlap | Decimal precision/scale, rounding dan mata uang A05; bukan float |
| `shifts`, `schedule_assignments`, `attendance_events`, `attendance_corrections`, `period_locks` | Shift version; occurred/received UTC, work date/timezone; client event ID; correction source | Unique `(tenant_id,client_event_id)`; indeks employee/work date; correction tidak menimpa event | Metode absensi dan offline A06; shift tengah malam diuji |
| `leave_policies`, `leave_accounts`, `leave_requests`, `leave_ledger` | Policy version/unit; employee account; date/quantity/status/version; delta/source/reversal | Account/request/ledger owner konsisten via FK scoped; unique source event; indeks employee/status/date | Saldo = opening entry + ledger; hari kerja/half-day/accrual A07 |
| `approval_rules`, `approval_steps`, `approval_decisions`, `delegations` | Versioned routing snapshot, approver membership, sequence, decision | Satu keputusan per step; concurrent compare-and-update; tenant/assignment active | Jenis pemohon, self-approval, delegasi A04 |
| `payroll_runs`, `payroll_items`, `payroll_components`, `payslip_publications` | Period, creator/reviewer, status, input/rule snapshot; employee totals; published file | Employee unik per run; normal run business key; final records immutable; separate publish lifecycle | Period/pay group dan aturan legal A05; adjustment run bukan overwrite |
| `file_objects`, `report_jobs`, `notifications` | Owner/tenant, storage key/checksum/type/scan status/expiry; requester/filter scope; read status | Private key bukan public URL; indeks tenant/owner/status; access recheck | Retention, scanner/provider A08; payload notifikasi minimal |
| `audit_events`, `outbox_events`, `idempotency_records` | Actor/action/outcome/correlation; event ID/lease/retry; key/operation/hash/result reference | Event unique; idempotency `(tenant_id,actor_id,operation,key)`; indeks waktu dan job status | Audit tidak memuat token/raw PII; redacted failed-attempt audit di luar rollback domain |

Semua PK/FK harus memakai tipe/collation yang kompatibel. Rekomendasi: satu PK surrogate yang didukung Eloquent serta unique `(tenant_id,id)` untuk FK komposit, bukan menganggap Eloquent mendukung composite primary key secara native. Keputusan identifier masih A03. Tabel framework global tidak diberi tenant_id secara buta; aksesnya dibatasi melalui user/membership dan konfigurasi paket.

MySQL tidak memakai forced RLS, `SET LOCAL`, exclusion constraint PostgreSQL atau tipe khusus PostgreSQL. Scope query + Policies + FK scoped + uji negatif wajib. Range overlap, approval dan saldo memerlukan transaksi/locking yang dirancang untuk isolation level terpilih. Semua pembacaan state setelah mutasi memakai sumber konsisten; read replicas tidak diasumsikan tersedia.

Indeks di atas kandidat, bukan hasil tuning. T03/T24 mencatat query nyata, EXPLAIN, dataset dan hasil sebelum menambah/menghapus indeks. Retention dan cascade delete tidak boleh diputuskan dari template migration saja.

```mermaid
erDiagram
  TENANT ||--o{ MEMBERSHIP : contains
  USER ||--o{ MEMBERSHIP : joins
  MEMBERSHIP ||--o| EMPLOYEE : optional_mapping
  TENANT ||--o{ ORG_UNIT : structures
  EMPLOYEE ||--o{ ASSIGNMENT : history
  ORG_UNIT ||--o{ ASSIGNMENT : assigned
  EMPLOYEE ||--o{ ATTENDANCE_EVENT : records
  EMPLOYEE ||--o{ LEAVE_ACCOUNT : owns
  LEAVE_POLICY ||--o{ LEAVE_ACCOUNT : governs
  LEAVE_ACCOUNT ||--o{ LEAVE_REQUEST : funds
  LEAVE_REQUEST ||--o{ APPROVAL_STEP : reviewed
  LEAVE_ACCOUNT ||--o{ LEAVE_LEDGER : balances
  LEAVE_REQUEST ||--o{ LEAVE_LEDGER : source
  EMPLOYEE ||--o{ COMPENSATION : effective_dated
  PAYROLL_RUN ||--o{ PAYROLL_ITEM : contains
  EMPLOYEE ||--o{ PAYROLL_ITEM : receives
  PAYROLL_ITEM ||--o{ PAYROLL_COMPONENT : itemizes
  PAYROLL_ITEM ||--o{ PAYSLIP_PUBLICATION : publishes
```

ERD konseptual, tidak menunjukkan seluruh FK/pivot. Relasi membership–employee menunggu A03; diagram bukan schema final.

### 4.2 Data flow transaksi lintas kanal
```mermaid
sequenceDiagram
  participant C as Blade atau Flutter
  participant L as Laravel
  participant D as MySQL
  participant Q as Worker
  C->>L: Command + credentials + version/idempotency key
  L->>L: Verify identity, tenant, permission, policy, fields
  L->>D: Begin transaction; lock resource/account
  L->>D: Validate current state; mutate domain + ledger + audit + outbox
  L->>D: Commit
  L-->>C: Canonical result / reference
  Q->>D: Read committed outbox with verified tenant scope
  Q->>Q: Deliver idempotently; record retry/result
  C->>L: Read latest scoped status
```

Jika rollback: tidak ada saldo/status/event sukses parsial. Audit penolakan dicatat melalui jalur aman terpisah. Jika respons hilang setelah commit: retry memakai key dan hash yang sama, membaca hasil sebelumnya. Payload berbeda dengan key sama ditolak. Approve/cancel cuti menulis debit/reversal tepat sekali. Payroll memvalidasi snapshot → calculate → review oleh pihak berbeda → finalize; publish slip terpisah dan bukan pembayaran bank.

### 4.3 Rencana migration
1. Sahkan kamus data, tenancy/Spatie mapping, tipe dan constraint.
2. Buat migration Laravel berurutan: identitas → organisasi/karyawan → operasional → payroll → ekstensi.
3. Jalankan pada MySQL kosong dan upgrade dataset sintetis; uji FK, unique, rollback transaksi dan immutability.
4. Data pilot hanya dipindahkan jika kebutuhan disetujui; contoh saldo 12 dan gaji pilot bukan kebijakan produksi. Password/session pilot tidak disalin sebagai mekanisme login baru.
5. Migrasi riil: approved extract → mapping/preview → error rows → commit batch → rekonsiliasi count/saldo/payroll → persetujuan cutover. Tidak mengimpor bukti screenshot sebagai seed.
6. Gunakan expand/backfill/contract untuk perubahan kompatibilitas; rollback aplikasi hanya terhadap schema kompatibel. Restore dari backup diuji, bukan menjalankan down migration destruktif pada data riil.

## 5. Implementation phases

| Fase | Prioritas eksekusi | Tujuan / exit gate | Task |
|---|---|---|---|
| PH0 keputusan | P0 | Lingkup, dependensi eksternal dan desain data memiliki keputusan tercatat | T01–T03 |
| PH1 fondasi | P0 | Laravel/MySQL, akses, API baseline, UI kit dan async dapat diverifikasi | T04–T10 |
| PH2 HR inti | P0 | Data karyawan dan transaksi cuti/absensi berfungsi end-to-end pada web | T11–T15 |
| PH3 payroll | P0 setelah fondasi | Aturan disetujui, hasil cocok fixture, reviewer terpisah dan slip berizin | T16–T18 |
| PH4 mobile | P0 untuk rilis mobile | Flutter memakai API yang sama, token aman dan hasil setara | T19–T22 |
| PH5 kesiapan rilis | P0 | Migrasi, performa, keamanan, restore, build dan UAT diterima | T23–T27 |
| PH6 perluasan | P1/P2 sesuai PRD | Modul tambahan selesai per gate, bukan janji parity otomatis | T28–T37 |

P0 di tabel ini adalah prioritas dependensi implementasi, bukan penggantian prioritas bisnis PRD. PH4 fondasi/tema dapat berjalan setelah kontrak dasar siap, tanpa menunggu seluruh payroll. M06 menunggu T18. PH5 dipersiapkan sejak PH1, tetapi gate rilis membutuhkan hasil modul yang termasuk lingkup rilis. Tidak ada estimasi kalender karena kapasitas tim belum diketahui.

## 6. Task breakdown dengan checklist

Format: **ID — deliverable**; `Dep` adalah dependensi keras task; keputusan Axx dapat memblokir task walau dependensi kode selesai. Semua task berikut **belum diverifikasi pada stack baru**. Checklist dicentang hanya setelah bukti tercatat. Owner individual dan due date ditetapkan di T01; peran peninjau: product/HR, payroll/finance, engineering, QA/operations.

### PH0 — keputusan dan persiapan
- [ ] **T01 — Sahkan scope dan matriks penerimaan rilis.** Dep: tidak ada. Petakan seluruh P01–P20/W01–W14/M01–M07 dan F01–F37 ke rilis, deferred atau keputusan terbuka; isi owner dan acceptance reviewer setiap task. Bukti: scope register tanpa kebutuhan tak terpetakan, keputusan A01 dan daftar pengecualian disetujui.
- [ ] **T02 — Verifikasi toolchain dan delivery feasibility.** Dep: T01. Inventaris PHP/Composer/MySQL/Node/Flutter/Xcode, versi paket kompatibel, akses repo/CI, signing/store dan provider yang dibutuhkan; catat available/missing, bukan asumsi. Bukti: matriks kompatibilitas dan keputusan A02/A08/A09; missing item memiliki pemilik, tidak dianggap lulus.
- [ ] **T03 — Sahkan data dictionary dan kontrak invariants.** Dep: T01. Tentukan PK/FK, nullable, uniqueness, sensitivitas, tenant scope, role mapping, tipe uang/waktu, state transition dan migration map dari pilot. Bukti: ERD + dictionary + invariant matrix ditinjau; A03/A04 diputuskan, kebijakan A05/A06/A07 yang belum selesai diblokir per modul.

### PH1 — fondasi Laravel dan frontend
- [ ] **T04 — Inisialisasi project Laravel/Blade dan pipeline dasar.** Dep: T02. Buat root yang disetujui tanpa menimpa pilot; lock dependencies, `.env.example` tanpa secret, formatter/static analysis/build dan CI. Bukti: install dari lockfile serta build aset berhasil pada lingkungan bersih, health non-sensitif merespons.
- [ ] **T05 — Migration fondasi MySQL dan fixture sintetis.** Dep: T03,T04. Buat identitas/membership, paket auth/permissions dan model awal; seed minimal dua tenant dengan role/employee berbeda tanpa akun nyata. Bukti: fresh migration + upgrade rehearsal lulus, FK/unique menolak referensi salah, tidak ada seed password produksi.
- [ ] **T06 — Session web dan lifecycle Sanctum.** Dep: T05. Login/logout, reset/invitation yang disepakati, token per perangkat, expiry, revokasi dan akun nonaktif; aktifkan throttle dan CSRF web. Bukti: valid/invalid login, expired/revoked token, session rotation, logout satu perangkat dan nonaktif akun memiliki hasil teruji; A10 disahkan.
- [ ] **T07 — Spatie/Policies dan scope tenancy.** Dep: T06. Implementasi permission matrix dan ownership/manager/tenant rules, tenant-scoped query dan cache reset pada web/API/job. Bukti: tiap aksi rilis memiliki allow/deny; tenant lain dan self-approval tetap ditolak walau role gabungan; raw query/download diuji.
- [ ] **T08 — Kontrak API v1 dan standar error.** Dep: T03,T07. Lengkapi auth/me/employee-self/attendance/leave/approval/payslip/notification contract sesuai scope, pagination, field allowlist, conflict/version dan idempotency. Bukti: OpenAPI lint valid; request/response contract tests; endpoint belum dibangun ditandai planned, bukan available.
- [ ] **T09 — Blade design tokens dan komponen reusable.** Dep: T04. Implementasikan DESIGN_SYSTEM pada CSS variables, Inter berlisensi, button/input/card/badge/table/dialog/navigation serta loading/empty/error/disabled. Bukti: halaman katalog komponen dan halaman contoh responsif; checklist warna, typography, focus, contrast dan reduced motion ditinjau, tanpa klaim dark mode.
- [ ] **T10 — Audit, file privat, queue dan outbox baseline.** Dep: T05,T07. Implementasikan metadata audit sukses/gagal teredaksi, job state/retry, after-commit/outbox delivery, storage privat dan pipeline scan yang dipilih. Bukti: rollback tidak mengirim event sukses; replay tidak menduplikasi efek; job tenant A tidak memakai konteks B; file belum lolos scan/berizin tidak dapat diunduh. Memerlukan A08.

### PH2 — organisasi, karyawan, kehadiran dan cuti
- [ ] **T11 — Master organisasi dan employee lifecycle dasar.** Dep: T05,T07,T09,T10. Master branch/org/job/grade, employee list/detail/create wizard, update/archive sesuai scope, assignment history dan explicit invitation. Bukti: duplicate employee number ditolak dalam tenant, field sensitif tersaring, mutasi effective-dated tidak mengubah sejarah; W02/W03 dan profil M02 mempunyai endpoint berizin.
- [ ] **T12 — Approval engine versi awal.** Dep: T07,T10,T11. Konfigurasi routing/step/delegasi sesuai A04, snapshot assignment dan keputusan dengan version check. Bukti: approver nonaktif, bukan assignment, self-approval dan keputusan serentak ditolak sesuai matrix; hanya satu transisi sah tercatat.
- [ ] **T13 — Shift, attendance dan period lock.** Dep: T08,T11,T12. Implementasi event/riwayat/koreksi, schedule efektif dan lock periode berdasarkan A06. Bukti: duplicate client event ID hanya satu event, shift lewat tengah malam konsisten, koreksi periode locked ditolak, waktu server/client ditangani sesuai keputusan; W04/M03 diverifikasi.
- [ ] **T14 — Kebijakan cuti, ledger dan request.** Dep: T08,T10,T11,T12. Implementasi account/policy version, accrual/expiry sesuai A07, draft/submit/approve/reject/cancel/reversal dan lampiran. Bukti: fixture hari kerja/half-day yang disetujui cocok, saldo kurang rollback, approve/cancel berulang tidak menggandakan delta, overlap ditolak sesuai kebijakan; W05/W06/M04/M05 terpetakan.
- [ ] **T15 — Laporan inti dan notifikasi berizin.** Dep: T10,T13,T14. Tampilkan daftar absensi/jurnal cuti dan job status; notifikasi in-app, push hanya jika provider disetujui. Bukti: list/export sesuai scope, permission dicabut sebelum job/download menyebabkan penolakan; link notifikasi memeriksa izin lagi; W13/M07 terpenuhi sesuai scope.

### PH3 — payroll dan slip
- [ ] **T16 — Kompensasi dan rule fixtures payroll.** Dep: T11,T12. Implementasi effective compensation/component definitions dan aturan yang disahkan A05; siapkan hasil pembanding untuk join/resign, unpaid leave, THR, tarif berubah dan rounding. Bukti: setiap aturan ada versi/tanggal efektif/sumber/persetujuan payroll; overlap compensation ditolak. Tanpa A05 hanya simulasi sintetis.
- [ ] **T17 — Payroll calculation, review dan finalization.** Dep: T10,T13,T14,T16. Snapshot input/rules, calculate/retry, review/finalize dan adjustment run. Bukti: totals cocok semua fixtures disetujui, replay tidak menggandakan item, preparer bukan reviewer, perubahan final ditolak pada jalur API/job/DB yang diizinkan. Jika memakai lembur/pinjaman/komponen lanjutan, T28/T29 terkait menjadi dependensi tambahan sebelum rilis.
- [ ] **T18 — Publikasi slip dan laporan payroll.** Dep: T08,T10,T17. Publikasi terpisah dari finalisasi; resource/download sendiri dan laporan field-scoped. Bukti: unpublished/tenant lain/employee lain ditolak; revoke akses berlaku pada download; publikasi ulang/koreksi terlacak; W10/M06 siap diintegrasikan. Tidak ada transfer bank otomatis.

### PH4 — Flutter dan integrasi
- [ ] **T19 — Fondasi Flutter dan tema lintas platform.** Dep: T02,T08,T09. Setup environment konfigurasi, ThemeData/token, routing, networking dan secure storage; tetapkan paket via A02/A09. Bukti: formatter/analyzer/widget smoke lulus, tema Inter/light mode, text scaling, safe area dan target sentuh minimal 48 logical pixels diverifikasi.
- [ ] **T20 — Login dan profil mobile.** Dep: T06,T07,T11,T19. Implementasi M01/M02, expired/revoked handling, logout dan invalidasi cache tenant. Bukti: login/profil/logout berhasil di Android/iOS test environment; logout offline tidak mengklaim server revocation; data akun sebelumnya tidak tampil setelah ganti akun.
- [ ] **T21 — Absensi, cuti, approval dan notifikasi mobile.** Dep: T13,T14,T15,T20. Implementasi M03–M05/M07 dengan error/network state dan idempotent retry. Bukti: submit mobile → approve web → status/saldo mobile cocok; arah sebaliknya cocok; timeout sesudah commit tidak menghasilkan duplikat; akses di luar assignment ditolak.
- [ ] **T22 — Slip gaji mobile.** Dep: T18,T20. Implementasi M06 untuk published-only self payslips, private download dan kebijakan cache disetujui. Bukti: cross-account, expired link dan permission revoked ditolak; file sensitif tidak tertinggal melampaui kebijakan A08.

### PH5 — operasional dan rilis
- [ ] **T23 — Preview/import dan rekonsiliasi migrasi.** Dep: T11,T14. Buat template mapping, preview/error rows dan commit idempotent untuk scope disetujui A11. Bukti: dataset sintetis menghasilkan counts/saldo tepat dan replay aman; migrasi payroll menunggu T17/T18. Data riil hanya setelah approval dan backup, dengan rekonsiliasi pemilik data.
- [ ] **T24 — Verifikasi keamanan dan performa release candidate.** Dep: T15,T21. Jalankan matrix keamanan bagian 11 dan load test dengan angka A12; periksa EXPLAIN query utama dan N+1. Bukti: laporan environment/dataset/p95/error rate, isu prioritas tinggi ditutup dan retest. Release payroll menambah T18/T22 sebagai dependensi.
- [ ] **T25 — Deployment staging, backup/restore dan rollback drill.** Dep: T02,T04,T10. Build immutable/reproducible, migration terkontrol, worker/scheduler health, private storage, observability dan restore ke lingkungan terisolasi. Bukti: hasil restore counts/ledger/files cocok, waktu recovery diukur terhadap A12; smoke task modul rilis lulus setelah deploy. Bukan bukti produksi live.
- [ ] **T26 — Build/signing dan distribusi uji Android/iOS.** Dep: T02,T21,T25. Build release sesuai A09, signing aman, install pada perangkat terpilih dan verifikasi base URL staging. Bukti: kedua artefak dan hasil uji perangkat tercatat; jika scope mencakup M06 wajib T22. Simulator/debug build saja bukan selesai distribusi.
- [ ] **T27 — UAT, go/no-go dan handover rilis.** Dep: T23,T24,T25,T26. Jalankan skenario pengguna dan seluruh acceptance rilis; catat approval HR/finance/operations, pengecualian, rollback owner, panduan pengguna dan dukungan. Bukti: acceptance matrix semua pass atau deferred disahkan, keputusan rilis tercatat. Publikasi/store/produksi merupakan tindakan terpisah yang memerlukan otorisasi; tidak dilakukan oleh dokumen ini.

### PH6 — modul perluasan bertahap
Setiap task ini memerlukan scope rinci, file/model/endpoint mapping dan fixtures disahkan sebelum coding; mengikuti testing/security/DoD yang sama. Bukan sekadar penambahan menu.
- [ ] **T28 — Lembur dan piket.** Dep: T12,T13,T16. Policy/request/assignment/activity/approval dan kompensasi versioned. Bukti: durasi/break/konflik/batas teruji; approved source hanya dikonsumsi satu kali payroll. P09, F13–F14.
- [ ] **T29 — Reimbursement dan pinjaman.** Dep: T10,T11,T12,T16. Claim/receipt/benefit ledger, loan agreement/installment/repayment serta payroll linkage. Bukti: approved ≠ paid, cicilan tidak dobel, limit dan outstanding direkonsiliasi. P10–P11, F16–F17.
- [ ] **T30 — Manpower, onboarding, offboarding dan teguran.** Dep: T10,T11,T12. Plan/requisition/form/task/clearance dan riwayat disiplin. Bukti: ownership task jelas; offboarding mencabut sesi/token, asset/payroll dependency ditandai dan diuji bila digunakan. P16, F05–F08; integrasi aset menunggu T31 dan final pay menunggu T17.
- [ ] **T31 — Manajemen aset.** Dep: T10,T11. Register/category/assignment/return/retire. Bukti: concurrent assignment satu aset ditolak, histori terjaga, lampiran berizin dan validasi P15 terpenuhi. F28.
- [ ] **T32 — Kalender, proyek, timesheet dan konten.** Dep: T10,T11,T12,T14. Event, project/task/timesheet, form versi, template/sign/archive, announcement audience. Bukti: perubahan versi tidak mengubah jawaban lama, audiens tepat, timesheet approval terlacak; tanda tangan provider menunggu persetujuan kontrak. P17, F15/F25–F27/F29.
- [ ] **T33 — Report builder dan scheduled export.** Dep: T10,T15,T18. Field catalog, filter/order, job schedule/timezone, XLSX/CSV dan private download. Bukti: field terlarang tidak masuk export, jadwal memakai timezone tenant, invalid/expired/revoked access ditolak. P19, F31.
- [ ] **T34 — Integrasi dan aplikasi eksternal.** Dep: T08,T10,T12. Pilih konektor disetujui, dokumentasikan kontrak, secret refs, mappings, cursor, dedup dan reconciliation. Bukti: sandbox sync/retry/revocation teruji; recruitment/LMS/performance/benefit tanpa kontrak tetap blocked, bukan mocked-success. P20, F34–F35.
- [ ] **T35 — Cost center, GL dan salary planning.** Dep: T12,T16,T17. Effective allocation/mapping/bands/plans dan approved compensation changes. Bukti: alokasi total 100%, versi dipertahankan, approved plan mengubah kompensasi hanya pada effective date. P13, F23–F24.
- [ ] **T36 — Pembayaran dan rekonsiliasi payroll.** Dep: T17,T18. Desain payment batch/reference/status terpisah; provider dan otorisasi pembayaran disetujui dahulu. Bukti: uji sandbox status/dedup/reconciliation, finalize tidak men-trigger transfer otomatis. F21; perlu perluasan eksplisit PRD sebelum implementasi pembayaran.
- [ ] **T37 — Lengkapi traceability dan penerimaan 37 flow.** Dep: T27,T28,T29,T30,T31,T32,T33,T34,T35,T36. Cocokkan F01–F37 ke implementasi, bukti dan pengecualian. Bukti: tidak ada status selesai tanpa evidence; flow unknown/external tetap ditandai. Ini gate kelengkapan luas, bukan penghalang rilis parsial yang scope-nya telah disetujui.

## 7. Task dependencies dan tracking

### 7.1 Jalur utama
```mermaid
flowchart LR
  T01 --> T02
  T01 --> T03
  T02 --> T04
  T03 --> T05
  T04 --> T05
  T05 --> T06 --> T07
  T07 --> T08
  T04 --> T09
  T07 --> T10
  T10 --> T11 --> T12
  T12 --> T13
  T12 --> T14
  T13 --> T15
  T14 --> T15
  T12 --> T16 --> T17 --> T18
  T08 --> T19 --> T20
  T15 --> T21
  T20 --> T21
  T18 --> T22
  T20 --> T22
  T21 --> T24
  T21 --> T26
  T25 --> T26
  T23 --> T27
  T24 --> T27
  T26 --> T27
```
Diagram ringkas; daftar `Dep` dan syarat rilis pada setiap task adalah sumber dependensi lengkap. Pekerjaan tema/komponen dapat paralel dengan schema/auth setelah kontrak disepakati. Payroll dapat dikerjakan setelah kebijakan disahkan; mobile shell tidak harus menunggu payroll. UI tidak boleh menganggap kontrak contoh sebagai endpoint sudah tersedia.

### 7.2 Pemetaan pelacak existing
| Pelacak | Task detail baru |
|---|---|
| S01 | T02/T04/T05/T09 |
| S02 | T03/T11/T13/T14/T16/T17 |
| S03 | T06/T20 |
| S04 | T07/T12/T24 |
| S05 | T08 dan contract verification setiap modul |
| S06 | T19–T22 |
| S07 | T26 |
| S08 | T21/T24/T25/T27 |
| Q01 | Bukti pilot historis, bukan kelulusan task Laravel |
| Q02–Q06 | T09/T19/T24–T27 sesuai scope |
| F01–F04 | T06/T07/T11 |
| F05–F08 | T30 |
| F09–F12 | T13/T14 |
| F13–F14 | T28 |
| F15 | T32 |
| F16–F17 | T29 |
| F18–F20/F22 | T16–T18 |
| F21 | T36 |
| F23–F24 | T35 |
| F25–F27/F29 | T32 |
| F28 | T31 |
| F30 | T10/T14 |
| F31 | T15/T18/T33 |
| F32 | T10/T15 |
| F33 | T12 |
| F34–F35 | T34 |
| F36–F37 | T23/T25 |

Task Txx adalah rincian rencana pada dokumen ini, belum otomatis menjadi baris pelacak baru. Pelacak existing tetap sumber status pelaksanaan; tautkan ID Txx pada pembaruan berikutnya agar tidak membuat progres ganda. Status workflow yang disarankan: planned → ready → in progress → in review → verified → accepted; blocked memuat keputusan/dependensi dan pemilik. Evidence minimal: commit/build reference, environment, tanggal, skenario, hasil, reviewer. Checkbox dokumentasi tidak menggantikan bukti runtime.

## 8. Files to create or modify

### 8.1 Dokumen yang sudah ada
| File | Tindakan rencana | Task |
|---|---|---|
| `PRD.md`, `PRD-WEBSITE.md`, `PRD-MOBILE.md` | Update keputusan Axx, scope rilis dan acceptance yang disahkan | T01/T27 |
| `technical/03-data-model.md` | Tambahkan schema MySQL final dan pisahkan appendix historis | T03/T05 |
| `technical/openapi.yaml` | Lengkapi kontrak dan status planned/implemented; sinkronkan field/path | T08 dan task modul |
| `technical/05-security.md`, `technical/06-deploy-runbook.md` | Selaraskan implementasi nyata, hapus ambiguitas instruksi historis dari runbook aktif | T07/T25 |
| `technical/07-quality-acceptance.md`, `TRACEABILITY.md`, `GAPS.md` | Tambah matriks dan hasil, bukan menghapus gap belum selesai | T24/T27/T37 |
| `UI-SPEC.md`, `DESIGN_SYSTEM.md` | UI-SPEC memuat pemetaan komponen; design system sumber dijaga, perubahan visual perlu review | T09/T19 |
| `README.md`, `IMPLEMENTATION_PLAN.md` | Indeks, status, keputusan, link bukti dan urutan terkini | Setiap gate |
| `SHA256SUMS.txt`, ZIP lama, laporan validasi lama | Buat snapshot/manifest rilis dokumentasi baru bila dipaketkan; jangan mengklaim checksum lama memvalidasi revisi baru | Dokumentasi rilis |

### 8.2 Struktur kode yang diusulkan, belum ada
Root baru **usulan** `almira-hris/` berisi `backend/` dan `mobile/`; lokasi/repo/monorepo final A02. Path di bawah relatif terhadap root usulan, bukan file lokal yang telah dibuat. Jika repo terpisah dipilih, pertahankan kepemilikan backend tunggal dan contract versioning yang sama.

| Files/directories proposed | Tujuan | Task |
|---|---|---|
| `backend/composer.json`, `composer.lock`, `package.json`, lockfile JS, `.env.example`, CI config sesuai vendor | Dependensi terkunci, konfigurasi tanpa secret, pipeline | T04 |
| `backend/routes/web.php`, `routes/api.php`, bootstrap route/middleware sesuai versi Laravel | Session routes, API v1 dan middleware | T06–T08 |
| `backend/app/Models/`, `database/migrations/`, `database/factories/`, `database/seeders/` | Model/schema dan data sintetis | T05, semua modul |
| `backend/app/Http/Middleware/ResolveTenant.php`, `app/Policies/`, `config/permission.php`, `config/sanctum.php` | Tenant context, izin dan auth configuration | T06/T07 |
| `backend/app/Http/Requests/`, `app/Http/Resources/`, `app/Http/Controllers/Web/`, `app/Http/Controllers/Api/V1/` | Validasi, safe response, adapter web/API | T08/T11–T18 |
| `backend/app/Domain/{Employee,Attendance,Leave,Approval,Payroll}/Actions/` | Shared commands/transaksi; nama namespace final saat scaffold | T11–T18 |
| `backend/app/Jobs/`, `app/Notifications/`, `app/Services/Audit/`, `app/Services/Files/` | Outbox/retry, audit dan file privat | T10/T15 |
| `backend/resources/css/tokens.css`, `resources/css/app.css`, `resources/views/components/`, `resources/views/layouts/` | Design tokens dan Blade UI kit | T09 |
| `backend/resources/views/{employees,organization,attendance,leave,approvals,payroll,reports}/` | Layar domain dan state UI | T11–T18 |
| `backend/tests/Unit/`, `tests/Feature/`, `tests/Integration/`, contract fixtures | Unit, auth/domain, MySQL concurrency dan API verification | Tiap modul/T24 |
| `mobile/pubspec.yaml`, `pubspec.lock`, `lib/main.dart`, `lib/app/`, `lib/core/{theme,network,storage}/` | Bootstrap Flutter, theme, networking dan secure storage | T19 |
| `mobile/lib/features/{auth,profile,attendance,leave,approvals,payslips,notifications}/` | Feature UI dan API adapters, bukan duplikasi rule engine | T20–T22 |
| `mobile/test/`, `mobile/integration_test/`, `android/`, `ios/` | Widget/integration test dan platform build configuration | T19/T26 |
| `docs/decisions/`, `docs/acceptance/`, `docs/runbooks/`, deployment config sesuai pilihan | ADR, bukti UAT, restore/rollback dan operasional | T01–T03/T25–T27 |

Ekstensi PH6 menambah domain/model/migration/request/policy/resource/Blade/test per modul pada pola yang sama. Daftar file rinci wajib dibuat sebelum mulai modul tersebut. Folder pilot `../almira-hris-codebase` tidak ditimpa atau dihapus; source, SQL dan tesnya dipakai sebagai referensi perilaku dengan batas yang tercatat.

## 9. Acceptance criteria

| Gate | Kriteria terukur | Bukti wajib |
|---|---|---|
| AC01 fondasi | Install dari lockfile, build, migrate fresh dan upgrade rehearsal berhasil pada MySQL yang dipilih | Log teredaksi, versi environment, migration status |
| AC02 akses | Setiap aksi dalam scope memiliki allow/deny; lintas tenant, non-owner, inactive user, expired/revoked token ditolak | Matrix role/resource/channel dan hasil otomatis/manual |
| AC03 konsistensi | Dua request serentak atau retry key sama tidak menggandakan ledger/event/payroll; rollback tidak menyisakan mutasi parsial | Hasil integrasi MySQL dengan transaksi independen dan assert data |
| AC04 HR inti | W02–W06 dan M02–M05 yang dipilih lolos skenario valid, invalid, conflict dan permission | UAT HR + bukti API/web/mobile |
| AC05 payroll | Seluruh fixture disahkan cocok; preparer ≠ reviewer; final immutable; publikasi dan pembayaran terpisah | Sign-off payroll, rekonsiliasi totals dan hasil negative tests |
| AC06 visual | Checklist design system lulus pada komponen dan layar rilis; focus/contrast/text scaling/reduced motion diperiksa | Catatan visual, viewport/device dan temuan yang ditutup |
| AC07 mobile | Build Android/iOS, install dan core flows lulus pada device matrix; secure token lifecycle terbukti | Artefak build/signing reference tanpa secret dan hasil uji perangkat |
| AC08 operasional | Restore DB/files konsisten, rollback rehearsal berhasil, queue/retry/health terpantau | Recovery drill dengan waktu aktual dibanding target disepakati |
| AC09 penerimaan | Seluruh task scope rilis accepted; keputusan terbuka yang memblokir ditutup; pengecualian eksplisit disahkan | Go/no-go, owner, release notes, rollback/support plan |

Tidak menetapkan persentase coverage atau angka kapasitas baru sebagai fakta. Target yang masih usulan harus diputuskan sebelum gate yang memakainya; tidak boleh memberi label pass pada target belum ditentukan.

## 10. Testing strategy

Rencana pengujian berikut adalah usulan untuk HRIS; framework tes backend (PHPUnit/Pest), static analyzer dan browser test runner dipilih pada A02. Tidak ada tes baru dijalankan hanya karena rencana ini dibuat. Skill/proses aplikasi jamaah tidak otomatis berlaku pada HRIS.

| Lapisan | Skenario minimum | Kapan / bukti |
|---|---|---|
| Static/build | Format, analisis PHP/Dart, dependency audit, Blade assets build, Flutter analyze | Setiap perubahan relevan; CI artifact |
| Unit domain | Date/unit/rounding, policy eligibility, transition guards, serialization/field filtering | Task modul; fixtures sintetis |
| Feature/API | Auth session vs bearer, CSRF web, validation, permission, pagination, HTTP error semantics | T06–T18; contract tests OpenAPI |
| MySQL integration | FK/unique/check sesuai versi, transaction rollback, locks, concurrent approvals, outbox after commit | Database MySQL riil terisolasi, bukan SQLite pengganti |
| Migration | Fresh/upgrade schema, backfill counts dan compatible rollback rehearsal | T05/T23/T25 sebelum deploy |
| Browser/UI | Keyboard, focus, dialog, table/form states, role navigation, actual contrast dan responsive layout | T09 dan tiap layar; preview/hasil uji |
| Flutter widget/integration | Text scaling, touch targets, networking timeout, token lifecycle, account switching, deep link auth | T19–T22 dan Android/iOS devices |
| Cross-channel | Submit mobile → approve web → read both; kebalikannya; simultaneous action dan stale version | T21/T24; state/jurnal dibandingkan |
| Security negative | Object/field/tenant access, file ownership/scanning, excessive role grants, injection validation, sensitive logs | Milik aplikasi baru pada lingkungan uji; tidak menguji target Talenta |
| Performance | Dataset dan concurrency disetujui, pagination limits, N+1, report/queue load, EXPLAIN | T24; environment/metrik/p95/error rate dicatat |
| Recovery/UAT | Restore DB+file, worker restart/retry, revoked user download, HR/payroll sample acceptance | T25/T27; sign-off pemilik proses |

Referensi regresi pilot: tujuh skenario attendance uniqueness, auth HTTP, saldo kurang rollback, approve/cancel idempotency, payroll reviewer/immutability, overlap/reject, tenant isolation. Port tujuan tes, bukan menyalin asumsi saldo 12/gaji tanpa potongan ke production fixtures.

Data uji minimal dua tenant, akun admin/HR/preparer/reviewer/atasan/karyawan dengan hubungan beragam, user nonaktif, akun tanpa employee, payroll final dan file privat. Jumlah fixture beban mengikuti A12. Semua data sintetis; hasil mengandung build reference, waktu, dataset, environment dan pass/fail/blocked. Kegagalan kritis diperbaiki dan diuji ulang, bukan ditutupi rerun global tanpa diagnosis.

## 11. Security considerations

- **Authentication:** password hashing framework, TLS, session rotation/cookie flags, CSRF pada cookie routes; Sanctum token hash di server, secure storage di Flutter, expiry/revocation per perangkat. Jangan menganggap Sanctum menyediakan MFA atau refresh-token flow otomatis.
- **Authorization:** Spatie permission + Policies dan scope data; admin bukan bypass universal. Membership dievaluasi ulang, cache tenant dibersihkan, job/download/export memeriksa hak saat eksekusi. SoD payroll berlaku walau actor punya beberapa role.
- **Data:** private employee fields terpisah, API field allowlist, validasi input dan parameterized queries; rahasia bukan dalam repo/log/analytics. Retention/enkripsi field sensitif mengikuti keputusan legal/operasional, bukan angka buatan.
- **Files:** storage privat, pemeriksaan MIME/content/size, status quarantine/scan, download berizin dan link berumur pendek; URL tebakan tidak memberikan akses.
- **Transactions:** idempotency key + request hash + unique constraint; version/lock guards, saldo ledger dan audit/outbox atomik; deadlock retry bounded sesuai keputusan.
- **Operations:** DB runtime least privilege terpisah migrator, secret rotation, dependency audit, monitoring login failures/queue backlog, backup access terbatas. Shared database bukan alasan membuka akses langsung dari mobile.
- **Mobile:** cache sensitif dibersihkan, deep links reauthorize; offline logout lokal tidak menjamin remote revoke, tampilkan status yang benar. Hak lokasi/kamera hanya untuk fitur disetujui.
- **Audit:** record actor/tenant/action/outcome/correlation tanpa payload pribadi; append-only tidak sama dengan kebal DBA. Kebutuhan audit tamper-evidence ditentukan sesuai risiko dan retensi.

## 12. Risks, mitigation, assumptions dan approval register

### 12.1 Risiko
| Risiko | Dampak | Mitigasi / trigger | Peninjau yang diperlukan |
|---|---|---|---|
| Pilot disangka Laravel selesai | Estimasi/progres palsu | Pisahkan baseline Python dan task baru; checklist memerlukan bukti stack baru | Engineering/QA |
| PostgreSQL syntax/RLS tersalin ke MySQL | Migration gagal atau isolasi hilang | T03/T05 port eksplisit dan negative tests MySQL | Engineering |
| Spatie guard/tenant cache keliru | Kebocoran akses antar perusahaan | Satu desain identity/permission yang diuji; reset context tiap request/job | Security/engineering |
| Rule payroll atau cuti belum disahkan | Saldo/gaji salah | A05/A07 memblokir rilis terkait; golden fixtures disetujui pemilik proses | HR/payroll |
| Scope semua 37 flow dianggap MVP | Jadwal membengkak | A01 scope release matrix; PH6 terpisah | Product |
| Retry/concurrency menggandakan efek | Ledger/payment tidak konsisten | Locks + idempotency + unique source + integration concurrency tests | Engineering/QA |
| Store/signing/SDK tidak tersedia | Mobile tidak dapat dirilis | T02 proof-of-build feasibility lebih awal, owner akses jelas | Release owner |
| UI kit cantik tetapi tidak aksesibel | Form/tabel sulit dipakai | Kontras, keyboard dan text scaling diuji pada layar nyata | UX/QA |
| Target performa/SLA bertentangan | Gate rilis ambigu | A12 satu set target yang disahkan, environment reproducible | Product/operations |
| API berubah setelah mobile didistribusikan | Klien lama gagal | Versioned contract, backward compatibility dan migration window | Engineering/release |
| Backup ada tetapi tidak dapat dipulihkan | Kehilangan data | T25 restore DB+files dan ukur RPO/RTO | Operations |
| Provider/integrasi belum jelas | Fitur palsu dengan mock | Label external dependency, sandbox evidence, no production claim | Product/integration owner |

### 12.2 Asumsi eksplisit
- Rencana menggunakan folder pilot yang diketahui sebagai referensi saja; codebase lain di luar pemeriksaan mungkin ada. Lokasi repo baru harus dikonfirmasi sebelum scaffolding.
- Produk tetap membutuhkan boundary tenant sebagaimana PRD; jumlah tenant awal dan aturan user multi-tenant belum ditetapkan.
- Layanan mandiri mobile dibangun bertahap; lingkup rilis pertama R1/R2 belum disahkan.
- Tidak diasumsikan ada data produksi yang perlu dipindahkan, toolchain terpasang, provider aktif, akun store siap atau kapasitas tim tertentu.
- Belum ada tanggal/estimasi effort yang dapat dipertanggungjawabkan. Setelah T01–T03, tim memberi estimasi per task berdasarkan owner, acceptance dan dependensi nyata.

### 12.3 Keputusan membutuhkan persetujuan
Semua status berikut **terbuka**, kecuali prinsip stack/design system yang sudah disetujui. Reviewer adalah peran yang dibutuhkan, bukan penugasan orang tertentu.

| ID | Keputusan / rekomendasi usulan | Dibutuhkan sebelum | Reviewer |
|---|---|---|---|
| A01 | Scope R1/R2/R3, apakah mobile pertama wajib slip; owner, prioritas dan acceptance per release | T01 exit | Product/HR/payroll |
| A02 | Repo/location, monorepo vs repos, versi didukung, starter/framework tes, CI dan paket frontend/mobile | T04/T19 | Engineering + pemilik repo |
| A03 | User global/membership, employee link, PK type/email uniqueness, Spatie teams/guard/cache; rekomendasi shared permission model lintas kanal | T03/T05 | Engineering + owner akses |
| A04 | Role matrix, scope atasan, multi-level approval, delegasi, self-approval, field sensitif, master wajib | T07/T11/T12 | HR/payroll/security |
| A05 | Currency/precision/rounding, periode/pay group, komponen, pajak/BPJS/THR/PKWT, statutory source dan contoh hasil | T16/T17 | Finance/payroll |
| A06 | Metode absensi, correction/lock, timezone/shift, tanggal kerja; GPS/offline tetap excluded sampai disahkan | T13 | HR/product |
| A07 | Jenis/unit cuti, hari libur, accrual/expiry, half-day, negative balance, reversal dan satuan batas lampiran | T14 | HR |
| A08 | Storage/scanner, mail/push, queue/cache/session driver, retention, encryption/key management, hosting dan data residency | T10/T15/T25 | Engineering/operations + pemilik data |
| A09 | Minimum OS/browser, perangkat uji, signing/store, distribusi internal/production, version support dan privasi | T19/T26 | Product/release owner |
| A10 | Session/token TTL, reset/invitation, perangkat aktif, MFA/step-up dan recovery | T06 | Security/product |
| A11 | Apakah migrasi data riil diperlukan, sumber/izin, periode, mapping, cutover dan rollback | T23 real-data gate | Pemilik data/finance |
| A12 | SLA/SLO, kapasitas, backup RPO/RTO dan acceptance load environment | T24/T25 | Product/operations |

Konflik A12 yang ditemukan: PRD mengusulkan availability 99,5% dan list p95 ≤2 detik; arsitektur lama mengusulkan 99,9% dan API p95 <500 ms. Kedua latency mengukur lapisan berbeda dan perlu definisi; angka availability bertentangan. PRD juga mengusulkan 50 concurrent users, 10.000 employee/tenant, RPO ≤15 menit dan RTO ≤4 jam. Semua adalah **target usulan, bukan performa terukur atau SLA disahkan**. Jangan memilih diam-diam; catat satu keputusan dan sinkronkan sumber.

## 13. Definition of done

### 13.1 Per task
- [ ] Deliverable spesifik task tersedia di path/repo yang disetujui dan perubahan direview.
- [ ] Dependensi serta keputusan yang memblokir selesai; tidak ada placeholder atau mock yang diklaim produksi.
- [ ] Acceptance scenarios positif/negatif lulus pada environment relevan; bukti tertaut ke ID task.
- [ ] Perubahan data punya migration/constraint/backfill/rollback strategy sesuai risiko; fixture sintetis saja saat pengembangan.
- [ ] Authorization, tenant scope, field filtering, audit dan idempotency yang relevan diuji.
- [ ] Format/static analysis/build relevan lulus; kontrak API dan UI state sinkron.
- [ ] Dokumentasi, gap dan tracker diperbarui; owner/reviewer menyetujui. Status verified berbeda dari accepted.

### 13.2 Per fase / rilis
- [ ] Semua task dalam scope fase accepted atau penundaan disahkan dan terlihat dampaknya.
- [ ] PRD induk, website/mobile, schema, OpenAPI dan design system implementation tidak saling bertentangan.
- [ ] Tidak ada temuan kritis terbuka terkait akses data, integritas saldo/payroll atau release blockers.
- [ ] UAT HR/finance dan acceptance lintas kanal lulus sesuai modul yang dirilis.
- [ ] Deployment staging, migration, backup/restore dan rollback drill terbukti; monitoring/support owner tersedia.
- [ ] Android/iOS dibuktikan build/install untuk rilis mobile; published/live hanya disebut setelah publikasi dan verifikasi terpisah.
- [ ] Release notes memuat fitur tersedia, deferred, batasan dan langkah pemulihan; approval go/no-go tercatat.

### 13.3 Status dokumen ini
Dokumen ini menyediakan urutan kerja dan kriteria selesai; **tidak menyelesaikan task implementasi**. Pemeriksaan saat penyusunan: sumber dibaca, direktori pilot diperiksa, DDL pilot dimuat ke SQLite in-memory, pelacak dibaca. Tidak menjalankan ulang tes aplikasi, build Laravel/Flutter, lint OpenAPI, load test atau pemeriksaan akun/provider. Review dan persetujuan keputusan A01–A12 masih diperlukan sebelum pekerjaan yang bergantung padanya.
