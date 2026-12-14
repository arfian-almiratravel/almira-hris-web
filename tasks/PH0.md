# PH0 — Keputusan dan persiapan

Tujuan fase: scope, toolchain, dan data dictionary cukup jelas untuk mulai
coding tanpa menebak. **Jangan membuat kode aplikasi di fase ini.**

## T01 — Sahkan scope dan acceptance R1

- **Status awal:** in progress (scope R1 sudah disetujui pengguna; acceptance
  matrix masih draft).
- **Deliverable:** `docs/00-scope.md` dan `docs/04-acceptance.md` ditinjau;
  scope register memetakan P01–P08/P18 dan W01–W06/W13 ke R1/deferred.
- **Dependensi:** tidak ada.
- **Langkah:**
  1. Cocokkan setiap requirement R1 dengan acceptance dan test.
  2. Tandai yang deferred secara eksplisit.
  3. Minta persetujuan HR/QA untuk acceptance cuti/absensi.
  4. Catat keputusan di `docs/01-decisions.md` A01.
- **Acceptance:** tidak ada requirement R1 tanpa acceptance; out-of-scope
  tertulis; A01 approved.
- **Bukti:** dokumen scope/acceptance yang disetujui + catatan review.
- **Out of scope:** memilih role matrix final (A04), payroll.

## T02 — Verifikasi toolchain dan delivery feasibility

- **Deliverable:** matriks versi dan keputusan A02 diperbarui.
- **Dependensi:** T01.
- **Langkah:**
  1. Jalankan `scripts/setup.ps1`; catat versi PHP, Composer, MySQL, Node, npm,
     Git, browser.
  2. Tentukan versi Laravel/PHP/MySQL/Node yang masih didukung dan kompatibel.
  3. Periksa akses repo, CI, dan kemampuan build aset.
  4. Catat yang belum ada beserta pemilik/aksi, bukan dianggap lulus.
- **Acceptance:** versi terpasang tercatat; versi target dipilih; tidak ada
  asumsi toolchain yang tidak diverifikasi.
- **Bukti:** output versi, tabel kompatibilitas, keputusan A02.
- **Out of scope:** install production/hosting; signing mobile.

## T03 — Sahkan data dictionary dan invariant

- **Deliverable:** `docs/03-data-dictionary.md` final untuk R1 + invariant matrix.
- **Dependensi:** T01.
- **Langkah:**
  1. Review tabel R1: PK/FK, nullable, unique, tenant scope, tipe uang/waktu.
  2. Putuskan A03 (identity/membership/PK/email), A04 (role/approval),
     A06 (absensi), A07 (cuti), A08 (storage/queue) yang memblokir schema.
  3. Tentukan state transition cuti/approval/attendance correction.
  4. Tandai tabel/field yang ditunda (payroll dll.).
- **Acceptance:** setiap tabel R1 punya kolom/kunci/constraint; invariant
  lintas tabel tertulis; tidak ada blocker schema yang belum diputuskan.
- **Bukti:** dictionary yang disetujui + ERD + daftar keputusan.
- **Out of scope:** DDL migration final (T05), data riil.

## Exit gate PH0

- T01–T03 `accepted`.
- A01/A02 clear; A03/A04/A06/A07/A08/A10 minimal diputuskan untuk R1.
- Tidak ada task PH1 yang dimulai dengan blocker keputusan.
