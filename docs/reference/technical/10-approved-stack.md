# Keputusan stack dan rencana transisi

**DISETUJUI pengguna pada 9 Desember 2026.** Keputusan arsitektur bukan bukti implementasi. Menggantikan pilihan React/TypeScript, PostgreSQL/RLS dan OIDC sebagai baseline rancangan awal. Bukti pengamatan Talenta tetap historis.

## Stack utama
- Satu backend Laravel, modular monolith. Web dan mobile berbagi application services, aturan bisnis, pemeriksaan akses dan database.
- Web Laravel Blade; autentikasi session Laravel dan proteksi CSRF.
- MySQL/InnoDB; struktur data dikelola migration Laravel berversi.
- Flutter untuk Android/iOS; akses melalui HTTPS API Laravel `/api/v1`, tanpa koneksi langsung ke database.
- Laravel Sanctum untuk token mobile per perangkat: penyimpanan aman perangkat, expiry dan revokasi. Logout dan penonaktifan akun wajib diuji.
- `spatie/laravel-permission` untuk peran/izin tindakan; Laravel Policies untuk tenant, kepemilikan data, relasi atasan dan pemisahan tugas. Token abilities bukan pengganti izin pengguna.
- Laravel Queue untuk pekerjaan latar belakang. Driver queue/cache, storage, push notification dan hosting belum dipilih; Redis bukan keputusan wajib.
- Versi PHP/Laravel/MySQL/Flutter dan paket dipilih yang masih didukung serta kompatibel saat inisialisasi, lalu dikunci. Belum ada nomor versi yang disahkan.

## Struktur implementasi
Controller Blade/API memakai application services bersama, Form Requests untuk validasi dan API Resources dengan field allowlist. Web tidak harus memanggil API melalui HTTP ke dirinya sendiri. API mewakili fitur, bukan membuka tabel generik.

Contoh endpoint yang perlu dirinci: `GET /api/v1/me`, `GET /api/v1/me/payslips`, `POST /api/v1/leave-requests`, `POST /api/v1/leave-requests/{id}/approve`. Ini contoh rencana, bukan endpoint tersedia; penamaan harus diselaraskan dengan OpenAPI sebelum implementasi Flutter.

## Hak akses
Peran awal usulan: Admin, HR, Finance/Payroll, Atasan, Karyawan; preparer/reviewer dan Auditor mengikuti kebutuhan proses. Matriks final perlu persetujuan pemilik proses. Contoh izin: `employees.update`, `leave.approve`, `payroll.finalize`.

Membership aktif dan tenant diperiksa pada setiap request, list, detail, download, ekspor dan job. MySQL tidak memiliki PostgreSQL RLS: gunakan scope query tenant, Policies, constraint/FK komposit yang sesuai dan uji negatif lintas tenant. Global scope Eloquent saja tidak cukup untuk raw query dan worker. Konfigurasi teams Spatie atau pemetaan membership diputuskan sebelum migration akses dibuat; cache izin harus mengikuti tenant dan dibersihkan saat konteks berubah. Menyembunyikan tombol bukan otorisasi. Self-approval payroll tetap ditolak walaupun seseorang memegang dua role.

## Mobile dan rilis
Lingkup awal usulan: profil sendiri, absensi, cuti, persetujuan sesuai izin, slip gaji dan notifikasi. Offline sync, GPS/biometrik, minimum OS dan provider push belum disepakati. Build iOS membutuhkan macOS/Xcode dan distribusi App Store membutuhkan akun Apple Developer; signing dan distribusi perlu diverifikasi.

## Task transisi, belum diimplementasikan
| ID | Pekerjaan | Kriteria selesai |
|---|---|---|
| S01 | Fondasi Laravel/Blade/MySQL | Aplikasi berjalan dan migration berhasil pada MySQL bersih |
| S02 | Port model dan transaksi pilot | Employee, attendance, leave ledger, payroll dan audit; invariants/rollback diuji pada MySQL |
| S03 | Session web dan Sanctum | Login/logout, expiry, revokasi perangkat dan akun nonaktif teruji |
| S04 | Spatie, Policies dan tenancy | Matriks izin, isolasi tenant dan larangan self-approval teruji pada web/API/worker |
| S05 | Kontrak API `/api/v1` | Endpoint mobile, field, validasi, pagination, error dan idempotency terdokumentasi serta diuji |
| S06 | Flutter tahap awal | Lingkup mobile disepakati, diimplementasikan melalui API bersama, token tersimpan aman |
| S07 | Build Android/iOS | Build, signing, uji perangkat dan distribusi dibuktikan |
| S08 | Kesetaraan kanal dan operasional | Web/mobile konsisten; queue, akses negatif, backup/restore dan deployment diuji |

Urutan: S01 → S02/S03 → S04/S05 → S06 → S07/S08. Penanggung jawab dan tenggat belum ditetapkan.

## Artefak lama
`schema.sql` adalah DDL PostgreSQL historis, **bukan migration MySQL**. RLS, GUC, fungsi/trigger dan tipe khusus harus dirancang ulang. `technical/.env.example` adalah konfigurasi historis, bukan konfigurasi Laravel siap pakai. OpenAPI masih parsial. Pilot `../../almira-hris-codebase` tetap Python/SQLite; kode dan tujuh tesnya referensi perilaku, bukan bukti Laravel selesai. Arsip ZIP dan checksum paket 5 Desember adalah snapshot lama, tidak mewakili revisi ini.
