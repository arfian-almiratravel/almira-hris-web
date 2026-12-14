# 06 — Security dan Authorization R1

Status: PROPOSED. Mengacu pada `technical/05-security.md` dan stack yang disetujui.
Matriks role final adalah A04.

## 1. Authentication web

- Laravel session + CSRF untuk semua mutasi browser.
- Cookie Secure, HttpOnly, SameSite=Lax/Strict; rotasi session saat login.
- Idle timeout dan absolute TTL sesuai A10 (rekomendasi 8 jam / 12 jam).
- Throttle login; pesan error generik; jangan membocorkan email terdaftar.
- Akun/membership nonaktif ditolak pada setiap request.
- Logout mencabut session; session lama tidak dapat dipakai ulang.
- Reset password memakai token sekali pakai; invitation hanya aksi eksplisit.

## 2. Authorization

- Spatie Permission untuk role/permission tindakan.
- Laravel Policy untuk tenant, ownership, atasan, field, dan aksi.
- Menyembunyikan menu/tombol hanya UX; server tetap memeriksa.
- Self-approval ditolak server-side, termasuk jika user punya beberapa role.
- Field sensitif (NIK, NPWP, data pribadi, gaji) memakai allowlist DTO/field
  mask. Jangan mengirim nilai lalu menyembunyikan di UI.
- Permission cache mengikuti tenant/user dan di-reset saat konteks berubah.
- Job, download, export, dan raw query memeriksa ulang scope.

## 3. Tenant isolation

- Tenant aktif dihitung dari membership, bukan dari parameter request.
- Semua query domain memakai `where tenant_id = ...`; relasi juga scoped.
- FK komposit `(tenant_id, id)` dipertimbangkan untuk entity penting.
- MySQL tidak memiliki RLS; pertahanan = scope + Policy + constraint + test.
- Test negatif wajib: tenant A memakai ID tenant B pada list/detail/update/
  download/approve harus 404/403 dan tidak mengubah data.
- Worker/queue membawa tenant context yang terpercaya dan di-reset per job.

## 4. Input, output, file

- Form Request untuk validasi; allowlist field; parameterized query.
- Escaping Blade default; rich text tidak ada di R1 kecuali diputuskan.
- Upload cuti: MIME/magic allowlist, ukuran, jumlah, nama dinormalisasi,
  checksum, status scan, storage privat.
- File `scan_status != clean` tidak boleh diunduh; download melalui controller
  berizin, bukan URL publik.
- Jangan menampilkan path storage/internal ke user.

## 5. Konsistensi transaksi

- Mutasi saldo/approval memakai DB transaction + row lock/version check.
- Idempotency key + request hash + unique constraint.
- Approve/cancel berulang mengembalikan hasil sebelumnya atau conflict, bukan
  debit ganda.
- Audit dan outbox ditulis dalam transaksi domain; notifikasi setelah commit.
- Rollback tidak boleh menyisakan saldo/status/event parsial.

## 6. Audit dan logging

- Audit: tenant, actor membership, action, entity, outcome, correlation,
  timestamp UTC, nama field berubah.
- Jangan menyimpan password, token, cookie, body mentah, NIK/NPWP, atau isi
  file di audit/log.
- Log akses sensitif, role change, authorization denied, approval, dan file
  download.
- Denied action tetap dicatat walau transaksi domain dibatalkan.
- Audit append-only; bukan bukti tamper-proof terhadap DBA.

## 7. Secret dan operasi

- `.env` tidak pernah commit; `.env.example` hanya placeholder.
- Secret production melalui secret manager; jangan di repo/log/chat.
- Runtime DB least privilege; migrator terpisah.
- Backup/restore diuji sebelum produksi; RPO/RTO menunggu A12.
- Dependency audit dan static analysis masuk CI T04.

## 8. Threat ringkas

| Risiko | Kontrol |
|---|---|
| Cross-tenant IDOR | Membership + tenant scope + Policy + FK + test negatif |
| Field disclosure | DTO allowlist + field permission |
| Self-approval | Policy eksplisit + test |
| Double approval/debit | Row lock + version + idempotency + ledger key |
| CSRF/session fixation | CSRF token + rotasi session + cookie flags |
| XSS | Escaping + CSP + no unsafe HTML |
| File injection | MIME/magic + size + scan + private storage |
| SQL injection | Prepared statement + allowlist sort/filter |
| Data di log | Redaksi + no raw body/token |
| Akses download dicabut | Recheck saat download; link pendek |
