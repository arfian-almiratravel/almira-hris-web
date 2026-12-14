# PRD — spesifikasi produk rekonstruksi

Revisi perencanaan 9 Desember 2026. Stack bagian 0 **DISETUJUI pengguna**; perilaku fitur dan acceptance criteria tetap **PROPOSED** kecuali disahkan terpisah. Bukti menunjukkan inspirasi UI, bukan konfirmasi backend.

## 0. Stack dan kanal yang disetujui
### Struktur PRD
Rencana pelaksanaan lintas kanal: [IMPLEMENTATION_PLAN.md](IMPLEMENTATION_PLAN.md), mencakup fase, task, dependensi dan keputusan terbuka; bukan perubahan otomatis status implementasi.
Dokumen ini tetap **PRD induk** dan sumber utama kebutuhan P01–P20, aturan bisnis serta gerbang penerimaan bersama. Detail kanal dipisahkan menjadi:
- [PRD Website](PRD-WEBSITE.md): Laravel Blade, pengelolaan HR dan layanan web.
- [PRD Mobile](PRD-MOBILE.md): Flutter Android/iOS, layanan mandiri karyawan dan persetujuan.

Kedua PRD turunan merujuk ID kebutuhan di sini. Perubahan aturan bersama dilakukan pada PRD induk lalu diselaraskan ke kedua turunan; pemisahan dokumen tidak memisahkan backend atau mengubah status implementasi. Lingkup rinci yang masih usulan tidak otomatis disahkan oleh pemisahan ini.

### Acuan visual bersama — 10 Desember 2026
[DESIGN_SYSTEM.md](DESIGN_SYSTEM.md) dari pengguna menjadi acuan visual website dan mobile: warm minimalism, Inter, warna netral hangat, aksen burnt orange, spacing berbasis 4, komponen lembut dan motion minimal. PRD tetap mengatur fitur/aturan bisnis; design system mengatur tampilan. Detail adaptasi platform dan penerimaan ada di [UI-SPEC.md](UI-SPEC.md). Cakupan visual awal light mode; dark mode belum dirancang. Penetapan acuan bukan bukti implementasi atau validasi aksesibilitas.

### Stack
Laravel + Blade + MySQL untuk web, Flutter untuk Android/iOS, dengan **satu backend Laravel bersama**. Session Laravel untuk web, Sanctum untuk autentikasi mobile, Spatie Laravel Permission untuk peran/izin, Laravel Policies untuk akses per data. Detail: [keputusan stack dan task S01–S08](technical/10-approved-stack.md).

Web dan API `/api/v1` memakai aturan bisnis bersama; API berbasis fitur, bukan akses tabel langsung. MySQL memakai migration Laravel, transaksi, constraint dan scope tenant, bukan PostgreSQL RLS. Mobile awal usulan: profil, absensi, cuti, persetujuan, slip gaji dan notifikasi.

Penerimaan lintas kanal: mutasi web/mobile menghasilkan state sama; batas tenant/kepemilikan dan larangan self-approval berlaku server-side; logout/revokasi token serta penonaktifan akun teruji; token tersimpan aman; build Android/iOS dan uji perangkat terbukti. Versi paket, provider, matriks peran final dan jadwal masih perlu ditetapkan. Pilot Python/SQLite bukan implementasi stack baru.

## 1. Model interaksi
Navigasi desktop berkelompok: Home, Employee profile, Employees, Recruitment, Time, Finance, Payroll, Productivity, Company, Applications, Integrations, Settings (E01). Shell menyediakan identitas tenant/akun, pencarian jika tersedia, menu modul dan konten halaman. E02–E50 memuat layar list, filter, tab, wizard, empty state, introduction screen dan form. Rekonstruksi menjaga alur yang disetujui tetapi menggunakan komponen independen.

## 2. Spesifikasi fungsional dan penerimaan
| ID / prioritas | Fitur dan pengguna | Acceptance criteria usulan | Bukti |
|---|---|---|---|
| P01 / P0 | Tenant/session untuk semua pengguna | Tenant berasal dari session terpercaya; tenant ID dari body tidak memberikan otorisasi; logout mencabut session; akses tanpa login ditolak | E01,E44 |
| P02 / P0 | Directory untuk HR | Search/filter/sort/pagination server-side; field sensitif tersaring berdasarkan permission; ID karyawan unik per tenant; detail menjaga riwayat efektif | E02,E49 |
| P03 / P0 | Add employee untuk HR | Wizard empat tahap; draft dapat direview; validasi server; email/ID duplikat menghasilkan error field; invite hanya pada aksi eksplisit setelah record berhasil dibuat | E38 |
| P04 / P0 | Organization/settings untuk admin | Branch/org/job/grade/status dapat direferensikan; master yang dipakai tidak dihapus tanpa strategi arsip; perubahan effective date tidak mengubah snapshot payroll lama | E37,E49 |
| P05 / P0 | Attendance/schedule untuk HR | Simpan zona waktu dan tanggal kerja; shift lintas tengah malam terhitung benar; duplicate import idempotent; periode terkunci menolak koreksi langsung | E09,E12,E41 |
| P06 / P0 | Leave policy/balance untuk HR | Fixed/anniversary/unlimited dimodelkan eksplisit; accrual/expiry/adjustment memakai ledger; kebijakan berversi; saldo tidak dikurangi dua kali ketika approval diulang | E08,E39 |
| P07 / P0 | Request time off untuk ESS | Employee/policy/date/type/reason wajib; alasan maksimal 200; maksimal 5 lampiran ≤10 MB per file dengan allowlist teramati; overlap/eligibility diverifikasi server; kegagalan upload tidak membuat submit setengah jadi | E48 |
| P08 / P0 | Approval untuk approver | Aturan scope dan delegasi dievaluasi server; keputusan atomic dengan version check; unauthorized/self-approval ditolak sesuai kebijakan; duplikasi klik tidak menghasilkan efek ganda | E43 |
| P09 / P1 | Overtime/on call untuk HR/ESS | Durasi, break, batas dan kompensasi berversi; request conflict ditandai; approval dan ledger payroll terhubung | E10,E14,E40 |
| P10 / P1 | Reimbursement untuk ESS/finance | Validasi policy/limit/expiry; nominal decimal dan currency; attachment access scoped; approved berbeda dari paid; provider callback idempotent | E15,E46 |
| P11 / P1 | Loan untuk finance | Schedule angsuran, principal/interest dan outstanding; adjustment diaudit; payoff tidak membuat saldo negatif | E16 |
| P12 / P0 setelah fondasi | Payroll untuk payroll admin | Set up → Review → Summary; snapshot input/policy/rate; kalkulasi deterministik; rerun tidak menduplikasi; finalisasi butuh review; lock dan publish terpisah | E17,E18,E42,E47 |
| P13 / P1 | Compliance/salary planning | Status planning mengikuti konfigurasi disetujui; formula pajak/PKWT/BPJS berasal dari aturan efektif yang ditinjau pemilik domain; perubahan draft tidak mengubah payroll final | E19–E23 |
| P14 / P0 | Payslip/report untuk karyawan/HR | Karyawan hanya melihat payslip sendiri yang sudah publish; report mempertahankan field-level permission; signed download URL pendek umur; export audit lengkap | E24,E35,E49 |
| P15 / P1 | Assets untuk HR | Name/number/category wajib; name/number ≤60, description ≤200; attachment allowlist dan ≤10 MB; assignment history; concurrent assignment aset tunggal ditolak | E29,E50 |
| P16 / P2 | Lifecycle/manpower | Planning/requisition, onboarding task dan offboarding checklist mendukung state eksplisit serta pemilik; perubahan headcount dapat diaudit | E03–E07 |
| P17 / P2 | Productivity/content | Tasks memiliki To do/In progress/In review/Done; form/template memiliki versi; publish dan akses dokumen terpisah; attachment tidak public secara default | E25–E27,E30,E34 |
| P18 / P0 | Audit/job queue | Aktor, tenant, waktu, aksi, entitas dan korelasi tercatat; job queued/running/succeeded/failed; retry terkontrol; log tidak mencetak session atau payload sensitif | E31–E33 |
| P19 / P2 | Report builder | Name ≤28, description ≤120; latest/daily/monthly, kategori/field/filter/order, XLSX/CSV; scheduling mengikuti timezone tenant; akses dievaluasi ulang saat job berjalan | E35,E49 |
| P20 / P2 | Integrations | Setiap konektor punya consent/config/status/secret rotation dan audit; label Active saja bukan keberhasilan koneksi; kegagalan provider dapat diretry idempotently | E36 |

## 3. Detail validasi form
**Observed E38:** label wajib personal data: name, email, birthdate, marital status, religion. Phone, birth place, gender, blood type, NIK, passport/expiry dan alamat terlihat. Kelengkapan HTML `required` tidak membuktikan validasi server. Aturan tambahan seperti minimum umur, format NIK, duplikasi email lintas tenant dan kewajiban NPWP harus diputuskan, bukan diasumsikan.

**Observed E48:** lampiran JPG/JPEG/PNG/PDF/CSV/XLSX, maksimal lima berkas, masing-masing 10 MB. **Observed E50:** PDF/JPG/PNG/JPEG/DOCX/DOC/ZIP, 10 MB; batas jumlah berkas belum terverifikasi. **Proposed:** pemeriksaan MIME/content, normalisasi nama, karantina scan, storage private, limit arsip dan unduhan scoped. Klarifikasi satuan MB sebelum implementasi batas byte.

## 4. State machine usulan
```mermaid
stateDiagram-v2
  [*] --> Draft
  Draft --> Submitted: submit valid
  Submitted --> AwaitingApproval: resolve routing
  AwaitingApproval --> Approved: final approval
  AwaitingApproval --> Rejected: reject with reason
  Submitted --> Cancelled: allowed cancellation
  AwaitingApproval --> Cancelled: policy allows
  Approved --> Reversed: authorized compensating transaction
```
Nama Approved/Awaiting approval/Cancelled teramati di modul tertentu; keseluruhan diagram adalah usulan. Routing tanpa approval, cancel setelah approve, delegasi kedaluwarsa dan resubmission belum diuji.

## 5. Konsistensi dan error handling
- Mutasi uang/saldo menggunakan transaksi database dan idempotency key; update resource memakai version/ETag.
- Client membedakan loading, empty, permission denied, validation failure, conflict dan server failure. Saat gagal submit, field tetap tersedia dan retry tidak membuat record ganda.
- Lock periode dievaluasi server pada commit, bukan hanya tombol disabled.
- Nominal menggunakan decimal; datetime menyimpan UTC dengan zona waktu bisnis; tanggal kerja dan tanggal efektif memakai tipe date.
- Pilihan bulk mempunyai jumlah record terpilih dan scope filter yang eksplisit; job besar asynchronous dengan ringkasan row errors.

## 6. Nonfungsional usulan
Target awal untuk dibahas: list p95 ≤2 detik pada 50 concurrent users dan dataset uji 10.000 employee/tenant; availability bulanan 99,5%; RPO ≤15 menit dan RTO ≤4 jam, mengikuti runbook teknis. Angka ini bukan metrik Talenta. Pengujian wajib mencakup otorisasi field/object, tenant isolation, lost update, determinisme payroll, restore backup, pagination, injection dan upload boundaries. Aksesibilitas: label terasosiasi, keyboard navigation, focus modal, status tidak hanya warna, error dapat dibaca screen reader. Responsivitas desktop/tablet/mobile perlu dibuat dan diuji tersendiri karena bukti saat ini desktop saja.

## 7. Gerbang penerimaan
1. HR menyetujui field dictionary dan master mapping.
2. Pemilik proses menyetujui approval/permission matrix.
3. Payroll menyetujui golden fixtures termasuk join/resign tengah periode, unpaid leave, overtime, THR, perubahan tarif dan rounding.
4. QA meluluskan negative authorization, tenant isolation, idempotency dan restore.
5. Rekonsiliasi migrasi dan parallel payroll disetujui finance.
6. Pilot tenant dan prosedur rollback disetujui sebelum production rollout.

Kontrak API dan SQL paket teknis mencakup fondasi utama; tidak otomatis mengimplementasikan seluruh P01–P20. Lihat `GAPS.md` untuk backlog discovery dan cakupan spesifikasi.
