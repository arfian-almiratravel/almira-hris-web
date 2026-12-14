# Gap register dan cakupan

Status paket: baseline observasi dan rancangan awal, bukan reverse engineering lengkap. Pembaruan 9 Desember 2026: stack telah disetujui; gap baru S01–S08 ada di [rencana transisi](technical/10-approved-stack.md). Fondasi Laravel/Blade/MySQL, Sanctum/Spatie/Policies, API mobile, Flutter dan build Android/iOS belum diimplementasikan. Pilot Python/SQLite tersedia terpisah; G12 historis bukan bukti bahwa tidak ada pilot. Versi paket, provider, penanggung jawab dan tenggat belum ditetapkan.

| ID | Gap | Dampak | Cara menutup |
|---|---|---|---|
| G01 | Source/backend/database asli tidak tersedia | Tidak dapat mengklaim schema atau deployment Talenta | Akses artefak berizin atau tetap bangun arsitektur independen |
| G02 | Satu akun/tenant | Permission matrix aktual tidak terbukti | Akun uji HR/employee/approver/payroll dengan data sintetis |
| G03 | Mutation belum dieksekusi | Validasi server dan side effects unknown | Sandbox untuk submit/approve/reject/cancel/import/payroll |
| G04 | 68 screenshot viewport, termasuk dua bagian bawah halaman dan sebagian loading/overlay | Belum seluruh panjang layar/state | Full scroll sequence, subtab/dialog capture, review visual |
| G05 | S050–S064 belum semua ditranskripsi | Detail tambahan belum bisa dijadikan requirement observed | Review PNG dan recapture DOM terstruktur |
| G06 | Formula pajak/BPJS/THR/PKWT/rounding belum diverifikasi | Risiko nominal payroll salah | Golden cases, aturan resmi efektif, review payroll |
| G07 | Recruitment/LMS/performance/mobile/integrasi eksternal | Cakupan produk lintas host belum lengkap | Discovery terpisah sesuai scope yang disetujui |
| G08 | Network request/response mutasi dan error contracts tidak ditangkap | API usulan bukan API asli | Capture sandbox berizin, redaksi secrets/PII |
| G09 | Volume data, SLA, hosting dan budget belum diberikan | Sizing/cost belum dapat ditetapkan | Workshop kapasitas dan benchmark |
| G10 | Migrasi/history/retensi belum diputuskan | Cutover belum dapat dijadwalkan | Mapping, retention policy dan rekonsiliasi |
| G11 | Desain SQL/API berfokus domain inti | Belum kontrak lengkap seluruh fitur P01–P20 | Iterasi per modul dengan schema/API/UI/test bersama |
| G12 | Source aplikasi, image container dan pipeline belum dibangun | Belum ada aplikasi siap deploy | Implementasi bertahap, test, pilot, release |
| G13 | Belum UAT/parallel payroll/restore drill | Kelayakan produksi belum terbukti | Gerbang penerimaan PRD dan QA teknis |

## Interpretasi status
- **OBSERVED:** tercatat pada UI/artefak dengan referensi bukti; hanya berlaku pada waktu, akun dan state tersebut.
- **INFERRED:** interpretasi arsitektur dari assets; bukan konfirmasi backend.
- **PROPOSED:** desain rekonstruksi yang membutuhkan review/implementasi.
- **UNKNOWN:** belum ada bukti memadai; bukan berarti fitur tidak ada.

## Urutan tindak lanjut
1. Review scope dan permission matrix bersama HR/payroll/finance.
2. Sediakan sandbox dan fixture sintetis; tutup G02/G03/G06/G08.
3. Lengkapi screenshot/detail UI per prioritas modul.
4. Implementasi fondasi dan domain inti dengan tenant isolation.
5. Parallel run, rekonsiliasi, restore drill dan pilot sebelum cutover.
