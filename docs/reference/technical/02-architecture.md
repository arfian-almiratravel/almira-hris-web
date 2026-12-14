# Arsitektur dan desain sistem

## 1. Observasi target
Catatan revisi: penyebutan React pada paragraf historis berikut telah digantikan Blade/Flutter. OIDC pada bagian 7 hanya opsi integrasi masa depan, bukan autentikasi baseline.
Lihat E01–E08 dan pembaruan T11–T16 dalam ledger. Pengumpulan awal terbatas, tetapi kemudian dua bundle publik berhasil dianalisis statis: adapter single-spa-vue, Vue/createApp dan base URL API ditemukan; UI menunjukkan yii.js/jQuery/shared bundles. Ini mendukung inferensi hybrid frontend untuk modul teramati; detail di `08-observed-frontend-api.md`. React di bawah adalah pilihan rekonstruksi, bukan teknologi Talenta yang diklaim. Bahasa/framework server dan database aktual tetap unknown.

## 2. Arsitektur rekonstruksi — stack disetujui 9 Desember 2026

Keputusan aktif: [Laravel/Blade/MySQL, Flutter, Sanctum, Spatie dan Policies](10-approved-stack.md). Detail domain tetap usulan.

```mermaid
flowchart TB
  Browser[Browser karyawan / HR / approver] --> Edge[TLS reverse proxy + rate limit]
   Edge --> Web[Laravel Blade + session]
   Mobile[Flutter Android / iOS] --> Edge
   Edge --> API[Laravel API /api/v1 + Sanctum]
   Web --> Domain[Shared services + Spatie + Policies]
   API --> Domain
   Domain --> DB[(MySQL)]
  API --> Objects[(Private object storage)]
  DB --> Worker[Outbox / job worker]
  Worker --> DB
  Worker --> Mail[Notification adapter]
  API --> Telemetry[Redacted logs + metrics + traces]
  Worker --> Telemetry
```

### Batas modul
| Modul | Tanggung jawab | Invariant | Keluaran |
|---|---|---|---|
| Identity & tenancy | Membership, role, session dan tenant aktif | Scope tenant dihitung server dari membership | Request context terverifikasi |
| Organization | Cabang, departemen, jabatan, manager | Manager dan unit satu tenant | Struktur organisasi versioned |
| Employee | Identitas operasional dan status kerja | Employee number unik dalam tenant | Profil tersaring menurut role |
| Attendance | Clock event append-only, hasil harian | Timestamp UTC dan timezone kerja disimpan terpisah | Ringkasan harian, exception |
| Time off | Kebijakan, request dan ledger saldo | Persetujuan atomik dengan saldo | Request approved/rejected/cancelled |
| Approval | Snapshot tahapan dan keputusan | Tidak self-approve; hanya tahap aktif | Audit dan domain event |
| Payroll | Input snapshot, calculation, review, finalization | Hasil final immutable | Payslip privat dan total kontrol |
| Reporting | Query agregasi dan job laporan | Field-level permissions berlaku pada export | Berkas kedaluwarsa |
| Audit | Riwayat aksi dan provenance | Append-only, tanpa secret | Penelusuran dan investigasi |

### ADR-01 — Modular monolith terlebih dahulu
Satu API dan satu worker, dengan modul terpisah, menghindari distributed transaction dini. Database schema dimiliki modul; cross-module write hanya melalui application service. Pemisahan service hanya setelah ada kebutuhan skala, ownership atau compliance yang terukur. Deployment worker terpisah agar job payroll tidak menghambat request interaktif.

### ADR-02 — MySQL + pertahanan berlapis
Entitas bisnis memiliki tenant_id; query scope, Policies dan FK komposit yang sesuai mencegah akses lintas tenant. MySQL tidak memakai PostgreSQL RLS atau SET LOCAL. Membership diperiksa server; konteks tenant pada worker dan cache permission harus direset per pekerjaan. Migration Laravel dan pengujian negatif wajib; runtime database memakai hak minimum.

### ADR-03 — State tidak diturunkan dari label UI
Server adalah sumber state otoritatif. API memiliki optimistic version dan row locking untuk race penting. Klien invalidates cache setelah mutation; retry aman hanya dengan idempotency key. Browser tidak menghitung gaji final atau hak akses.

## 3. Frontend disetujui
Laravel Blade untuk web, Flutter untuk Android/iOS. Komponen Blade reusable: tabel dengan pagination/filter/sort server-side, form, badge, konfirmasi, upload dan error/empty state. Sidebar, topbar, tenant switcher dan layout responsif dipertahankan. Pemeriksaan izin pada tampilan hanya UX; Laravel Policies tetap memeriksa semua request. Kedua kanal memakai application services yang sama.

Route usulan: `/dashboard`, `/employees`, `/employees/:id`, `/organization`, `/attendance`, `/time-off`, `/approvals`, `/payroll/runs`, `/payroll/runs/:id`, `/reports`, `/settings/access`, `/audit`. Ini bukan klaim route Talenta. Route exact yang teramati dicatat terpisah di ledger.

Form: validasi client untuk kenyamanan dan server untuk integritas; dirty-state warning; error field terhubung aria-describedby; focus kembali setelah modal; loading/empty/403/404/500 eksplisit. Tanggal kerja tampil sesuai timezone organisasi, bukan otomatis timezone browser. Currency selalu berlabel mata uang; salary/payslip tidak masuk cache persisten atau analytics.

## 4. Workflow dan konsistensi
### Time off
Draft → Submitted → Approved / Rejected; Draft/Submitted → Cancelled. Pembatalan Approved harus menjadi workflow reversal tersendiri, bukan edit langsung. Saat submit: validasi masa kerja/policy, kalender kerja dan overlap; snapshot approver chain. Saat final approve: lock request dan balance row; hitung saldo dengan version policy yang disimpan; tulis ledger debit, keputusan approval, status dan outbox dalam transaksi sama. Retry key unik mencegah debit ganda. Request policy hari versus jam tidak dicampur tanpa unit eksplisit.

### Attendance
Clock event append-only dengan `client_event_id` unik per tenant. Waktu server authoritative untuk online; offline clock mempunyai occurred_at, received_at dan review flag. Tidak mengizinkan edit event asli; koreksi adalah event baru yang mereferensikan asal. Derivasi shift lintas tengah malam memakai timezone dan kalender, bukan DATE(timestamp UTC). GPS/biometric di luar MVP hingga consent/retention disepakati.

### Payroll
Draft → Calculating → Review → Finalized; calculation error → Failed → Calculating (retry baru). Finalization hanya dari Review dengan reviewer berbeda dari preparer dan semua validation gate lulus. Snapshot employee compensation effective-dated, attendance adjustment, policy version, tax rules dan rounding. Formula engine decimal, bukan binary floating point. Finalized immutable; koreksi menggunakan adjustment run yang menautkan run asal. Pembayaran bank bukan bagian otomatis finalization dan tidak diimplementasikan dalam paket ini.

### Report/export
Permintaan report membuat job dengan principal dan scope snapshot. Worker revalidasi akses sebelum menghasilkan file; download memeriksa lagi principal + tenant. Signed URL pendek, private bucket; tidak mengirim file payroll lewat email. Tidak membuat export massal dari target saat investigasi.

## 5. Operasi asynchronous
Transaction outbox ditulis bersama perubahan domain. Worker mengambil `FOR UPDATE SKIP LOCKED`, menambah attempt, dan menyimpan lease. Pengiriman bersifat at-least-once: consumer memakai unique event_id. Retry exponential backoff dengan jitter, maksimum usulan 8 attempt lalu dead letter. Replay tidak mengulang finalization/debit; event handler idempotent. Worker tidak memegang transaksi database selama memanggil layanan eksternal.

## 6. Capacity dan quality attributes — target awal, belum terukur
- API interaktif p95 < 500 ms di luar upload/report, pada dataset uji 10.000 employee per tenant dan 50 pengguna bersamaan. Angka ini target acceptance, bukan kemampuan terukur Talenta.
- Availability target bulanan 99,9%; maintenance dan dependency budgets ditentukan sebelum kontrak SLA.
- List memakai cursor pagination, maximum limit 100, allowed sort fields, indeks tenant-first. Tidak ada unbounded join pada endpoint interaktif.
- Payroll besar menjadi job per employee dengan run-level totals; reviewer melihat completeness dan error count. Finalization tidak boleh parsial.
- API stateless dapat diskalakan horizontal; object file di object storage; session terpusat atau signed cookie dengan revocation store.
- Korelasi trace_id/request_id di semua komponen tanpa employee name, salary, cookie atau payload sensitif.

## 7. Integrasi dan domain yang perlu keputusan bisnis
Identity provider/OIDC, delivery email dan holiday source adalah adapter. Formula PPh21/BPJS, cut-off, THR, lembur, prorata, unpaid leave dan pembulatan tidak disimpulkan dari UI. Setiap rule memerlukan contoh golden dari finance/legal, tanggal efektif dan approval. Attendance device/mobile integration belum memiliki kontrak; implementasikan inbound idempotency dan signature verification setelah provider ditentukan.
