# 02 — Arsitektur R1

Status: PROPOSED, mengikuti stack yang disetujui. Implementasi belum ada.

## 1. Stack

- Laravel modular monolith, PHP versi yang disetujui di T02.
- Blade + session Laravel + CSRF untuk web.
- MySQL/InnoDB, migration Laravel.
- Spatie Laravel Permission untuk role/permission; Laravel Policies untuk
  tenant, kepemilikan, atasan, dan field/action.
- Laravel Queue untuk job; outbox untuk event domain yang harus konsisten
  dengan commit.
- Storage privat untuk lampiran; download melalui controller berizin.
- API `/api/v1` dan Sanctum **ditunda** sampai fase mobile. Application service
  tetap dirancang agar bisa dipakai bersama.

## 2. Batas modul R1

| Modul | Tanggung jawab | Invariant |
|---|---|---|
| Identity & Tenancy | User, membership, tenant context, session | Tenant dari membership, bukan request |
| Organization | Branch/org unit, job, level, grade, status | Kode unik per tenant; parent satu tenant; tanpa siklus |
| Employee | Employee number, profil, assignment, private fields | Employee number unik per tenant; riwayat efektif tidak overlap |
| Attendance | Shift, schedule, event, correction, period lock | Event append-only; koreksi tidak menimpa event; lock menolak koreksi |
| Leave | Policy, account, request, ledger | Saldo = ledger; approve/cancel idempotent; tidak negatif jika dilarang |
| Approval | Rule, step, decision, delegation | Hanya approver aktif; self-approval ditolak; satu keputusan per step |
| Audit/Queue | Audit event, outbox, job status, file metadata | Audit append-only; event setelah commit; file private/scan |

## 3. Alur request web

```text
Browser
  -> routes/web.php
  -> Controller (tipis)
  -> FormRequest (validasi)
  -> Policy (otorisasi tenant/ownership/role)
  -> Application Service / Domain Action
  -> DB transaction (domain + ledger + audit + outbox)
  -> Redirect/Blade response
```

Controller tidak berisi query kompleks atau perhitungan saldo. Blade tidak
mengambil data langsung dari model; controller/service menyiapkan view data.

## 4. Struktur folder target

```text
backend/
├─ app/
│  ├─ Http/
│  │  ├─ Controllers/Web/
│  │  ├─ Requests/
│  │  └─ Middleware/
│  ├─ Models/
│  ├─ Policies/
│  ├─ Domain/
│  │  ├─ Employee/Actions/
│  │  ├─ Attendance/Actions/
│  │  ├─ Leave/Actions/
│  │  └─ Approval/Actions/
│  ├─ Services/
│  │  ├─ Audit/
│  │  └─ Files/
│  ├─ Jobs/
│  └─ Notifications/
├─ database/
│  ├─ migrations/
│  ├─ factories/
│  └─ seeders/
├─ resources/
│  ├─ css/tokens.css
│  ├─ css/app.css
│  └─ views/
│     ├─ layouts/
│     ├─ components/
│     ├─ employees/
│     ├─ organization/
│     ├─ attendance/
│     ├─ leave/
│     └─ approvals/
├─ routes/web.php
└─ tests/
   ├─ Unit/
   ├─ Feature/
   └─ Integration/
```

## 5. Tenancy

- Semua tabel domain memiliki `tenant_id`.
- Tenant aktif dihitung dari membership user, bukan dari parameter request.
- Query memakai scope tenant; raw query dan job wajib mengulang scope.
- FK komposit `(tenant_id, id)` dipertimbangkan untuk menjaga konsistensi.
- MySQL tidak memiliki RLS; pertahanan = scope query + Policy + constraint +
  test negatif lintas tenant.
- Cache permission harus di-reset saat tenant/user berubah.

## 6. State machine R1

### Leave request

```text
Draft -> Submitted -> AwaitingApproval -> Approved
                                      -> Rejected
Draft/Submitted/AwaitingApproval -> Cancelled (sesuai policy)
Approved -> Reversed (compensating ledger, bukan edit)
```

### Approval

```text
Pending -> Approved | Rejected
Pending -> Cancelled (request dibatalkan)
Expired delegate tidak boleh memutuskan.
```

### Attendance correction

```text
Draft -> Submitted -> Approved | Rejected
Approved -> Applied (event koreksi baru, event asli tetap)
```

## 7. Konsistensi dan error

- Mutasi saldo/approval memakai transaksi dan row lock/version check.
- Idempotency: unique business event key untuk ledger; form submit guard;
  retry mengembalikan hasil yang sama, bukan efek ganda.
- Error API/HTML dibedakan: validation 422, unauthorized 403, not found 404,
  conflict/stale 409, server 500. Blade menampilkan error per field + ringkasan.
- Waktu UTC; tanggal kerja date; timezone tenant untuk tampilan dan cuti.
- Uang (jika ada di R1, mis. reimbursement tidak ada) memakai decimal.

## 8. Async dan audit

- Perubahan domain dan outbox ditulis dalam transaksi yang sama.
- Worker membaca outbox, mengirim notifikasi, mencatat status/retry.
- Audit mencatat actor, tenant, action, entity, outcome, correlation; tanpa
  token/password/body mentah/PII sensitif.
- Job queue memiliki status queued/running/succeeded/failed dan retry terkontrol.

## 9. Non-goals R1

Payroll, mobile, API publik, integrasi eksternal, report builder, aset,
reimbursement, pinjaman, lifecycle, GPS/biometrik, offline sync, dark mode.
