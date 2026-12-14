# Database & ERD — PROPOSED

## Revisi aktif 9 Desember 2026
Database yang disetujui adalah **MySQL/InnoDB dengan migration Laravel**. ERD/domain di bawah menjadi referensi pemetaan. `schema.sql` dan penjelasan PostgreSQL/RLS/GUC di bawah adalah **baseline historis yang digantikan**, bukan instruksi implementasi aktif. Migration MySQL belum dibuat. Gunakan tenant scope, Policies, FK komposit sesuai kebutuhan, transaksi dan uji lintas tenant; MySQL tidak menyediakan RLS PostgreSQL. Port UUID, tipe decimal, trigger immutability, JSON, indeks dan constraint harus diuji di MySQL. Tabel session, Sanctum token serta peran/izin Spatie perlu dipetakan ke user/membership tanpa duplikasi model akses. Lihat [keputusan stack](10-approved-stack.md).

`schema.sql` adalah DDL PostgreSQL 16+, bukan reverse-engineered schema Talenta. UUID dibuat aplikasi dari CSPRNG. Tidak ada seed perusahaan atau data pribadi aktual. Skema membentuk baseline; aturan lintas baris berikut harus diimplementasikan service/transaksi atau migrasi tambahan sebelum produksi.

```mermaid
erDiagram
 TENANT ||--o{ MEMBERSHIP : contains
 PRINCIPAL ||--o{ MEMBERSHIP : joins
 MEMBERSHIP ||--o{ MEMBER_ROLE : assigned
 ROLE ||--o{ MEMBER_ROLE : maps
 ROLE ||--o{ ROLE_PERMISSION : grants
 PERMISSION ||--o{ ROLE_PERMISSION : names
 TENANT ||--o{ ORG_UNIT : structures
 ORG_UNIT ||--o{ EMPLOYEE : employs
 EMPLOYEE ||--o{ COMPENSATION : effective_dated
 EMPLOYEE ||--o{ ATTENDANCE_EVENT : records
 EMPLOYEE ||--o{ LEAVE_ACCOUNT : owns
 LEAVE_POLICY ||--o{ LEAVE_ACCOUNT : governs
 LEAVE_ACCOUNT ||--o{ LEAVE_REQUEST : funds
 LEAVE_ACCOUNT ||--o{ LEAVE_LEDGER : balances
 LEAVE_REQUEST ||--o{ APPROVAL_STEP : reviews
 LEAVE_REQUEST ||--o{ LEAVE_LEDGER : debits
 MEMBERSHIP ||--o{ APPROVAL_STEP : decides
 PAYROLL_RUN ||--o{ PAYROLL_ITEM : contains
 EMPLOYEE ||--o{ PAYROLL_ITEM : receives
 PAYROLL_ITEM ||--o{ PAYROLL_COMPONENT : itemizes
 TENANT ||--o{ AUDIT_EVENT : audits
 TENANT ||--o{ OUTBOX_EVENT : publishes
 MEMBERSHIP ||--o{ REPORT_JOB : requests
 MEMBERSHIP ||--o{ IDEMPOTENCY_RECORD : deduplicates
```

## Kamus data dan pemisahan sensitivitas
| Entitas | Tujuan | Kunci/constraint penting | Sensitivitas |
|---|---|---|---|
| tenant | Boundary organisasi dan timezone | UUID global | Internal |
| principal | Identitas dari IdP, tanpa password | issuer + subject unik | Identity; hanya identity service |
| membership / role / permission | Hak akses tenant | FK komposit, membership aktif | Security-critical |
| org_unit | Cabang/departemen/team bertingkat | Code tenant-unique, parent satu tenant | Internal |
| employee | Employee number, nama, status dan unit | Number tenant-unique; manager satu tenant | Personal |
| compensation | Gaji effective-dated | Tanggal berlaku, decimal amount/currency | Sangat terbatas |
| attendance_event | Clock event append-only | client_event_id tenant-unique | Personal |
| leave_policy | Versi aturan dan unit cuti | Code + version tenant-unique | Internal |
| leave_account / ledger | Balance cache + sumber jurnal | Idempotent event key; lock account | Personal |
| leave_request / approval_step | State dan jejak persetujuan | Sequence per request, keputusan/time pasangan | Personal |
| payroll_run/item/component | Snapshot kalkulasi dan detail uang | Employee unik per run; versioned rule | Sangat terbatas |
| report_job | Scope dan lifecycle report | Requestor + expiry | Sensitif tergantung report |
| audit_event | Metadata aksi tanpa nilai field sensitif | Append-only + index waktu | Security |
| outbox_event | Delivery domain event | Lease + retry + published_at | Payload harus minimal |
| idempotency_record | Dedup command | Tenant + actor + operation + key | Hash body, bukan body mentah |

Nama, nomor pegawai, data kompensasi dan snapshot adalah field yang akan diisi pada aplikasi baru, bukan data yang dikumpulkan. Detail bank, NPWP, identitas legal, alamat, emergency contact dan lampiran memerlukan tabel terpisah terenkripsi dan field permission; sengaja tidak dicampur dalam employee list DTO. JSON snapshot dilarang memuat password/token atau atribut yang tidak diperlukan kalkulasi.

## Invariant lintas baris yang BELUM dijamin seluruhnya oleh DDL
1. Siklus org tree/manager: service memeriksa ancestor graph di transaksi; self-reference sudah ditolak CHECK.
2. Rentang compensation tidak boleh overlap. Implementasi final gunakan exclusion constraint daterange + btree_gist atau serialize perubahan per employee; baseline hanya unik start.
3. leave_request.employee_id harus sama dengan pemilik account; ledger request dan account harus cocok. Audit menambahkan FK komposit yang menjamin kedua hubungan ini; service tetap memvalidasi lifecycle dan policy.
4. Approved leave tidak overlap untuk policy yang eksklusif; split half-day/jam memerlukan interval model tambahan. Baseline date+quantity belum menyelesaikan half-day precision.
5. Balance adalah cache ledger. Lock account, cek allow_negative dan unit policy, insert ledger serta update cache atomik. Rekonsiliasi SUM(delta)=balance dijalankan harian. Tidak menghitung balance dari request status semata.
6. Approval hanya oleh approver tahap aktif, membership aktif, tidak pemohon sendiri; aturan ini tidak berasal dari RLS tenant-only.
7. Payroll component totals cocok dengan gross/deduction; employer contribution tidak mengurangi take-home. Audit menambahkan trigger immutability component yang mengunci parent run, melengkapi trigger run/item. Rekonsiliasi agregat belum diimplementasikan oleh DDL dan wajib service test.
8. Validasi finite decimal dan ISO currency diselesaikan validator aplikasi. CHECK amount>=0 sendiri bukan penolakan menyeluruh numeric NaN PostgreSQL.
9. Payroll normal per tenant/period harus didedup sesuai business key (branch/pay group belum dimodelkan); adjustment diperbolehkan secara eksplisit.

## Tenant isolation yang dapat diuji
- PK tenant entities `(tenant_id,id)`; FK komposit membawa tenant. RLS `USING` dan `WITH CHECK` dipaksa.
- Tanpa `app.tenant_id`, perbandingan dengan NULL menolak semua baris tenant. Tenant UUID salah dari client tidak dipercaya.
- Application role bukan migration owner, bukan superuser, tidak BYPASSRLS; tidak berhak ALTER, TRUNCATE, CREATE schema, SET ROLE privileged atau function management.
- Transaction dimulai setelah autentikasi dan verifikasi membership oleh boundary identity terpercaya; gunakan `SELECT set_config('app.tenant_id', $1, true)` parameterized. Aplikasi yang punya koneksi DB dapat mengatur GUC; RLS ini melindungi bug query, bukan kompromi total application credential.
- `principal` global dan `permission` catalog tidak RLS: runtime biasa tidak mendapat SELECT principal. Identity service akses principal dengan permission sempit. Role grants provisioning merupakan runbook terpisah; jangan grant ALL pada schema.
- Workers memilih tenant lewat scheduler terpercaya dan memproses satu tenant/transaction. Admin support lintas tenant memakai jalur terpisah dengan audit dan authorization, bukan mematikan RLS.

## Retention dan erasure
Tidak ada cascade mass deletion pada FK. Employee terminated tetap dipertahankan sesuai retention legal yang disepakati; anonymization memiliki workflow dan legal-hold check. Payroll/audit memiliki retention berbeda dari report sementara. Backup juga memiliki expiry dan akses terbatas. Angka retention bukan fakta Talenta dan harus diset pemilik kebijakan.

## Migrasi dan evolusi
Migration versioned + checksum; expand/backfill/contract untuk perubahan incompatible. Uji rollback aplikasi terhadap schema expanded. Backfill multi-tenant chunked dengan audit counts, bukan transaction tak terbatas. Materialized reporting views wajib memelihara tenant filtering dan tidak dibuka sebagai role bypass. Partisi attendance/audit hanya setelah ukuran dan query plan mendukung; partition pruning diuji.
