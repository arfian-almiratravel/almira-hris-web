# Dashboard-R1 — Role-aware Home

- **Status:** ready
- **Dep:** T11-BE, T12-BE, T13-BE, T14-BE; T15-BE opsional untuk widget notifikasi.
  T11/T12/T13/T14 integration dilaporkan selesai; verifikasi integration tetap
  dilakukan sebelum dashboard dinyatakan accepted.
- **Owner:** backend + blade-ui; QA.
- **Tujuan:** mengganti halaman `/app` yang kosong dengan ringkasan R1 yang
  role-aware, aman, dan server-rendered.

## Scope file

- `backend/app/Services/Dashboard/DashboardService.php` (baru)
- `backend/app/Http/Controllers/Web/DashboardController.php`
- `backend/resources/views/dashboard.blade.php`
- `backend/resources/views/dashboard/partials/**` (baru)
- `backend/tests/Feature/Dashboard/**` (baru)

Tidak ada migration baru. Jika widget notifikasi belum tersedia, sembunyikan
widget tersebut, jangan membuat data palsu.

## Aturan data

- Membership/tenant dari `TenantContext`, bukan input request.
- Hanya data R1: karyawan, absensi, cuti, approval, notifikasi, audit.
- Tidak ada payroll, recruitment, performance, reimbursement, pinjaman.
- Angka dihitung server; browser tidak menghitung ulang.
- Aggregate/self-scope; jangan tampilkan NIK, NPWP, alamat, gaji, atau field
  privat.
- List dibatasi 5–10 item; gunakan query agregat, hindari N+1.
- Semua widget difilter permission:
  - `employee.directory.view`
  - `attendance.view`
  - `leave.view`
  - `approval.view`
  - `report.view`
  - `notification.view`
  - `audit.view`
- Manager: direct report. Employee: self. HR/Admin: tenant. Auditor: read-only
  aggregate/audit, tanpa detail privat.

## Layout dan widget

### 1. Header

- Sapaan + nama user, tanggal hari ini dalam timezone tenant.
- Tenant + role.
- Quick actions sesuai izin:
  - HR/Admin: Tambah karyawan, Approval, Laporan.
  - Manager: Approval, Absensi tim.
  - Employee: Clock in/out, Ajukan cuti, Notifikasi.

### 2. KPI cards

**HR/Admin**

| Kartu | Isi | Link |
|---|---|---|
| Karyawan aktif | total aktif + new joiner bulan ini | `/employees` |
| Hadir hari ini | clock-in / scheduled, late count | `/attendance` |
| Cuti/izin hari ini | employee on leave | `/time-off` |
| Menunggu tindakan | pending approval + koreksi absensi | `/approvals` |

**Manager**

| Kartu | Isi | Link |
|---|---|---|
| Tim aktif | direct report aktif | `/employees` |
| Hadir hari ini | tim yang clock-in | `/attendance` |
| Menunggu approval saya | pending assigned | `/approvals` |
| Cuti tim hari ini | direct report on leave | `/time-off` |

**Employee**

| Kartu | Isi | Link |
|---|---|---|
| Status hari ini | belum clock-in / sudah clock-in / clock-out | `/attendance/clock` |
| Saldo cuti | saldo policy utama | `/time-off` |
| Pengajuan saya | draft/pending | `/time-off` |
| Notifikasi | unread count | `/notifications` |

### 3. Perlu tindakan

- HR/Admin: pending leave approval, pending attendance correction, invitation
  pending.
- Manager: approval yang assigned.
- Employee: draft/rejected request, koreksi absensi yang perlu dilengkapi.
- Setiap item menampilkan status, waktu, dan link aksi.
- Jika kosong: “Tidak ada tindakan mendesak.”

### 4. Hari ini

- HR/Admin: tabel ringkas kehadiran (employee, shift, clock in/out, status);
  fokus exception late/absent/incomplete.
- Manager: tabel direct report.
- Employee: kartu shift + tombol clock in/out + status.
- Gunakan komponen T09/T11; jangan membuat komponen shared baru tanpa
  koordinasi.

### 5. Cuti mendatang

- 7 hari ke depan; nama, tanggal, policy, status.
- Scope mengikuti role.
- Kosong: “Tidak ada cuti terjadwal dalam 7 hari.”

### 6. Aktivitas / notifikasi

- HR/Admin/Auditor: audit metadata terbaru (aktor, aksi, waktu, outcome); tanpa
  PII/nilai sensitif.
- Manager/Employee: notifikasi terbaru.
- Jika `notification.view` tidak ada, sembunyikan widget.

### 7. Empty state tenant baru

Jika belum ada karyawan/absensi/cuti:

- tampilkan ajakan “Tambah karyawan” untuk HR;
- tampilkan “Buat kebijakan cuti” jika relevan;
- jangan menampilkan angka 0 tanpa konteks.

## Acceptance

- HR/Admin melihat KPI dan aksi tenant-wide sesuai izin.
- Manager hanya melihat direct report dan approval assigned.
- Employee hanya melihat data sendiri.
- Auditor tidak melihat detail privat dan hanya melihat widget yang diizinkan.
- Tidak ada data lintas tenant atau field privat.
- Widget kosong memiliki empty state yang jelas.
- Responsive 390/768/desktop; keyboard/focus; status tidak hanya warna.
- Test: role matrix, tenant isolation, empty state, query scope, no PII.
- Screenshot lokal untuk HR/Manager/Employee.

## Verifikasi

```powershell
php artisan test --filter=Dashboard
.\vendor\bin\pint --test
.\vendor\bin\phpstan analyse
```

Cek manual `/app` untuk role Admin, Manager, Employee, Auditor.

## Out of scope

- Chart library/grafik animasi.
- Payroll, recruitment, performance, reimbursement, pinjaman.
- Mobile/API.
- Schema baru; jika butuh index, buat task terpisah.
