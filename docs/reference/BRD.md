# BRD — rekonstruksi HRIS Almira

Revisi 9 Desember 2026. Bisnis tetap rancangan untuk review; stack disetujui: Laravel/Blade/MySQL, Flutter Android/iOS, satu backend bersama, Sanctum + Spatie Permission + Policies. Tujuan: aturan bisnis dan akses konsisten lintas kanal. Lihat [keputusan stack](technical/10-approved-stack.md). Implementasi Laravel/Flutter belum dimulai.

## 1. Tujuan dan dasar
Menyediakan sistem HRIS independen yang mendukung data karyawan, kehadiran, cuti, lembur, reimbursement dan payroll dengan kontrol akses, persetujuan serta jejak audit. Referensi perilaku berasal dari sesi Talenta tenant Almira Berkah Abadi, bukan source backend. Observasi diberi kode E di `evidence/observations.md`. Semua target bisnis, prioritas, indikator dan proses masa depan di dokumen ini **PROPOSED**, bukan komitmen pengguna yang sudah disahkan.

## 2. Pemangku kepentingan
| Peran bisnis usulan | Tanggung jawab | Keputusan yang diperlukan |
|---|---|---|
| Pemilik perusahaan | Sponsor, anggaran, penerimaan risiko | Scope, tahap rollout, pemilik data |
| HR administrator | Master karyawan, kebijakan, lifecycle | Data wajib, struktur organisasi, alur cuti |
| Atasan/approver | Review pengajuan dalam scope | Routing, delegasi, SLA persetujuan |
| Payroll administrator | Komponen, cutoff, kalkulasi dan koreksi | Formula, pembulatan, tarif efektif |
| Finance | Reimbursement, rekonsiliasi/disbursement | Maker-checker, bank, jurnal |
| Karyawan | Profil pribadi, pengajuan, payslip | Akses ESS dan notifikasi |
| IT/operator | Deploy, pemulihan, keamanan | Hosting, RPO/RTO, retensi |

Admin, Employee, Super Admin merupakan nama role yang terlihat (E44); pembagian tugas di atas bukan hasil pemeriksaan permission ketiganya.

## 3. Kebutuhan bisnis dan bukti
| ID | Kebutuhan | Bukti | Ukuran penerimaan usulan |
|---|---|---|---|
| B01 | Satu sumber master karyawan dan riwayat pekerjaan | E02,E38,E49 | Identitas unik per tenant, perubahan efektif-tertanggal dan dapat diaudit |
| B02 | Pengelolaan kehadiran, jadwal, cuti dan lembur | E08–E14,E39–E41,E48 | Setiap perubahan saldo/durasi dapat ditelusuri ke transaksi |
| B03 | Pengajuan dan persetujuan yang dapat dipertanggungjawabkan | E08,E15,E43 | Semua keputusan menyimpan aktor, waktu, alasan dan versi alur |
| B04 | Penggajian konsisten dan dapat direkonsiliasi | E17–E24,E42,E47 | Hasil cocok dengan golden cases yang disetujui payroll |
| B05 | Pengelolaan benefit dan pinjaman | E15,E16,E46 | Klaim tidak dibayar ganda; cicilan cocok dengan saldo |
| B06 | Transparansi operasional dan pelaporan | E31–E35,E49 | Report dibatasi role; pekerjaan latar belakang memiliki status |
| B07 | Kontrol akses dan pemisahan data | E43,E44 | Seluruh akses lintas tenant ditolak dalam pengujian negatif |
| B08 | Pengelolaan lifecycle dan aset perusahaan | E03–E07,E27–E30,E34,E50 | Checklist serah terima, assignment aset dan dokumen terlacak |

## 4. Tahapan lingkup usulan
1. **Fondasi:** autentikasi, tenant, role/scope, organisasi, karyawan, audit, lampiran dan job queue.
2. **Time & ESS:** shift/schedule, attendance, kebijakan cuti, saldo ledger, request, approval, delegasi dan notifikasi.
3. **Finance & payroll:** reimbursement, loan, komponen efektif-tertanggal, snapshot payroll, review/lock/payslip. Aktivasi setelah formula dan golden cases disahkan.
4. **Lifecycle & productivity:** onboarding/offboarding, manpower, assets, announcements, files, tasks/forms/document templates, report builder.
5. **Integrasi:** konektor eksternal sesuai kebutuhan nyata. Recruitment, LMS, performance, mobile/geolocation serta integrasi bank/machine belum dianalisis menyeluruh.

## 5. Alur bisnis target
**Hire-to-record:** HR membuat draft → validasi identitas → data pekerjaan efektif → konfigurasi payroll → review → invite. E38 hanya membuktikan nama empat tahap, bukan semua perilaku transisi.

**Request-to-decision:** karyawan memilih kebijakan/tanggal → sistem menghitung eligibility/durasi → submit → approver sesuai scope → approve/reject → ledger saldo dan notifikasi. Tahap transaksi akhir merupakan desain, belum dieksekusi pada target.

**Attendance-to-pay:** jadwal dan log hadir → koreksi dengan approval → cutoff snapshot → hitung payroll → review exception → finalisasi → publish payslip → disbursement terpisah → rekonsiliasi. Pemisahan finalisasi dan pembayaran diusulkan untuk menghindari pembayaran duplikat.

**Expense-to-settlement:** request + lampiran → verifikasi limit/taxability → approval → disbursement/payroll → settlement → audit. Konfigurasi benefit teramati di E46; integrasi pembayaran belum diverifikasi.

## 6. Migrasi dan kesinambungan
PROPOSED: daftar sumber dan pemilik data; ekstraksi yang disetujui; mapping kode; deduplikasi; muat master sebelum transaksi; rekonsiliasi headcount, saldo cuti/pinjaman dan payroll; parallel run; freeze/cutover; rollback terencana. Bukti produksi tidak digunakan sebagai seed pengembangan. Volume, periode historis dan mekanisme ekspor belum ditentukan.

## 7. Indikator keberhasilan
Target angka ditetapkan saat discovery bisnis: kelengkapan master; durasi approval; persentase koreksi attendance; waktu penyelesaian payroll; selisih rekonsiliasi; keberhasilan restore. Kriteria keras yang diusulkan: nol akses lintas tenant dan nol pembayaran ganda pada suite penerimaan, seluruh finalisasi payroll dapat direproduksi dari snapshot yang sama.

## 8. Keputusan terbuka dan sign-off
Pemilik bisnis perlu menetapkan scope MVP, entitas legal/cabang, pemilik formula PPh21/BPJS/THR/PKWT, approval matrix, retensi, lokasi hosting, recovery target dan integrasi. Dokumen dianggap disetujui setelah HR, payroll, finance dan sponsor menyetujui kebutuhan serta pengecualian tertulis; belum ada sign-off pada paket ini.
