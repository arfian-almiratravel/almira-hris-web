# 07 — Test Plan R1

Status: rencana. **Seluruh test aplikasi belum dijalankan** sampai kode ada.

## 1. Lapisan test

| Lapisan | Fokus | Alat target |
|---|---|---|
| Static/build | Format, analisis PHP, dependency audit, Blade asset build | Pint, PHPStan/Larastan, composer audit, npm build |
| Unit | Date/unit, policy eligibility, transition guard, serialization | PHPUnit/Pest |
| Feature | Route web, session/CSRF, Form Request, Policy, pagination, error | PHPUnit/Pest |
| MySQL integration | FK/unique, transaksi rollback, row lock, concurrent approval, outbox | MySQL test database |
| Migration | Fresh migrate, upgrade rehearsal, backfill | Artisan migrate |
| Browser/UI | Keyboard, focus, dialog, table/form state, kontras, responsive | Browser test/manual checklist |
| Security negative | Tenant/object/field access, upload, injection, log redaction | Feature + manual |
| Recovery/UAT | Restore, worker retry, HR acceptance | Drill + UAT |

## 2. Skenario minimum R1

### Auth/session

- Login valid/invalid; pesan generik; throttle.
- CSRF hilang/salah pada POST ditolak.
- Session rotation setelah login; logout mencabut.
- Membership nonaktif ditolak; tenant switch tidak membawa data lama.

### Employee/organization

- Duplicate employee number per tenant ditolak; tenant lain boleh.
- Wizard invalid required/date/email menghasilkan error per field, tidak parsial.
- Dua editor version sama: satu sukses, satu 409.
- Field sensitif tidak muncul di directory/DTO umum.
- Master terpakai tidak hard-delete; assignment effective-dated tidak overlap.

### Attendance

- Retry `client_event_id` sama menghasilkan satu event.
- Shift 22:00–06:00 waktu Asia/Jakarta menghasilkan work date dan durasi benar.
- Koreksi periode locked ditolak (bukan hanya tombol disabled).
- Event asli tidak berubah; koreksi adalah record baru.

### Leave/approval

- Draft → submit; policy/date/reason kosong ditolak server.
- Overlap/eligibility/saldo kurang ditolak; tidak ada request parsial.
- Approve final: satu debit ledger; saldo sesuai.
- Dua approval concurrent: satu sukses, satu conflict; saldo tidak negatif.
- Retry approve/cancel: satu efek; reversal hanya sekali.
- Self-approval, approver salah, step belum aktif ditolak.
- Delegasi expired ditolak.

### Audit/queue/file

- Rollback domain tidak mengirim event sukses.
- Outbox setelah commit; retry idempotent.
- Log tidak memuat token/password/NIK/body mentah.
- File >10 MB, 6 file, MIME mismatch, scan pending ditolak/tidak dapat diunduh.
- Download setelah izin dicabut ditolak.

### UI/accessibility

- Keyboard-only pada tabel/filter/modal; focus terlihat; tidak ada trap.
- Label/error terbaca screen reader; status tidak hanya warna.
- Responsive 390px, 768px, desktop; teks Indonesia tidak terpotong.
- Text scaling dan reduced motion.

## 3. Data uji

- Dua tenant sintetis A/B.
- Akun: admin, HR, manager/approver, employee, auditor opsional, user nonaktif,
  akun tanpa employee.
- Employee: aktif, terminated, transfer unit, tanpa manager.
- Shift: normal dan overnight.
- Cuti: fixed, anniversary, unlimited; saldo cukup/kurang; overlap; half-day.
- Payroll tidak dipakai di R1.
- Semua nama/email/domain `example.invalid`; tidak ada data nyata/screenshot.

## 4. Perintah target

```powershell
cd backend
php artisan test
php artisan test --filter=TenantIsolation
php artisan test --filter=LeaveApproval
.\vendor\bin\pint --test
.\vendor\bin\phpstan analyse
npm run build
```

**Jangan menjalankan test dengan database dev.** `phpunit.xml` memaksa
`APP_ENV=testing`, `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:` dan
`LOCAL_AUTH_BYPASS=false` dengan `force="true"`. Jika env dev (MySQL `almira`)
terbawa, `RefreshDatabase` dapat mengosongkan data lokal. Untuk suite MySQL,
gunakan `phpunit.mysql.xml` yang memakai database terpisah `almira_test`.

Untuk MySQL integration, gunakan database test terpisah; jangan SQLite sebagai
pengganti untuk transaksi/locking.

## 5. Definition of pass

- Pass = test dijalankan pada environment yang disebut, hasil aktual dicatat.
- `BLOCKED` = dependensi belum ada; bukan pass.
- Bug kritis/high harus ditutup dan retest sebelum task accepted.
- Jangan rerun global untuk menutupi kegagalan tanpa diagnosis.
