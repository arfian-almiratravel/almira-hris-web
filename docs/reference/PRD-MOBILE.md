# PRD Mobile — Almira HRIS

Tanggal: 9 Desember 2026. Status: perencanaan, aplikasi Flutter belum diimplementasikan. Stack disetujui; lingkup awal mobile dan kriteria rinci tetap usulan untuk penerimaan produk.

## 1. Rujukan dan batas dokumen
[PRD.md](PRD.md) adalah sumber utama kebutuhan P01–P20, validasi, state machine, konsistensi, target nonfungsional dan gerbang penerimaan. Dokumen ini merinci kanal mobile dan tidak menduplikasi aturan payroll/cuti. Konflik diselesaikan di PRD induk terlebih dahulu. Perubahan lintas kanal ditinjau bersama [PRD Website](PRD-WEBSITE.md).

Rujukan: [keputusan stack dan task S01–S08](technical/10-approved-stack.md), [keamanan](technical/05-security.md), [kontrak API parsial](technical/openapi.yaml). Bukti UI desktop belum menjadi desain layar mobile; kontrak API belum lengkap untuk seluruh kebutuhan di sini.

## 2. Tujuan, pengguna dan teknologi
Memberikan layanan mandiri bagi Karyawan dan persetujuan bagi Atasan sesuai izin, dari satu basis kode Flutter untuk Android/iOS. Backend Laravel dan MySQL sama dengan website. Tidak ada backend mobile terpisah atau akses database langsung dari perangkat.

Mobile mengakses HTTPS API `/api/v1` dengan token Sanctum per perangkat. Spatie mengelola permission; Policies memeriksa tenant, kepemilikan dan relasi atasan di server. Token abilities tidak menggantikan permission. Flutter menampilkan hasil backend dan tidak menghitung payroll final atau menentukan hak akses sendiri.

## 3. Lingkup tahap awal usulan
Prioritas bisnis tetap mengikuti PRD induk. Pemetaan di bawah membatasi fungsi mobile, bukan menyalin semua kemampuan admin website.

| ID mobile | Rujukan induk | Lingkup awal | Kriteria penerimaan |
|---|---|---|---|
| M01 | P01 | Login, logout dan sesi perangkat | Token disimpan aman; expiry/revokasi ditangani; logout mencabut token perangkat; akun/membership nonaktif ditolak |
| M02 | P02–P03 | Profil sendiri | Hanya field berizin ditampilkan; tambah karyawan, undangan dan perubahan master bukan lingkup awal; hak edit profil perlu keputusan bisnis |
| M03 | P05 | Absensi dan riwayat sendiri | Waktu/tanggal kerja mengikuti backend; pengiriman berulang tidak menghasilkan event ganda; koreksi mengikuti kebijakan server; metode pencatatan final masih perlu dipilih |
| M04 | P06–P07 | Saldo dan pengajuan cuti | Saldo dibaca dari backend; validasi, lampiran dan pembatalan mengikuti PRD induk; kegagalan jaringan tidak ditampilkan sebagai berhasil |
| M05 | P08 | Persetujuan sesuai assignment | Hanya permintaan yang berhak diakses ditampilkan; self-approval ditolak sesuai kebijakan; versi usang/keputusan yang sudah diproses memicu pembaruan data |
| M06 | P14 | Slip gaji sendiri | Hanya slip yang dipublikasikan dapat dibuka; unduhan tetap memeriksa akses; tidak ada pencarian slip karyawan lain |
| M07 | P18 | Notifikasi dan status proses | Daftar notifikasi berscope; membuka detail memeriksa ulang izin; push, jika digunakan, tidak memuat gaji/token/data pribadi sensitif |

## 4. Lingkup lanjutan dan keputusan terbuka
Pengajuan lembur/piket (P09), reimbursement (P10), pinjaman (P11), aset (P15), lifecycle (P16) dan konten (P17) merupakan kandidat lanjutan, belum komitmen rilis mobile awal. Administrasi master (P04), proses payroll/compliance (P12–P13), laporan massal/integrasi (P19–P20) ditempatkan pada website terlebih dahulu. Tidak adanya menu mobile tidak menghilangkan kebutuhan backend yang melayani kedua kanal.

GPS, biometrik, kamera untuk verifikasi kehadiran, offline mutation/sync, penyedia push, minimum OS, pengelolaan multi-perangkat dan perubahan profil mandiri perlu keputusan terpisah. Tidak meminta izin lokasi/kamera tanpa fitur dan tujuan yang disetujui. Model multi-tenant tetap mengikuti backend; jika tenant switch disediakan, token/konteks/cache tidak boleh membawa akses tenant lama.

## 5. Alur dan keadaan jaringan
Contoh: login → baca profil/saldo → ajukan cuti → tampilkan status dari server → atasan memutuskan lewat web atau mobile → baca status/saldo terbaru. Retry menggunakan identitas permintaan yang sama sesuai kontrak idempotency. Timeout setelah submit tidak berarti gagal maupun berhasil; aplikasi merekonsiliasi hasil sebelum mengulang mutasi.

Tampilkan loading, kosong, validasi, akses ditolak, sesi berakhir, konflik dan gangguan jaringan secara berbeda. Saat offline jangan mengklaim transaksi tersimpan di server. Antrean mutasi offline bukan lingkup awal sampai desain sinkronisasi disetujui. Notifikasi dan cache bukan sumber kebenaran status.

## 6. Keamanan dan kontrak API
- Token menggunakan secure storage perangkat, bukan log/analytics atau penyimpanan teks biasa. Logout menghapus token lokal dan data sensitif lokal serta meminta revokasi backend; jika jaringan gagal, jangan mengklaim revokasi server berhasil.
- Data slip/gaji tidak disimpan permanen secara default; kebijakan cache, unduh dan retensi perlu dirinci. Tautan notifikasi selalu melewati autentikasi dan pemeriksaan akses.
- API menyediakan resource/aksi, field allowlist, pagination, error terstruktur, version check dan idempotency. Respons kehilangan izin harus segera tercermin pada UI.
- Endpoint contoh profil, cuti, persetujuan dan slip harus diselaraskan dengan OpenAPI sebelum implementasi Flutter. Login/logout, lifecycle token, absensi, notifikasi dan unduhan masih memerlukan kontrak rinci; tidak dianggap sudah tersedia.

## 7. Pengalaman pengguna dan penerimaan
**Acuan visual ditetapkan 10 Desember 2026:** [DESIGN_SYSTEM.md](DESIGN_SYSTEM.md). Terjemahkan token yang sama ke Flutter ThemeData/ColorScheme/TextTheme dan ThemeExtension sesuai kebutuhan; CSS bukan kode yang dijalankan Flutter. Pertahankan warna, Inter, hierarki angka, spacing, radius dan state; sesuaikan ukuran ke logical pixels, text scaling, safe area dan pola navigasi mobile. Target sentuh minimal 48 logical pixels sebagai baseline mobile. Hormati pengaturan reduced motion platform. Light mode dahulu; dark mode perlu desain terpisah. Penerimaan mencakup kontras aktual, pembesaran teks, pembaca layar, loading/error/disabled, serta uji Android/iOS; lihat [UI-SPEC.md](UI-SPEC.md).

Navigasi usulan: Beranda, Kehadiran, Pengajuan, Persetujuan (jika berizin), Profil; penempatan slip/notifikasi perlu desain layar. Gunakan target sentuh yang layak, label pembaca layar, dukungan pembesaran teks dan status yang tidak hanya dibedakan warna. Tanggal/uang konsisten dengan website dan zona waktu organisasi.

Penerimaan wajib: uji M01–M07 pada Android/iOS; token expired/revoked, akun nonaktif, akses lintas tenant, kehilangan jaringan, submit ganda dan hasil persetujuan serentak; hasil bisnis cocok dengan website. Target performa API mengikuti PRD induk; target startup/render, perangkat minimum dan kondisi jaringan uji belum ditentukan.

## 8. Build, rilis dan dependensi
S03–S05 menyediakan autentikasi, otorisasi dan kontrak API. S06 membangun Flutter, S07 membuktikan build/signing/distribusi Android dan iOS, S08 menguji kesetaraan kanal serta operasional. Build iOS memerlukan macOS/Xcode; distribusi App Store memerlukan akun Apple Developer. Signing, akun store, metode distribusi internal/produksi, kebijakan privasi dan penerimaan pengguna harus tersedia sebelum rilis.

Penanggung jawab dan tenggat belum ditetapkan. Backend dan aplikasi mobile harus memiliki strategi kompatibilitas versi sebelum pembaruan dipublikasikan. Dokumen ini bukan bukti build atau fitur selesai.
