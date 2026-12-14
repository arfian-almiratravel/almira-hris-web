# PRD Website — Almira HRIS

Tanggal: 9 Desember 2026. Status: perencanaan, belum implementasi Laravel. Stack disetujui; rincian fitur dan kriteria penerimaan tetap usulan sesuai PRD induk.

## 1. Rujukan dan batas dokumen
[PRD.md](PRD.md) adalah sumber utama kebutuhan P01–P20, aturan bisnis, validasi, state machine, konsistensi, target nonfungsional dan gerbang penerimaan. Dokumen ini merinci kanal website, bukan menggantikan PRD induk. Jika ada konflik, perbarui keputusan pada PRD induk sebelum mengubah turunannya. Perubahan lintas kanal harus ditinjau bersama [PRD Mobile](PRD-MOBILE.md).

Rujukan lain: [keputusan stack](technical/10-approved-stack.md), [UI-SPEC](UI-SPEC.md), [keamanan](technical/05-security.md), [kontrak API parsial](technical/openapi.yaml). Screenshot referensi bukan bukti aplikasi baru telah dibuat.

## 2. Tujuan, pengguna dan teknologi
Website menjadi pusat pengelolaan HR, organisasi, kehadiran, cuti, payroll dan laporan. Pengguna: Admin, HR, Finance/Payroll, Atasan dan Karyawan sesuai izin. Pemisahan payroll preparer/reviewer serta Auditor mengikuti matriks yang disetujui pemilik proses.

Laravel Blade untuk antarmuka; session Laravel dan CSRF untuk login serta mutasi browser. Laravel + MySQL merupakan backend/database bersama mobile. Spatie Permission mengelola izin tindakan, Policies mengatur akses data. Controller web menggunakan application services bersama API, tanpa keharusan memanggil API lewat HTTP ke dirinya sendiri. Menyembunyikan tombol tidak menggantikan pemeriksaan server.

## 3. Lingkup website dan pemetaan kebutuhan
Semua prioritas P01–P20 diwarisi dari PRD induk; pembagian kanal tidak mengubah prioritas atau menyatakan seluruh fitur masuk rilis pertama.

| ID web | Rujukan induk | Lingkup website | Penerimaan khusus website |
|---|---|---|---|
| W01 | P01 | Login, logout, konteks tenant dan akses | Session dirotasi saat login; CSRF aktif; membership nonaktif ditolak; pergantian tenant tidak membawa izin/data tenant sebelumnya |
| W02 | P02–P03 | Direktori, detail dan tambah karyawan | Filter/sort/pagination server-side; wizard menampilkan error per field; undangan hanya pada tindakan eksplisit |
| W03 | P04 | Struktur organisasi dan master | Referensi yang sudah dipakai diarsipkan sesuai aturan; riwayat efektif tidak merusak payroll lama |
| W04 | P05 | Absensi, jadwal dan koreksi | Tanggal/zona waktu kerja jelas; periode terkunci tidak dapat diubah lewat form maupun request langsung |
| W05 | P06–P07 | Kebijakan, saldo dan pengajuan cuti | Saldo berasal dari server; lampiran mengikuti PRD induk; submit gagal tidak menghasilkan pengajuan parsial |
| W06 | P08 | Daftar dan keputusan persetujuan | Hanya assignment berizin tampil; keputusan ganda tidak menggandakan perubahan saldo; konflik data ditampilkan |
| W07 | P09 | Lembur dan piket | Validasi durasi, konflik, kebijakan dan sumber kompensasi dilakukan backend |
| W08 | P10–P11 | Reimbursement dan pinjaman | Persetujuan dibedakan dari pembayaran; cicilan dan penyesuaian tercatat dalam audit |
| W09 | P12–P13 | Payroll, compliance dan kompensasi | Kalkulasi, review, finalisasi dan publikasi terpisah; reviewer bukan pembuat; aturan hukum membutuhkan validasi pemilik payroll |
| W10 | P14 | Slip gaji dan laporan | Karyawan hanya melihat slip sendiri yang dipublikasikan; unduhan/ekspor memeriksa izin saat digunakan |
| W11 | P15–P16 | Aset dan siklus karyawan | Riwayat penugasan, onboarding/offboarding dan pemilik tugas terlihat sesuai scope |
| W12 | P17 | Produktivitas, form dan konten | Versi form/template serta status publikasi eksplisit; dokumen privat secara default |
| W13 | P18 | Audit dan pekerjaan latar belakang | Status job serta kegagalan dapat ditelusuri; log tidak mengekspos token atau data pribadi sensitif |
| W14 | P19–P20 | Pembuat laporan dan integrasi | Ekspor mengikuti field permission; koneksi baru dinyatakan berhasil setelah verifikasi, bukan sekadar label aktif |

## 4. Pengalaman pengguna
**Acuan visual ditetapkan 10 Desember 2026:** [DESIGN_SYSTEM.md](DESIGN_SYSTEM.md). Terapkan token warna, Inter, spacing, radius, tipografi angka dan state komponen melalui CSS variables serta komponen Blade reusable. Near-black adalah tombol utama default; burnt orange aksen selektif. Light mode menjadi cakupan awal. Pilihan library CSS/icon/chart belum ditetapkan oleh design system. Checklist visual dan aksesibilitas harus diverifikasi pada halaman nyata, termasuk tabel, form, dialog dan error state; lihat [UI-SPEC.md](UI-SPEC.md).

Layout responsif desktop/tablet dengan sidebar, identitas akun/tenant, breadcrumb dan navigasi berbasis izin. Website pada browser ponsel tetap kanal web, bukan pengganti aplikasi Flutter. List menyediakan pencarian, filter, pagination, empty state dan error state. Form menjaga input saat validasi gagal, menampilkan proses simpan, dan mencegah submit ganda tanpa mengandalkan tombol saja.

Label, keyboard navigation, fokus modal dan pesan error mengikuti aksesibilitas PRD induk. Nilai uang mencantumkan mata uang; tanggal kerja mengikuti zona waktu organisasi. Data gaji tidak dikirim dalam analytics atau cache publik.

## 5. Alur lintas kanal
Pengajuan cuti dari Flutter harus muncul pada daftar persetujuan website sesuai izin. Keputusan website memperbarui status dan saldo yang dibaca mobile. Website dan mobile memakai transaksi, validasi dan aturan pembatalan yang sama. Notifikasi bukan sumber status otoritatif; status selalu dibaca kembali dari backend.

## 6. Dependensi dan penerimaan rilis
- S01–S02: fondasi Laravel/Blade/MySQL dan pemindahan model/transaksi pilot.
- S03–S04: session/Sanctum, Spatie, Policies, tenant isolation dan pemisahan tugas.
- S05/S08: kontrak API bersama, konsistensi kedua kanal dan operasional.
- Uji penerimaan: alur W01–W14 sesuai lingkup rilis terpilih, akses negatif, CSRF/session, transaksi serentak, idempotency, aksesibilitas, backup/restore dan gerbang PRD induk.
- Penanggung jawab, tenggat, browser minimum, deployment dan lingkup rilis pertama belum ditetapkan. Target performa mengikuti PRD induk dan belum diukur.

## 7. Status implementasi
Pilot Python/SQLite adalah referensi perilaku, bukan implementasi website Laravel. Dokumen ini tidak mengubah status task menjadi selesai; implementasi dan penerimaan dicatat terpisah pada pelacak progres.
