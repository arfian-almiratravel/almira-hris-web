# 00 — Scope Rilis Web Pertama (R1)

Status: **DISETUJUI pengguna 11 Desember 2026**. Dokumen ini mengikat pekerjaan
R1; perubahan scope memerlukan keputusan baru di `docs/01-decisions.md`.

## 1. Tujuan rilis

Menyediakan fondasi HRIS web yang dapat dipakai HR, atasan, dan karyawan untuk:

- login dan konteks tenant yang aman;
- mengelola organisasi dan data karyawan;
- mencatat dan mengoreksi absensi;
- mengelola kebijakan cuti, saldo, dan pengajuan cuti;
- menyetujui pengajuan dengan jejak audit;
- meninggalkan jejak audit dan job/queue yang dapat ditelusuri.

## 2. Lingkup yang masuk R1

| Kebutuhan | Ringkasan | Kanal |
|---|---|---|
| P01 | Tenant/session, logout, akses tanpa login ditolak | Web |
| P02 | Directory karyawan: search/filter/sort/pagination server-side, field sensitif tersaring | Web |
| P03 | Add employee wizard 4 tahap, validasi server, undangan eksplisit | Web |
| P04 | Organisasi dan master: branch/org/job/grade/status, riwayat efektif | Web |
| P05 | Absensi, shift, koreksi, period lock | Web |
| P06 | Kebijakan cuti, saldo ledger, accrual/expiry/adjustment | Web |
| P07 | Request time off ESS, lampiran, validasi overlap/eligibility | Web |
| P08 | Approval engine, delegasi, keputusan atomic, self-approval ditolak | Web |
| P18 | Audit dan job queue dasar | Web |

Mapping web: **W01–W06, W13**. Mapping QA minimum: QA01–QA14, QA23–QA26,
QA28–QA29, QA32 (lihat `docs/04-acceptance.md`).

## 3. Di luar R1 (deferred)

| Kebutuhan | Alasan |
|---|---|
| P09 lembur/on-call | Modul perluasan; menunggu keputusan kompensasi |
| P10 reimbursement, P11 pinjaman | Finance; bukan fondasi R1 |
| P12–P14 payroll, slip, laporan payroll | Menunggu A05, formula legal, golden fixtures |
| P15 aset, P16 lifecycle | Modul perluasan |
| P17 produktivitas/konten | Modul perluasan |
| P19 report builder, P20 integrasi | Modul perluasan |
| Mobile Flutter M01–M07 | Kanal berikutnya; API `/api/v1` disiapkan setelah web stabil |
| GPS/biometrik/offline sync | Belum disetujui |
| Dark mode | Design system masih light mode |

## 4. Pengguna dan peran minimum

| Peran | Kebutuhan R1 |
|---|---|
| Admin/HR | Master organisasi, karyawan, kebijakan cuti, absensi, audit |
| Atasan/Approver | Melihat dan memutuskan pengajuan sesuai assignment |
| Karyawan | Melihat profil sendiri, absensi sendiri, mengajukan cuti |
| Auditor (opsional) | Melihat audit metadata sesuai izin |

Matriks izin final adalah A04. Jangan menganggap nama role Talenta sebagai
matriks permission.

## 5. Alur end-to-end yang harus terbukti

1. HR login → membuat/mengubah karyawan → assignment efektif.
2. HR membuat kebijakan cuti → karyawan mendapat account/balance.
3. Karyawan mengajukan cuti → approver melihat → approve/reject → saldo dan
   ledger berubah tepat sekali.
4. HR mencatat/mengoreksi absensi → periode lock menolak koreksi.
5. Setiap aksi menghasilkan audit; job/queue terlihat statusnya.
6. Percobaan lintas tenant, self-approval, dan approve ganda ditolak.

## 6. Definisi sukses R1

- Semua acceptance R1 di `docs/04-acceptance.md` pass atau deferred eksplisit.
- Test negatif tenant/authorization/idempotency lulus di MySQL.
- UAT HR untuk alur cuti dan absensi disetujui.
- Tidak ada klaim payroll/mobile.
- Migration fresh dan upgrade rehearsal lulus.
- Tidak ada secret/PII di repo, log, fixture, atau screenshot.

## 7. Asumsi dan batas

- Data uji sintetis; tidak ada data produksi.
- Satu tenant awal untuk demo boleh, tetapi boundary multi-tenant tetap
  dimodelkan dan diuji dengan dua tenant sintetis.
- Jumlah tenant, email uniqueness, model membership, dan role matrix menunggu
  A03/A04.
- Target performa mengikuti A12; belum diukur.
- Pilot Python/SQLite bukan implementasi dan tidak disalin.
