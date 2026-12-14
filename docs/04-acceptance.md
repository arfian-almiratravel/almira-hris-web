# 04 — Acceptance Criteria R1

Status: **APPROVED 2026-12-11 (T01 accepted)**. Acceptance R1 disetujui
pengguna; perubahan berikutnya memerlukan keputusan baru. Seluruh test aplikasi
**belum dijalankan**; jangan menandai pass tanpa bukti runtime.

Revisi T01, 2026-12-11:

- Mapping W01–W06/W13 diselaraskan dengan `docs/reference/PRD-WEBSITE.md`.
  Sebelumnya dokumen ini memakai W02 untuk direktori dan W03 untuk wizard;
  referensi menetapkan **W02 = P02–P03**, **W03 = P04**, **W04 = P05**,
  **W05 = P06–P07**, **W06 = P08**. ID lokal tidak boleh menimpa ID referensi.
- Acceptance P01–P08 dan P18 dilengkapi dengan skenario positif, negatif,
  tenant, otorisasi, idempotency, dan audit.
- Bagian deferred ditulis eksplisit; requirement R2 tidak boleh diklaim R1.
- Parameter yang masih menunggu keputusan T03 (A04/A06/A07) ditandai sebagai
  **parameter**, bukan diasumsikan. Acceptance tetap mengikat pada invariant,
  bukan pada satu pilihan parameter.

## 0. Konvensi

| Istilah | Arti |
|---|---|
| **Requirement** | P01–P08/P18 (PRD induk) dan W01–W06/W13 (PRD Website). |
| **Acceptance ID** | `AC-Pxx-n` untuk requirement, `AC-Xnn` untuk lintas potong. |
| **Level** | Feature, domain, integration/MySQL, security, accessibility, visual, recovery. |
| **Status** | `NOT RUN` sampai ada implementasi; `PASS` hanya dengan bukti; `BLOCKED` bukan `PASS`. |
| **Evidence** | Environment, dataset sintetis, perintah/tes, hasil aktual, tanggal, reviewer, artifact lokal. |

Semua test memakai data sintetis dan domain `example.invalid`. Tidak ada data
karyawan nyata, screenshot Talenta, atau aset proprietary.

## 1. Matriks cakupan R1

| Requirement | Ringkasan | Web ID | Acceptance | QA acuan | Level minimum |
|---|---|---|---|---|---|
| P01 | Tenant/session, login/logout, akses tanpa login | W01 | AC-P01-1..8 | QA32 | Feature/security |
| P02 | Directory karyawan server-side, field sensitif | W02 | AC-P02-1..8 | QA01, QA03, QA05, QA06 | Feature/security |
| P03 | Add employee wizard 4 tahap, validasi, invite eksplisit | W02 | AC-P03-1..6 | QA04 | E2E/domain |
| P04 | Organisasi/master, arsip, riwayat efektif | W03 | AC-P04-1..6 | — | Feature/domain |
| P05 | Absensi, shift, koreksi, period lock | W04 | AC-P05-1..9 | QA07, QA08 | Domain/concurrency |
| P06 | Kebijakan cuti, saldo ledger, accrual/expiry/adjustment | W05 | AC-P06-1..7 | QA10 | Domain/integration |
| P07 | Request cuti ESS, lampiran, overlap/eligibility | W05 | AC-P07-1..9 | QA09, QA13, QA14 | E2E/domain/security |
| P08 | Approval engine, delegasi, keputusan atomic, self-approval | W06 | AC-P08-1..9 | QA11, QA12 | Security/concurrency |
| P18 | Audit dan job/queue | W13 | AC-P18-1..8 | QA23, QA24 | Integration |
| T15 | Laporan inti dan notifikasi in-app (R1 supporting) | — | AC-T15-1..4 | — | Feature/integration |

Setiap requirement R1 memiliki minimal satu acceptance. Requirement di luar
tabel ini deferred (bagian 4).

## 2. Acceptance per requirement

### P01 / W01 — Tenant dan session

| ID | Skenario | Hasil yang harus dibuktikan | Level |
|---|---|---|---|
| AC-P01-1 | Login kredensial valid | Session dibuat, ID session dirotasi, CSRF token aktif, redirect aman; audit login sukses | Feature/security |
| AC-P01-2 | Login kredensial invalid | Pesan generik (tidak membocorkan email terdaftar), throttle aktif, tidak ada session; audit denied tanpa password | Security |
| AC-P01-3 | Akses route terlindungi tanpa login | 302 ke login; tidak ada data/HTML domain. API JSON 401 ditunda bersama `/api/v1` | Feature |
| AC-P01-4 | Membership/user nonaktif | Ditolak pada setiap request; session lama tidak dapat dipakai; audit denied | Security |
| AC-P01-5 | Logout | Session dicabut; cookie lama/back button tidak memberi akses; logout disertai CSRF | Security |
| AC-P01-6 | Tenant switch **(parameter A03)** | Jika multi-tenant: hanya membership aktif yang boleh dipilih; session ID dirotasi; izin/data tenant lama tidak terbawa. Jika single-tenant R1: route switch tidak diekspos dan tidak ada data tenant lain | Security |
| AC-P01-7 | Tenant ID dari body/query/header | Tidak memberi otorisasi; tenant aktif tetap dari membership; percobaan memakai tenant lain 404/403 | Security |
| AC-P01-8 | Session TTL/expiry **(parameter A10)** | Idle/absolute TTL diberlakukan server-side; session kedaluwarsa ditolak dan diarahkan login dengan pesan generik; cookie Secure/HttpOnly/SameSite | Security |

### P02 / W02 — Directory karyawan

| ID | Skenario | Hasil yang harus dibuktikan | Level |
|---|---|---|---|
| AC-P02-1 | Search/filter/sort/pagination | Dikerjakan server-side; ukuran halaman maksimum 100 (default 25); sort memakai allowlist; tiebreaker stabil | Feature |
| AC-P02-2 | Employee number duplikat | Ditolak dalam tenant yang sama; tenant lain boleh memakai nomor sama | Database |
| AC-P02-3 | Detail karyawan | Menampilkan assignment efektif saat ini dan riwayat; perubahan master tidak mengubah tampilan historis | Domain |
| AC-P02-4 | Field sensitif | NIK/NPWP/tanggal lahir/alamat/emergency contact/salary **tidak ada** di DTO/HTML directory untuk yang tidak berhak, bukan `null` atau placeholder | Security |
| AC-P02-5 | ID employee tenant lain | 404/403; tidak ada data; audit denied; tidak ada write | Security |
| AC-P02-6 | Field permission per peran | HR melihat field privat sesuai izin; atasan melihat subset; karyawan melihat profil sendiri yang aman; matrix final A04 | Security |
| AC-P02-7 | Sort/filter injection | 4xx/422; query parameterized; tidak ada data bocor | Security |
| AC-P02-8 | Optimistic lock employee | Dua editor memakai version sama: satu sukses, yang kedua 409 dan data tidak hilang | Concurrency |

### P03 / W02 — Add employee wizard

| ID | Skenario | Hasil yang harus dibuktikan | Level |
|---|---|---|---|
| AC-P03-1 | Wizard 4 tahap | Setiap tahap divalidasi server; tidak bisa melompati field wajib; ringkasan draft dapat direview sebelum submit | E2E |
| AC-P03-2 | Validasi field | Minimum R1: nama, email, tanggal lahir; status marital/agama menunggu persetujuan HR (observed, bukan final). Format/length divalidasi; error terhubung field | Domain |
| AC-P03-3 | Duplikat email/nomor **(parameter A03)** | Duplikat employee number per tenant ditolak; duplikat email mengikuti keputusan A03 (global vs per tenant); error per field; tidak ada record parsial; transaksi rollback | Domain |
| AC-P03-4 | Invite eksplisit **(parameter A10)** | Undangan hanya setelah record berhasil dibuat dan hanya lewat aksi eksplisit; token sekali pakai + expiry sesuai A10; audit | Security/domain |
| AC-P03-5 | Assignment awal | Employee + assignment efektif dibuat atomik; org/job/grade invalid ditolak; tidak ada employee tanpa assignment valid | Domain |
| AC-P03-6 | Batal di tengah wizard | Tidak ada record; submit ulang tidak menggandakan | Feature |

### P04 / W03 — Organisasi dan master

| ID | Skenario | Hasil yang harus dibuktikan | Level |
|---|---|---|---|
| AC-P04-1 | CRUD branch/org/job/level/grade/status | Kode unik per tenant; validasi server; audit perubahan | Feature/domain |
| AC-P04-2 | Master terpakai | Tidak hard-delete; arsip hanya jika aman atau dengan reassignment eksplisit; audit | Domain |
| AC-P04-3 | Assignment effective-dated | Perubahan effective date tidak mengubah snapshot historis; rentang tidak overlap per employee | Domain |
| AC-P04-4 | Transfer | Assignment lama ditutup dan baru dibuka dalam satu transaksi; tidak ada gap/overlap ilegal | Integration |
| AC-P04-5 | Org tree | Parent satu tenant; siklus ditolak; perpindahan org dengan employee memakai effective date | Domain |
| AC-P04-6 | Status karyawan **(parameter A04)** | Active/inactive/terminated divalidasi; status terminated tidak bisa menerima assignment/request baru; aturan detail menunggu A04/T03 | Domain |

Catatan: acceptance PRD menyebut "snapshot payroll lama"; payroll di luar R1.
Yang diuji adalah snapshot riwayat assignment/employee, bukan payroll.

### P05 / W04 — Absensi, shift, koreksi, lock

| ID | Skenario | Hasil yang harus dibuktikan | Level |
|---|---|---|---|
| AC-P05-1 | Shift normal dan overnight **(parameter A06)** | Shift 22:00–06:00 timezone tenant menghasilkan work date dan durasi benar; perhitungan break mengikuti parameter A06 | Domain |
| AC-P05-2 | Web clock | Event dibuat dengan `client_event_id`; retry ID sama menghasilkan tepat satu event | Concurrency |
| AC-P05-3 | Manual HR/import CSV **(parameter A06)** | Jika import CSV diaktifkan: sumber tercatat; baris invalid dilaporkan; import ulang dengan ID sama idempotent; audit | Integration |
| AC-P05-4 | Koreksi | Alasan wajib; approval sesuai aturan; koreksi approved membuat record baru; event asli immutable; rejected tidak mengubah apa pun | Domain |
| AC-P05-5 | Period lock | Periode locked menolak koreksi di server, termasuk POST langsung (bukan hanya tombol disabled); 409/422; audit denied | Security/domain |
| AC-P05-6 | Scope akses | Karyawan melihat absensi sendiri; atasan direct reports; HR tenant; tenant lain 404 | Security |
| AC-P05-7 | Timezone | Waktu disimpan UTC; tanggal kerja/display mengikuti timezone tenant; perubahan timezone tenant tidak merusak data lama | Domain |
| AC-P05-8 | Duplikat/overlap event | Duplikat terdeteksi; tidak ada overwrite diam-diam; audit | Domain |
| AC-P05-9 | Shift/schedule master | Shift dan schedule assignment CRUD; unique `(tenant, employee, work_date)` untuk assignment aktif; arsip bukan hard delete; audit | Domain |

Granularitas lock (harian/mingguan/bulanan) adalah parameter A06. Acceptance
mengikat pada perilaku "locked period menolak koreksi", bukan pada granularitas.

### P06 / W05 — Kebijakan cuti dan saldo

| ID | Skenario | Hasil yang harus dibuktikan | Level |
|---|---|---|---|
| AC-P06-1 | Policy fixed/anniversary/unlimited | Tipe dimodelkan eksplisit; unit hari (jam disiapkan); effective date dan versi policy berlaku | Domain |
| AC-P06-2 | Perubahan policy | Membuat versi baru; request lama memakai snapshot versi; tidak mengubah saldo historis | Domain |
| AC-P06-3 | Account dan ledger | Account per employee/policy/periode; opening balance; saldo otoritatif = ledger; cache direkonsiliasi | Integration |
| AC-P06-4 | Accrual/expiry/adjustment | Setiap mutasi membuat entri ledger dengan `event_key` unik; retry tidak menggandakan | Integration |
| AC-P06-5 | Negative balance | Default ditolak; hanya policy `allow_negative` atau adjustment HR berizin yang boleh; audit | Domain |
| AC-P06-6 | Unlimited | Tidak menampilkan zero/negative palsu; pemakaian tetap tercatat di ledger | Domain |
| AC-P06-7 | Concurrency/stale | Update bersamaan memakai version/lock; yang kalah 409; saldo tidak korup | Concurrency |

### P07 / W05 — Request cuti ESS

| ID | Skenario | Hasil yang harus dibuktikan | Level |
|---|---|---|---|
| AC-P07-1 | Validasi form | Employee/policy/date/type/reason wajib; reason ≤200; tanggal valid; quantity >0; unit konsisten; error per field | Domain |
| AC-P07-2 | Overlap/eligibility | Overlap dan ketidaklayakan ditolak server; saldo kurang ditolak; tidak ada request parsial | Domain |
| AC-P07-3 | Idempotency submit | Retry dengan key sama menghasilkan satu request dan response sama; key sama + payload beda ditolak | Concurrency |
| AC-P07-4 | Lampiran dan kepemilikan file | Maksimal 5 file, ≤10 MB/file, MIME allowlist; upload hanya ke request milik sendiri; cross-tenant/other-employee 404; upload gagal/scan pending tidak membuat submit setengah jadi; file tidak dapat diunduh sebelum clean | Security/E2E |
| AC-P07-5 | Draft/submit/cancel **(parameter A07)** | Draft dapat diedit; submitted immutable kecuali cancel; aturan cancel menunggu A07; approved cancellation memakai reversal, bukan edit | Domain |
| AC-P07-6 | Kepemilikan | Karyawan hanya mengajukan untuk dirinya; HR on-behalf (jika diizinkan) eksplisit dan diaudit; ID employee lain 404/403 | Security |
| AC-P07-7 | State transition | Transisi ilegal (mis. approved→submitted) ditolak 409; setiap transisi diaudit | Domain |
| AC-P07-8 | Tenant scope | Account/policy/request tenant lain tidak dapat dibaca/diubah; 404/403 | Security |
| AC-P07-9 | Download setelah izin dicabut/expired | Membership dicabut, izin hilang, atau link kedaluwarsa → 403; file tidak disajikan; storage key/internal path tidak bocor | Security |

Batas lampiran mengikuti PRD (5 file, 10 MB per file, allowlist teramati).
Perubahan batas adalah keputusan produk, bukan asumsi implementasi.

### P08 / W06 — Approval engine

| ID | Skenario | Hasil yang harus dibuktikan | Level |
|---|---|---|---|
| AC-P08-1 | Daftar approval | Hanya assignment/step yang berhak tampil; filter status/feature; pagination server-side | Feature/security |
| AC-P08-2 | Scope approver | Direct reports (parameter A04) atau role; membership nonaktif tidak bisa memutuskan; step harus aktif | Security |
| AC-P08-3 | Approve/reject atomic | Row lock/version; satu keputusan per step; klik ganda mengembalikan hasil sama atau 409; saldo tidak dobel | Concurrency |
| AC-P08-4 | Self-approval | Ditolak server-side walau user punya beberapa role; audit denied | Security |
| AC-P08-5 | Delegasi | Delegasi aktif, time-bounded, per feature; expired/revoked ditolak; delegate tidak boleh self-approve; decision mencatat aktor, `acted_for_membership_id`, `delegation_id`; audit | Security |
| AC-P08-6 | Approver salah/tanpa izin | 403; request/ledger tidak berubah; audit denied | Security |
| AC-P08-7 | Stale version | 409; tidak ada overwrite; client dapat memuat ulang | Concurrency |
| AC-P08-8 | Commit keputusan final | Request status + approval instance/decision + ledger + audit + outbox dalam satu transaksi; rollback tidak menyisakan efek | Integration |
| AC-P08-9 | Routing tanpa manager **(parameter A04)** | Instance menyimpan `resolved_approver_membership_id` + `resolved_from` (manager/hr/admin); tidak ada request orphan; jika tidak ada approver sah, submit ditolak dengan pesan jelas | Domain |

### P18 / W13 — Audit, job, dan queue

| ID | Skenario | Hasil yang harus dibuktikan | Level |
|---|---|---|---|
| AC-P18-1 | Audit aksi allowed/denied/failed | Tenant, actor membership, action, entity, outcome, correlation, timestamp UTC, nama field berubah; tanpa nilai sensitif/token/body | Integration |
| AC-P18-2 | Audit append-only | Tidak ada update/delete dari aplikasi; denied tetap tercatat walau transaksi domain rollback (jalur aman terpisah) | Integration |
| AC-P18-3 | Outbox | Ditulis dalam transaksi domain; dipublikasikan setelah commit; retry idempotent; tidak ada notifikasi ganda | Integration |
| AC-P18-4 | Job status | Queued/running/succeeded/failed terlihat; retry/backoff/dead-letter; replay manual idempotent | Integration |
| AC-P18-5 | Redaksi log | Password/token/cookie/body mentah/NIK/NPWP/isi file tidak muncul di log/audit; fixture scanner membuktikan | Security |
| AC-P18-6 | Correlation | Correlation ID terbawa request → job → audit; trace dapat ditelusuri | Integration |
| AC-P18-7 | Tenant context job | Setiap job memakai tenant context terpercaya dan di-reset; tidak ada kebocoran antar-tenant | Security |
| AC-P18-8 | Akses audit/job | Hanya Admin/Auditor berizin (parameter A04) yang dapat melihat audit/job; tenant lain 404; field sensitif tidak tampil | Security |


### T15 — Laporan inti dan notifikasi in-app (R1 supporting)

| ID | Skenario | Hasil yang harus dibuktikan | Level |
|---|---|---|---|
| AC-T15-1 | Laporan inti cuti/absensi | Ringkasan per tenant/periode dibatasi role dan tenant; angka berasal dari ledger/event server, bukan input client; export (jika ada) menghormati field permission | Feature/integration |
| AC-T15-2 | Notifikasi in-app approval | Notifikasi dibuat setelah commit via outbox; status dibaca ulang dari backend, bukan dari isi notifikasi; retry tidak menggandakan | Integration |
| AC-T15-3 | Read/unread dan akses | User hanya melihat notifikasi miliknya/tenant-nya; tenant lain 404; tidak ada PII sensitif di payload | Security |
| AC-T15-4 | Laporan bukan report builder | Tidak ada klaim P19/report builder; laporan R1 bersifat tetap, bukan kustom | Scope |

## 3. Acceptance lintas potong

| ID | Skenario | Hasil |
|---|---|---|
| AC-X01 | Tenant A memakai ID tenant B pada list/detail/update/download/approve | 404/403; tidak ada data; audit denied; tidak ada write |
| AC-X02 | User tanpa izin membuka field sensitif | Field tidak ada di response/HTML, bukan `null` |
| AC-X03 | Submit/approve/cancel dengan idempotency key sama | Satu efek; response sama; tidak ada debit ganda |
| AC-X04 | Dua approver/editor memutuskan bersamaan | Satu keputusan sah; yang kalah 409 (stale/conflict); saldo/record tepat. QA06 historis menyebut 412; R1 memakai 409 |
| AC-X05 | Cancel setelah approved | Entri reversal baru; saldo kembali tepat sekali; debit lama tidak dihapus |
| AC-X06 | Approver mencoba approve request sendiri | Ditolak; audit denied; status tidak berubah |
| AC-X07 | File 6 buah, >10 MB, MIME mismatch, malware fixture, scan pending/rejected | Ditolak/quarantine; tidak dapat diunduh |
| AC-X08 | CSRF hilang/salah, session fixation, cookie flags | Mutasi ditolak; session dirotasi; cookie Secure/HttpOnly/SameSite |
| AC-X09 | Validasi server field wajib/panjang/tanggal/overlap | Error terhubung field; tidak ada data parsial |
| AC-X10 | Pagination/filter/sort injection | 4xx; query parameterized; tidak ada data bocor |
| AC-X11 | Keyboard-only dan screen reader pada form/tabel/modal | Fokus terlihat; label/error terbaca; tidak ada keyboard trap; status tidak hanya warna |
| AC-X12 | Responsive 390/768/desktop | Tidak ada aksi terpotong; tabel scroll terarah; teks Indonesia tidak clipped |
| AC-X13 | Audit/log redaction | Tidak ada token/password/body/NIK/NPWP/file content |
| AC-X14 | Queue/outbox retry dan worker crash | Tidak ada efek ganda; dead-letter terlihat; replay idempotent |
| AC-X15 | Migration fresh + upgrade rehearsal | Schema baru dan rollback image lulus di MySQL; checksum valid |
| AC-X16 | Performance/availability | **Deferred** sampai A12; bukan gate R1. Catat konflik target PRD vs arsitektur lama |
| AC-X17 | Role/permission grant | Hanya Admin berizin dapat grant/revoke role; HR tidak bisa grant role payroll/Admin; cache izin di-reset saat tenant/peran berubah; audit |
| AC-X18 | Tenant context hilang/kosong | Query fail-closed: tanpa tenant context tidak ada row; job/worker tanpa context tidak memproses data |

## 4. Di luar R1 (deferred eksplisit)

| Area | Requirement/ID | Status |
|---|---|---|
| Overtime/on-call | P09, W07 | Deferred; bukan R1 |
| Reimbursement, pinjaman | P10–P11, W08 | Deferred; bukan R1 |
| Payroll, compliance, kompensasi | P12–P14, W09–W10, QA15–QA22 | Deferred; bukan R1; jangan klaim |
| Aset, lifecycle/manpower | P15–P16, W11 | Deferred; bukan R1 |
| Produktivitas/konten | P17, W12 | Deferred; bukan R1 |
| Report builder, integrasi | P19–P20, W14 | Deferred; bukan R1 |
| Mobile Flutter/API `/api/v1` | M01–M07 | Deferred; API ditunda sampai fase mobile |
| GPS/biometrik/offline sync | — | Deferred; belum disetujui |
| Dark mode | — | Deferred; design system light mode |
| MFA/step-up | A10 | Deferred; dicatat sebagai risiko |
| Performance/availability/SLA | A12, QA30–QA31 | Deferred sampai A12 diputuskan |
| Localization QA27, domain extensions QA33 | — | Deferred; bukan gate awal R1 |

P14 (payslip/report payroll) dan W10 sengaja tidak masuk R1. Requirement ini
tidak boleh muncul sebagai "tersedia" di UI, route, atau laporan R1. Laporan
inti dan notifikasi in-app (T15) tetap R1, tetapi bukan report builder P19.

## 5. QA minimum yang diadopsi

| QA | Acceptance R1 | Status |
|---|---|---|
| QA01–QA02 | AC-X01, AC-X18, AC-P02-5, AC-P18-7 | NOT RUN |
| QA03 | AC-X17, AC-X02, AC-P02-4/6 | NOT RUN |
| QA04 | AC-P03-1..3 | NOT RUN |
| QA05 | AC-P02-2 | NOT RUN |
| QA06 | AC-P02-8, AC-X04 | NOT RUN |
| QA07–QA08 | AC-P05-1/2/8 | NOT RUN |
| QA09 | AC-P07-1/2 | NOT RUN |
| QA10 | AC-P06-1/2/6 | NOT RUN |
| QA11–QA12 | AC-P08-3/4, AC-X04/06 | NOT RUN |
| QA13 | AC-P07-5/9, AC-X05 | NOT RUN |
| QA14 | AC-P07-4, AC-X07 | NOT RUN |
| QA23 | AC-P18-1/2, AC-X13 | NOT RUN |
| QA24 | AC-P18-3/4, AC-X14 | NOT RUN |
| QA25 | AC-X11 | NOT RUN |
| QA26 | AC-X12 | NOT RUN |
| QA28 | AC-X10 | NOT RUN |
| QA29 | AC-X15 | NOT RUN |
| QA32 | AC-P01-1..5/8, AC-X08 | NOT RUN |

Catatan: QA32 issuer/audience adalah kontrak Sanctum/mobile yang ditunda; untuk web, fokus session/CSRF/TTL.

QA15–QA22, QA27, QA30–QA31, QA33 deferred (payroll/report/ops lanjutan).

## 6. Format bukti

Setiap acceptance yang diklaim pass harus menyebut:

1. Environment (container/image, MySQL, browser).
2. Dataset sintetis (tenant A/B, peran, fixture).
3. Perintah/tes atau langkah manual.
4. Hasil aktual (exit code, assertion, screenshot lokal bila relevan).
5. Tanggal dan reviewer.
6. Artifact lokal; screenshot Talenta bukan bukti aplikasi baru.

`BLOCKED` bukan `PASS`. Jangan rerun global untuk menutupi kegagalan tanpa
diagnosis.

## 7. Gerbang rilis R1

1. Semua acceptance di bagian 2–3 pass atau deferred eksplisit dan disetujui.
2. Test negatif tenant/authorization/idempotency lulus di MySQL.
3. UAT HR untuk alur cuti + absensi disetujui.
4. Migration fresh + upgrade rehearsal lulus.
5. Tidak ada secret/PII di repo, log, fixture, screenshot.
6. `STATUS.md`/`HANDOFF.md` diperbarui.
7. Tidak ada klaim payroll/mobile/R2.

## 8. Persetujuan T01 (disetujui 2026-12-11)

T01 disetujui 2026-12-11; persetujuan mencakup:

- cakupan requirement dan mapping W/P di bagian 1;
- acceptance P01–P08/P18, T15, dan lintas potong di bagian 2–3;
- daftar deferred di bagian 4 dan QA minimum di bagian 5;
- format bukti dan gerbang rilis di bagian 6–7.

Yang **belum** diputuskan di T01 dan tetap menjadi parameter T03:

- A03: multi-tenant vs single-tenant R1, email unik global vs per tenant,
  employee link, role pada membership.
- A04: role matrix final, scope atasan (direct report vs subtree), level
  approval, delegasi, fallback tanpa manager, daftar field sensitif final,
  akses audit/job.
- A06: sumber absensi final, granularitas period lock, kebijakan clock luar
  kantor, jenis event (break).
- A07: tipe/unit cuti final, aturan accrual/expiry/carry-over, half-day,
  negative balance per policy, aturan cancel setelah approved, batas lampiran final.
- A08: storage/scanner/queue driver.
- A10: session TTL/reset/invitation/MFA; expiry token undangan.

Acceptance di atas mengikat pada invariant; pilihan parameter T03 tidak boleh
melemahkan invariant (tenant scope, self-approval, idempotency, ledger).
