# 03 — Data Dictionary R1 (FINAL R1)

Status: **FINAL R1, disetujui 2026-12-11**. Dokumen ini bukan migration final;
DDL dibuat di T05. Keputusan A02/A03/A04/A06/A07/A08/A10 sudah **APPROVED
(R1)** di `docs/01-decisions.md`. A12 (performa/SLA) masih OPEN dan bukan
blocker schema.

## 0. Konvensi

- PK: `id` **CHAR(26) ULID** (`ascii_bin`), dibuat aplikasi (`HasUlids`).
- Semua tabel domain memiliki `tenant_id` CHAR(26) NOT NULL, **kecuali**
  `audit_events` pre-auth/failed login tanpa tenant (NULL, actor NULL).
- Setiap tabel domain memiliki unique `(tenant_id, id)`; FK komposit
  `(tenant_id, <entity>_id)` dipakai untuk relasi berisiko lintas tenant:
  employee, employment_assignment, attendance_event, attendance_correction,
  leave_account, leave_request, leave_ledger, approval_instance,
  approval_decision, file_object.
- Timestamp: `created_at`, `updated_at` DATETIME(3), disimpan UTC.
- Tanggal kerja/efektif: DATE; waktu kejadian: DATETIME(3) UTC; tampilan
  mengikuti `tenants.timezone`.
- Uang: DECIMAL(18,2) + currency CHAR(3); bukan FLOAT. R1 tidak memakai payroll.
- Enum: VARCHAR + CHECK atau lookup table; jangan enum MySQL yang sulit diubah.
- Arsip master memakai `archived_at`, bukan hard delete.
- Nama tabel snake_case plural; FK `{entity}_id`; model singular.
- Email login: `users.email` unik **global**, disimpan lowercase. Email
  employee (`employee_private.email`) opsional dan boleh berbeda.
- MySQL/InnoDB, utf8mb4. Tidak ada RLS: tenant scope + Policy + FK komposit +
  test negatif. Tanpa tenant context, query harus fail-closed (tidak ada row).

## 0.1 ERD ringkas

```mermaid
erDiagram
  TENANT ||--o{ MEMBERSHIP : has
  USER ||--o{ MEMBERSHIP : joins
  TENANT ||--o{ INVITATION : issues
  MEMBERSHIP ||--o{ MODEL_HAS_ROLE : assigned
  ROLE ||--o{ MODEL_HAS_ROLE : grants
  TENANT ||--o{ ORG_UNIT : structures
  TENANT ||--o{ EMPLOYEE : employs
  EMPLOYEE ||--o{ EMPLOYMENT_ASSIGNMENT : assigned
  EMPLOYEE ||--o{ ATTENDANCE_EVENT : records
  EMPLOYEE ||--o{ SCHEDULE_ASSIGNMENT : scheduled
  SHIFT ||--o{ SCHEDULE_ASSIGNMENT : uses
  ATTENDANCE_EVENT ||--o{ ATTENDANCE_CORRECTION : corrected_by
  TENANT ||--o{ PERIOD_LOCK : locks
  LEAVE_POLICY ||--o{ LEAVE_ACCOUNT : governs
  EMPLOYEE ||--o{ LEAVE_ACCOUNT : owns
  LEAVE_ACCOUNT ||--o{ LEAVE_REQUEST : funds
  LEAVE_ACCOUNT ||--o{ LEAVE_LEDGER : balances
  LEAVE_REQUEST ||--o{ LEAVE_LEDGER : debits
  APPROVAL_RULE ||--o{ APPROVAL_STEP : defines
  APPROVAL_RULE ||--o{ APPROVAL_INSTANCE : snapshots
  LEAVE_REQUEST ||--o{ APPROVAL_INSTANCE : routes
  APPROVAL_INSTANCE ||--o{ APPROVAL_DECISION : decided
  MEMBERSHIP ||--o{ DELEGATION : delegates
  TENANT ||--o{ FILE_OBJECT : stores
  TENANT ||--o{ AUDIT_EVENT : audits
  TENANT ||--o{ OUTBOX_EVENT : publishes
  MEMBERSHIP ||--o{ IDEMPOTENCY_RECORD : deduplicates
  TENANT ||--o{ NOTIFICATION : notifies
```

## 1. Identity dan tenancy

### `tenants`

| Kolom | Tipe | Null | Constraint / catatan |
|---|---|---|---|
| id | CHAR(26) | no | PK |
| name | VARCHAR(150) | no | |
| timezone | VARCHAR(64) | no | default `Asia/Jakarta` |
| status | VARCHAR(20) | no | active/suspended |
| created_at, updated_at | DATETIME(3) | no | |

### `users`

| Kolom | Tipe | Null | Constraint / catatan |
|---|---|---|---|
| id | CHAR(26) | no | PK |
| name | VARCHAR(150) | no | |
| email | VARCHAR(190) | no | **unique global**, lowercase |
| password | VARCHAR(255) | no | hash framework |
| status | VARCHAR(20) | no | active/inactive |
| last_login_at | DATETIME(3) | yes | |
| created_at, updated_at | DATETIME(3) | no | |

Satu user global boleh menjadi anggota beberapa tenant. User tanpa membership
tidak memiliki akses domain.

### `memberships`

| Kolom | Tipe | Null | Constraint / catatan |
|---|---|---|---|
| id | CHAR(26) | no | PK |
| tenant_id | CHAR(26) | no | FK tenants |
| user_id | CHAR(26) | no | FK users |
| employee_id | CHAR(26) | yes | FK employees; opsional |
| status | VARCHAR(20) | no | invited/active/inactive |
| joined_at | DATETIME(3) | yes | |
| created_at, updated_at | DATETIME(3) | no | |

Unique: `(tenant_id, user_id)`, `(tenant_id, employee_id)` (NULL boleh banyak).
Index: `(tenant_id, status)`. Hanya `active` yang boleh mengakses; nonaktif
mencabut session. Satu employee maksimal satu membership per tenant; re-invite
memakai baris membership yang sama (status `invited`), bukan baris baru.

### `invitations`

| Kolom | Tipe | Null | Constraint / catatan |
|---|---|---|---|
| id | CHAR(26) | no | PK |
| tenant_id | CHAR(26) | no | FK tenants |
| membership_id | CHAR(26) | no | FK memberships |
| email | VARCHAR(190) | no | lowercase |
| token_hash | CHAR(64) | no | hash token; token mentah tidak disimpan |
| status | VARCHAR(20) | no | invited/accepted/revoked/expired |
| expires_at | DATETIME(3) | no | 72 jam (A10) |
| accepted_at | DATETIME(3) | yes | |
| invited_by_membership_id | CHAR(26) | yes | FK memberships |
| created_at, updated_at | DATETIME(3) | no | |

Index: `(tenant_id, email, status)`, `token_hash` unique. Invariant service:
satu invitation `invited` per email/tenant; token_hash unique. Invitation hanya
dibuat lewat aksi eksplisit (A10). Audit create/accept/revoke.

### Tabel paket akses

- Spatie: `roles`, `permissions`, `model_has_roles`, `model_has_permissions`,
  `role_has_permissions`. **Tanpa teams mode.** Role global; assignment ke
  `memberships` (model_type membership), bukan `users`.
- Konfigurasi tipe: `model_has_roles.model_id`/`model_has_permissions.model_id`
  = CHAR(26) mengikuti ULID membership. `roles.id`/`permissions.id` juga
  **CHAR(26) ULID** agar `approval_steps.approver_role_id` konsisten; jangan
  memakai bigint default Spatie. Cache izin per membership; reset saat
  tenant/peran berubah.
- `sessions`, `password_reset_tokens`, `cache`, `jobs`, `failed_jobs` mengikuti
  migration Laravel. `sessions.user_id` = CHAR(26) mengikuti `users.id`;
  tambah `tenant_id`, `membership_id` (nullable), `authenticated_at`, dan
  `absolute_expires_at` (A10: idle 8 jam/absolute 12 jam). Jangan menduplikasi
  model akses.
- `notifications` mengikuti Laravel + `tenant_id`; `id` tetap UUID CHAR(36)
  sebagai **exception framework**, bukan ULID (lihat bagian 6).

### `tenant_settings`

| Kolom | Tipe | Null | Constraint / catatan |
|---|---|---|---|
| id | CHAR(26) | no | PK |
| tenant_id | CHAR(26) | no | FK tenants |
| key | VARCHAR(100) | no | |
| value | JSON | yes | |
| updated_at | DATETIME(3) | no | |

Unique: `(tenant_id, key)`.

## 2. Organization dan employee

### `org_units`

| Kolom | Tipe | Null | Constraint / catatan |
|---|---|---|---|
| id | CHAR(26) | no | PK |
| tenant_id | CHAR(26) | no | FK tenants |
| parent_id | CHAR(26) | yes | FK org_units; satu tenant |
| type | VARCHAR(20) | no | branch/department/division/team |
| code | VARCHAR(30) | no | unique per tenant |
| name | VARCHAR(150) | no | |
| effective_from | DATE | no | |
| effective_to | DATE | yes | |
| created_at, updated_at | DATETIME(3) | no | |
| archived_at | DATETIME(3) | yes | |

Unique: `(tenant_id, code)`. Invariant: parent satu tenant; tidak boleh siklus.

### `job_positions`

| Kolom | Tipe | Null | Constraint / catatan |
|---|---|---|---|
| id | CHAR(26) | no | PK |
| tenant_id | CHAR(26) | no | FK tenants |
| code | VARCHAR(30) | no | unique per tenant |
| name | VARCHAR(150) | no | |
| created_at, updated_at | DATETIME(3) | no | |
| archived_at | DATETIME(3) | yes | |

### `job_levels`

| Kolom | Tipe | Null | Constraint / catatan |
|---|---|---|---|
| id | CHAR(26) | no | PK |
| tenant_id | CHAR(26) | no | FK tenants |
| code | VARCHAR(30) | no | unique per tenant |
| name | VARCHAR(100) | no | |
| rank | SMALLINT | yes | urutan, bukan otorisasi |
| created_at, updated_at | DATETIME(3) | no | |
| archived_at | DATETIME(3) | yes | |

### `grades`

| Kolom | Tipe | Null | Constraint / catatan |
|---|---|---|---|
| id | CHAR(26) | no | PK |
| tenant_id | CHAR(26) | no | FK tenants |
| code | VARCHAR(30) | no | unique per tenant |
| name | VARCHAR(100) | no | |
| created_at, updated_at | DATETIME(3) | no | |
| archived_at | DATETIME(3) | yes | |

### `employees`

| Kolom | Tipe | Null | Constraint / catatan |
|---|---|---|---|
| id | CHAR(26) | no | PK |
| tenant_id | CHAR(26) | no | FK tenants |
| employee_number | VARCHAR(50) | no | unique per tenant |
| full_name | VARCHAR(150) | no | |
| status | VARCHAR(20) | no | active/inactive/terminated |
| join_date | DATE | yes | |
| end_date | DATE | yes | |
| version | INT UNSIGNED | no | optimistic lock (AC-P02-8) |
| created_at, updated_at | DATETIME(3) | no | |

Unique: `(tenant_id, employee_number)`. Index: `(tenant_id, status, full_name)`.
Employee boleh ada tanpa user/membership.

### `employee_private`

| Kolom | Tipe | Null | Constraint / catatan |
|---|---|---|---|
| id | CHAR(26) | no | PK |
| tenant_id | CHAR(26) | no | FK tenants |
| employee_id | CHAR(26) | no | FK employees, unique |
| birth_date | DATE | yes | |
| birth_place | VARCHAR(100) | yes | |
| gender | VARCHAR(20) | yes | |
| marital_status | VARCHAR(30) | yes | |
| religion | VARCHAR(50) | yes | |
| nik_encrypted | TEXT | yes | envelope encryption |
| npwp_encrypted | TEXT | yes | envelope encryption |
| phone | VARCHAR(30) | yes | |
| email | VARCHAR(190) | yes | opsional; boleh beda dari email login |
| address | TEXT | yes | |
| emergency_contact | JSON | yes | nama/telepon; field permission |
| created_at, updated_at | DATETIME(3) | no | |

Akses field diatur Policy/field mask (A04); jangan masukkan ke DTO directory
umum. Salary/compensation tidak ada di R1.

### `employment_assignments`

| Kolom | Tipe | Null | Constraint / catatan |
|---|---|---|---|
| id | CHAR(26) | no | PK |
| tenant_id | CHAR(26) | no | FK tenants |
| employee_id | CHAR(26) | no | FK employees |
| org_unit_id | CHAR(26) | no | FK org_units |
| job_position_id | CHAR(26) | no | FK job_positions |
| job_level_id | CHAR(26) | yes | FK job_levels |
| grade_id | CHAR(26) | yes | FK grades |
| manager_employee_id | CHAR(26) | yes | FK employees; satu tenant |
| effective_from | DATE | no | |
| effective_to | DATE | yes | |
| created_at, updated_at | DATETIME(3) | no | |

Invariant: rentang tidak overlap per employee; transfer menutup assignment lama
dan membuka baru dalam satu transaksi. `manager_employee_id` menentukan direct
reports untuk approval R1.

## 3. Attendance

### `shifts`

| Kolom | Tipe | Null | Constraint / catatan |
|---|---|---|---|
| id | CHAR(26) | no | PK |
| tenant_id | CHAR(26) | no | FK tenants |
| name | VARCHAR(100) | no | |
| start_time | TIME | no | waktu lokal tenant |
| end_time | TIME | no | |
| spans_next_day | TINYINT(1) | no | dihitung/validasi |
| break_minutes | SMALLINT UNSIGNED | no | default 0 |
| effective_from | DATE | no | |
| effective_to | DATE | yes | |
| created_at, updated_at | DATETIME(3) | no | |
| archived_at | DATETIME(3) | yes | |

### `schedule_assignments`

| Kolom | Tipe | Null | Constraint / catatan |
|---|---|---|---|
| id | CHAR(26) | no | PK |
| tenant_id | CHAR(26) | no | FK tenants |
| employee_id | CHAR(26) | no | FK employees |
| shift_id | CHAR(26) | no | FK shifts |
| work_date | DATE | no | tanggal lokal |
| status | VARCHAR(20) | no | scheduled/changed/cancelled |
| created_at, updated_at | DATETIME(3) | no | |

Unique: `(tenant_id, employee_id, work_date)` untuk assignment aktif. Perubahan
status dicatat; arsip bukan hard delete.

### `attendance_events`

| Kolom | Tipe | Null | Constraint / catatan |
|---|---|---|---|
| id | CHAR(26) | no | PK |
| tenant_id | CHAR(26) | no | FK tenants |
| employee_id | CHAR(26) | no | FK employees |
| client_event_id | VARCHAR(64) | no | unique per tenant |
| external_id | VARCHAR(64) | yes | import CSV |
| event_type | VARCHAR(20) | no | clock_in/clock_out |
| occurred_at | DATETIME(3) | no | UTC |
| received_at | DATETIME(3) | no | UTC |
| work_date | DATE | no | tanggal lokal shift start |
| source | VARCHAR(20) | no | web/manual/import/correction |
| source_ip | VARCHAR(45) | yes | dicatat untuk clock luar kantor |
| source_user_agent | VARCHAR(255) | yes | |
| corrects_event_id | CHAR(26) | yes | FK attendance_events; event asal |
| status | VARCHAR(20) | no | recorded (immutable) |
| created_at | DATETIME(3) | no | |

Unique: `(tenant_id, client_event_id)`, `(tenant_id, external_id)` bila import.
Append-only: tidak update/delete event asli; koreksi adalah event baru dengan
`source=correction` dan `corrects_event_id`. Break dihitung dari
`shifts.break_minutes`, bukan event break terpisah (A06).

### `attendance_corrections`

| Kolom | Tipe | Null | Constraint / catatan |
|---|---|---|---|
| id | CHAR(26) | no | PK |
| tenant_id | CHAR(26) | no | FK tenants |
| employee_id | CHAR(26) | no | FK employees |
| attendance_event_id | CHAR(26) | yes | event asal |
| correction_type | VARCHAR(30) | no | add/edit/void |
| work_date | DATE | no | |
| old_values | JSON | yes | snapshot aman |
| new_values | JSON | no | |
| reason | VARCHAR(200) | no | |
| status | VARCHAR(20) | no | draft/submitted/approved/rejected/applied |
| requested_by_membership_id | CHAR(26) | no | FK memberships |
| approved_by_membership_id | CHAR(26) | yes | FK memberships |
| version | INT UNSIGNED | no | optimistic lock |
| created_at, updated_at | DATETIME(3) | no | |

Approved correction membuat event baru; event asli tidak berubah. Self-approval
ditolak.

### `period_locks`

| Kolom | Tipe | Null | Constraint / catatan |
|---|---|---|---|
| id | CHAR(26) | no | PK |
| tenant_id | CHAR(26) | no | FK tenants |
| period_start | DATE | no | awal bulan |
| period_end | DATE | no | akhir bulan |
| status | VARCHAR(20) | no | locked/unlocked |
| locked_by_membership_id | CHAR(26) | yes | FK memberships |
| locked_at | DATETIME(3) | yes | |
| unlocked_by_membership_id | CHAR(26) | yes | FK memberships |
| unlocked_at | DATETIME(3) | yes | |
| unlock_reason | VARCHAR(200) | yes | wajib saat unlock |

Unique: `(tenant_id, period_start)`. `period_end` = hari terakhir bulan
`period_start` (validasi service). Lock **bulanan** (A06). Lock dicek server
pada commit; koreksi ke periode locked ditolak, termasuk POST langsung.
Unlock oleh HR dengan alasan + audit.

## 4. Leave

### `leave_policies`

| Kolom | Tipe | Null | Constraint / catatan |
|---|---|---|---|
| id | CHAR(26) | no | PK |
| tenant_id | CHAR(26) | no | FK tenants |
| code | VARCHAR(30) | no | annual/sick/unpaid/other |
| name | VARCHAR(150) | no | |
| balance_type | VARCHAR(20) | no | fixed/anniversary/unlimited |
| unit | VARCHAR(10) | no | day (hour disiapkan) |
| accrual_rule | JSON | yes | versioned; default grant awal periode |
| expiry_rule | JSON | yes | default akhir periode; carry-over off |
| allow_negative | TINYINT(1) | no | default 0 |
| effective_from | DATE | no | |
| effective_to | DATE | yes | |
| version | INT UNSIGNED | no | |
| archived_at | DATETIME(3) | yes | |

Unique: `(tenant_id, code, version)`. Perubahan kebijakan membuat versi baru;
request lama memakai snapshot versi. R1 unit hari; model hour/half-day
disiapkan, aktivasi per policy.

### `leave_accounts`

| Kolom | Tipe | Null | Constraint / catatan |
|---|---|---|---|
| id | CHAR(26) | no | PK |
| tenant_id | CHAR(26) | no | FK tenants |
| employee_id | CHAR(26) | no | FK employees |
| leave_policy_id | CHAR(26) | no | FK leave_policies |
| period_start | DATE | no | |
| period_end | DATE | no | |
| unit | VARCHAR(10) | no | day |
| opening_balance | DECIMAL(10,2) | no | |
| balance_cache | DECIMAL(10,2) | no | cache; ledger otoritatif |
| created_at, updated_at | DATETIME(3) | no | |

Unique: `(tenant_id, employee_id, leave_policy_id, period_start, period_end)`.
Invariant: `balance_cache = opening_balance + SUM(leave_ledger.delta)`. Policy
`unlimited` tetap memiliki account untuk ledger, tetapi balance tidak ditegakkan
dan `allow_negative` tidak relevan.

### `leave_requests`

| Kolom | Tipe | Null | Constraint / catatan |
|---|---|---|---|
| id | CHAR(26) | no | PK |
| tenant_id | CHAR(26) | no | FK tenants |
| employee_id | CHAR(26) | no | FK employees |
| leave_account_id | CHAR(26) | no | FK leave_accounts |
| leave_policy_id | CHAR(26) | no | snapshot policy |
| start_date | DATE | no | |
| end_date | DATE | no | >= start_date |
| duration_type | VARCHAR(20) | no | full_day/half_day/hour |
| half_day_period | VARCHAR(10) | yes | AM/PM; wajib untuk half_day |
| start_time | TIME | yes | untuk hour/half-day |
| end_time | TIME | yes | |
| quantity | DECIMAL(10,2) | no | > 0 |
| unit | VARCHAR(10) | no | day |
| request_type | VARCHAR(30) | no | leave/sick/other |
| reason | VARCHAR(200) | no | max 200 |
| status | VARCHAR(30) | no | draft/submitted/awaiting_approval/approved/rejected/cancelled/reversed |
| version | INT UNSIGNED | no | optimistic lock |
| submitted_at | DATETIME(3) | yes | |
| decided_at | DATETIME(3) | yes | |
| cancellation_reason | VARCHAR(200) | yes | |
| created_at, updated_at | DATETIME(3) | no | |

Invariant: employee request = pemilik leave_account; overlap dicek server;
snapshot policy/approval rule disimpan. Overlap ditolak lintas policy untuk
request aktif. Lampiran memakai `file_objects` (maks 5, 10 MB/file).

### `leave_ledger`

| Kolom | Tipe | Null | Constraint / catatan |
|---|---|---|---|
| id | CHAR(26) | no | PK |
| tenant_id | CHAR(26) | no | FK tenants |
| leave_account_id | CHAR(26) | no | FK leave_accounts |
| leave_request_id | CHAR(26) | yes | FK leave_requests |
| event_key | VARCHAR(100) | no | unique per tenant |
| delta | DECIMAL(10,2) | no | negatif = debit |
| balance_after | DECIMAL(10,2) | no | |
| source_type | VARCHAR(30) | no | approval/cancellation/reversal/accrual/adjustment |
| created_by_membership_id | CHAR(26) | yes | FK memberships |
| created_at | DATETIME(3) | no | |

Unique: `(tenant_id, event_key)`. Append-only. Reversal membuat entri baru,
bukan menghapus debit lama. Approve/cancel berulang tidak menambah delta.

## 5. Approval

### `approval_rules`

| Kolom | Tipe | Null | Constraint / catatan |
|---|---|---|---|
| id | CHAR(26) | no | PK |
| tenant_id | CHAR(26) | no | FK tenants |
| feature | VARCHAR(30) | no | leave/attendance_correction |
| version | INT UNSIGNED | no | |
| effective_from | DATE | no | |
| effective_to | DATE | yes | |
| is_active | TINYINT(1) | no | |
| created_at, updated_at | DATETIME(3) | no | |

Unique: `(tenant_id, feature, version)`. `approval_instances` menyimpan snapshot
rule/step untuk tiap request.

### `approval_steps`

| Kolom | Tipe | Null | Constraint / catatan |
|---|---|---|---|
| id | CHAR(26) | no | PK |
| tenant_id | CHAR(26) | no | FK tenants |
| approval_rule_id | CHAR(26) | no | FK approval_rules |
| sequence | SMALLINT UNSIGNED | no | mulai 1 |
| approver_type | VARCHAR(20) | no | manager/role/user |
| approver_role_id | CHAR(26) | yes | jika role |
| approver_user_id | CHAR(26) | yes | jika user |
| is_required | TINYINT(1) | no | default 1 |

Unique: `(approval_rule_id, sequence)`. R1 memakai **satu step** dengan
`approver_type=manager`; model sequence disiapkan untuk multi-level.

### `approval_instances`

Instance per request; menyimpan snapshot rule/step (rule id/version + sequence)
dan hasil routing/fallback. Snapshot cukup untuk audit routing; detail definisi
step tetap dibaca dari `approval_steps` pada versi rule tersebut.

| Kolom | Tipe | Null | Constraint / catatan |
|---|---|---|---|
| id | CHAR(26) | no | PK |
| tenant_id | CHAR(26) | no | FK tenants |
| approvable_type | VARCHAR(50) | no | leave_request/attendance_correction |
| approvable_id | CHAR(26) | no | |
| approval_rule_id | CHAR(26) | no | FK approval_rules; snapshot |
| approval_rule_version | INT UNSIGNED | no | snapshot versi saat submit |
| step_sequence | SMALLINT UNSIGNED | no | R1 = 1 |
| resolved_approver_membership_id | CHAR(26) | yes | hasil routing manager/HR/Admin |
| resolved_from | VARCHAR(20) | no | manager/hr/admin |
| status | VARCHAR(20) | no | pending/approved/rejected/cancelled |
| version | INT UNSIGNED | no | optimistic lock |
| created_at, updated_at | DATETIME(3) | no | |

Unique: `(tenant_id, approvable_type, approvable_id, step_sequence)`. Invariant:
instance menyimpan approver hasil routing (fallback A04); approver harus aktif,
bukan pemohon; rule/step tidak berubah setelah submit.

### `approval_decisions`

| Kolom | Tipe | Null | Constraint / catatan |
|---|---|---|---|
| id | CHAR(26) | no | PK |
| tenant_id | CHAR(26) | no | FK tenants |
| approval_instance_id | CHAR(26) | no | FK approval_instances |
| approver_membership_id | CHAR(26) | no | aktor; FK memberships |
| acted_for_membership_id | CHAR(26) | yes | resolved approver saat delegate bertindak |
| delegation_id | CHAR(26) | yes | FK delegations; null jika bertindak langsung |
| decision | VARCHAR(20) | no | approved/rejected/cancelled |
| reason | VARCHAR(200) | yes | wajib untuk rejected |
| decided_at | DATETIME(3) | no | |
| version | INT UNSIGNED | no | optimistic lock |

Unique: `(tenant_id, approval_instance_id)`. Invariant: instance masih pending;
aktor = `resolved_approver_membership_id` **atau** delegate aktif dari approver
tersebut (delegation aktif, fitur cocok, belum expired/revoked); jika delegate,
`acted_for_membership_id` = resolved approver dan `delegation_id` terisi;
aktor/approver bukan pemohon (self-approval ditolak); reject wajib alasan.
Satu keputusan per instance.

### `delegations`

| Kolom | Tipe | Null | Constraint / catatan |
|---|---|---|---|
| id | CHAR(26) | no | PK |
| tenant_id | CHAR(26) | no | FK tenants |
| delegator_membership_id | CHAR(26) | no | FK memberships |
| delegate_membership_id | CHAR(26) | no | FK memberships |
| feature | VARCHAR(30) | no | leave/attendance_correction |
| starts_at | DATETIME(3) | no | |
| ends_at | DATETIME(3) | no | > starts_at |
| status | VARCHAR(20) | no | active/revoked/expired |
| created_at, updated_at | DATETIME(3) | no | |

Invariant: satu delegasi aktif per delegator/fitur; delegate aktif dan berizin;
tidak boleh self-delegation; delegate tidak boleh menyetujui request sendiri;
expired/revoked tidak boleh memutuskan.

## 6. File, audit, queue, notification

### `file_objects`

| Kolom | Tipe | Null | Constraint / catatan |
|---|---|---|---|
| id | CHAR(26) | no | PK |
| tenant_id | CHAR(26) | no | FK tenants |
| owner_type | VARCHAR(50) | no | mis. leave_request |
| owner_id | CHAR(26) | no | |
| storage_disk | VARCHAR(30) | no | private |
| storage_key | VARCHAR(255) | no | unique |
| original_name | VARCHAR(255) | no | normalized |
| mime_type | VARCHAR(100) | no | allowlist |
| size_bytes | BIGINT UNSIGNED | no | ≤10 MB per file |
| checksum_sha256 | CHAR(64) | yes | |
| scan_status | VARCHAR(20) | no | pending/clean/rejected |
| visibility | VARCHAR(20) | no | private |
| expires_at | DATETIME(3) | yes | |
| created_at, updated_at | DATETIME(3) | no | |

File `scan_status != clean` tidak dapat diunduh. Download lewat controller
berizin; recheck membership/izin/expiry saat download; jangan bocorkan storage
key. Maks 5 lampiran per request cuti (A07).

### `audit_events`

| Kolom | Tipe | Null | Constraint / catatan |
|---|---|---|---|
| id | CHAR(26) | no | PK |
| tenant_id | CHAR(26) | yes | FK tenants; NULL untuk pre-auth/failed login tanpa tenant |
| actor_membership_id | CHAR(26) | yes | null untuk sistem |
| action | VARCHAR(80) | no | mis. leave.approve |
| entity_type | VARCHAR(50) | yes | |
| entity_id | CHAR(26) | yes | |
| outcome | VARCHAR(20) | no | success/denied/failed |
| correlation_id | CHAR(26) | yes | |
| changed_fields | JSON | yes | nama field, bukan nilai sensitif |
| ip_address | VARCHAR(45) | yes | |
| user_agent | VARCHAR(255) | yes | |
| created_at | DATETIME(3) | no | |

Append-only; tidak ada update/delete dari aplikasi. Jangan menyimpan token,
password, body mentah, NIK/NPWP, atau PII sensitif. Denied action tetap dicatat
walau transaksi domain rollback (jalur audit aman terpisah). Pre-auth/failed
login tanpa tenant memakai `tenant_id` NULL + actor NULL; event ini tidak
mengungkap email terdaftar. Akses audit/job: Admin + Auditor opsional (A04).

### `outbox_events`

| Kolom | Tipe | Null | Constraint / catatan |
|---|---|---|---|
| id | CHAR(26) | no | PK |
| tenant_id | CHAR(26) | no | FK tenants |
| event_type | VARCHAR(80) | no | |
| payload | JSON | no | minimal, tanpa PII berlebih |
| status | VARCHAR(20) | no | pending/processing/published/failed |
| available_at | DATETIME(3) | no | |
| attempts | SMALLINT UNSIGNED | no | default 0 |
| last_error | TEXT | yes | redacted |
| published_at | DATETIME(3) | yes | |
| created_at | DATETIME(3) | no | |

Ditulis dalam transaksi domain; dipublikasikan setelah commit; retry
idempotent. Notifikasi in-app dibuat dari outbox, bukan sumber status.

### `idempotency_records`

| Kolom | Tipe | Null | Constraint / catatan |
|---|---|---|---|
| id | CHAR(26) | no | PK |
| tenant_id | CHAR(26) | no | FK tenants |
| actor_membership_id | CHAR(26) | no | FK memberships |
| operation | VARCHAR(80) | no | mis. leave.submit/leave.approve |
| idempotency_key | VARCHAR(100) | no | |
| request_hash | CHAR(64) | no | |
| result_type | VARCHAR(50) | yes | |
| result_id | CHAR(26) | yes | |
| created_at | DATETIME(3) | no | |

Unique: `(tenant_id, actor_membership_id, operation, idempotency_key)`.
Key sama + payload berbeda = conflict (409).

### `notifications`

| Kolom | Tipe | Null | Constraint / catatan |
|---|---|---|---|
| id | CHAR(36) | no | PK (Laravel UUID) |
| tenant_id | CHAR(26) | no | FK tenants |
| type | VARCHAR(255) | no | |
| notifiable_type | VARCHAR(255) | no | biasanya membership |
| notifiable_id | CHAR(26) | no | |
| data | JSON | no | minimal; tanpa PII sensitif |
| read_at | DATETIME(3) | yes | |
| created_at, updated_at | DATETIME(3) | no | |

Index: `(tenant_id, notifiable_type, notifiable_id, read_at)`. `id` UUID CHAR(36)
mengikuti Laravel; ini exception dari konvensi ULID. User hanya melihat
notifikasi miliknya/tenant-nya; status selalu dibaca ulang dari backend.

### Tabel queue/session Laravel

- `jobs`, `failed_jobs`, `job_batches`: queue database (A08).
- `cache`, `cache_locks`: cache database (A08).
- `sessions`: session database (A10) + `tenant_id`, `membership_id` nullable,
  `authenticated_at`, `absolute_expires_at` (idle 8 jam/absolute 12 jam).
- `password_reset_tokens`: reset token (A10).

## 7. State transition

### Leave request

```text
Draft -> Submitted -> AwaitingApproval -> Approved
                                      -> Rejected
Draft/Submitted/AwaitingApproval -> Cancelled (sesuai policy)
Approved -> Reversed (compensating ledger, bukan edit)
```

Employee boleh cancel sebelum cuti mulai; HR boleh cancel/reverse kapan pun
dengan alasan. Transisi ilegal ditolak 409.

### Approval

```text
Pending -> Approved | Rejected
Pending -> Cancelled (request dibatalkan)
```

Hanya step aktif; approver aktif; bukan pemohon; delegasi tidak expired.
Satu keputusan per step.

### Attendance correction

```text
Draft -> Submitted -> Approved | Rejected
Approved -> Applied (event koreksi baru, event asli tetap)
```

### Membership

```text
Invited -> Active -> Inactive
```

Hanya Active yang mengakses; Inactive mencabut session.

## 8. Invariant lintas tabel

1. Semua FK domain membawa tenant yang sama; FK komposit untuk relasi berisiko.
2. `employees.employee_number` unik per tenant; tenant lain boleh sama.
3. `employment_assignments` tidak overlap per employee; transfer atomik.
4. `attendance_events.client_event_id` unik per tenant; event asli immutable;
   koreksi adalah event baru.
5. Koreksi pada periode locked ditolak server-side; unlock HR dengan alasan.
6. `leave_accounts.balance_cache = opening_balance + SUM(leave_ledger.delta)`.
7. `leave_requests.employee_id` = pemilik `leave_account`; policy snapshot.
8. Satu `approval_decisions` per `approval_instance`; instance pending; aktor
   adalah approver hasil routing atau delegate aktifnya; `acted_for`/
   `delegation_id` konsisten; self-approval ditolak; reject wajib alasan;
   snapshot rule/step tidak berubah.
9. `leave_ledger.event_key` unik; approve/cancel/reversal tepat sekali.
10. `file_objects` private; `scan_status != clean` tidak dapat diunduh; download
    recheck izin/expiry; storage key tidak bocor.
11. Audit append-only; outbox ditulis dalam transaksi domain.
12. `idempotency_records` unik; key sama + hash beda = conflict.
13. Role grant hanya Admin berizin; cache izin reset saat tenant/peran berubah.
14. Tanpa tenant context, query/job fail-closed (tidak ada row/proses).
15. Notifikasi in-app tenant-scoped; bukan sumber status otoritatif.
16. Laporan inti membaca ledger/event; bukan report builder P19.

## 8.1 Catatan implementasi T05 (2026-12-12)

- T04 memakai skema `users` bigint. T05 menambahkan migration forward
  `2026_12_12_000000_upgrade_t04_users_to_ulid.php`: fresh schema ULID no-op;
  DB T04 kosong dibangun ulang ke ULID; DB T04 berisi user ditolak dan harus
  `migrate:fresh --seed`. Jalur ini diuji pada `almira_upgrade_test`.
- `invitations` memakai email lowercase dan generated column `invited_email`
  dengan unique `(tenant_id, invited_email)` untuk satu invitation `invited`
  per tenant/email. Token tetap unik.
- `employment_assignments` memakai unique
  `(tenant_id, employee_id, effective_from)`; overlap rentang tetap dijaga
  service/transaksi.
- `EmployeePrivate` menyembunyikan field sensitif dari serialisasi default
  (`$hidden`); akses harus lewat DTO/Policy berizin.
- `tenant_id`/`version` bukan mass-assignable pada model domain; seeder/factory
  memakai jalur trusted (`forceFill`/`forceCreate`).
- `BelongsToTenant` masih opt-in `scopeForTenant`; global scope fail-closed dan
  Policy adalah T07.
- FK `sessions.tenant_id`/`membership_id` ditunda ke T06 karena urutan
  migration; kolom sudah ada dan nullable.

## 9. Ditunda (R2)

Tabel/field berikut **tidak dibuat di R1**:

- Payroll: `payroll_runs`, `payroll_items`, `payroll_components`,
  `compensation`, pajak/BPJS/THR.
- Reimbursement, pinjaman/angsuran.
- Aset, lifecycle/onboarding/offboarding.
- Produktivitas/konten/form builder.
- Report builder P19, integrasi P20.
- Mobile token/Sanctum, GPS/biometrik/offline sync.
- MFA/step-up (hanya hook kebijakan; tabel belum ada).
- Dark mode tidak relevan schema.

Jangan membuat tabel R2 di R1 tanpa keputusan baru.

## 10. Status keputusan dan migration

| ID | Status | Dampak schema |
|---|---|---|
| A02 | APPROVED | Stack Laravel 13/PHP 8.4/MySQL 8.4/Node 24 |
| A03 | APPROVED R1 | identity, membership, ULID, role pada membership |
| A04 | APPROVED R1 | role, direct report, one-level approval, delegasi, field mask |
| A06 | APPROVED R1 | attendance, koreksi, lock bulanan, overnight |
| A07 | APPROVED R1 | leave policy/ledger/request/lampiran |
| A08 | APPROVED R1 | file/scan/queue/cache/session/notifikasi |
| A10 | APPROVED R1 | session/reset/invitation |
| A12 | OPEN | performa/SLA; bukan blocker schema |

Migration T05 harus:

1. Membuat tabel sesuai urutan dependensi: tenant → user → org/job/level/grade →
   employee → employee_private → employment_assignment → membership → role/
   permission/assignment → invitation → attendance → leave → approval
   (rules/steps/instances/delegations/decisions) → file/audit/outbox/
   idempotency → notification/session. `memberships.employee_id` dibuat setelah
   `employees`.
2. Memakai ULID, unique `(tenant_id, id)`, FK komposit untuk relasi berisiko.
   Konfigurasi Spatie dan `sessions.user_id` mengikuti tipe ULID; jangan
   memakai bigint untuk model_id membership.
3. Menguji fresh migration + rollback di MySQL; bukan SQLite untuk lock.
4. Seed dua tenant sintetis A/B dan fixture `example.invalid`; tanpa data nyata.

Bukti persetujuan: pengguna menyetujui bundel A03/A04/A06/A07/A08/A10 dan A02
pada 2026-12-11 melalui sesi orchestrator; dicatat di `docs/01-decisions.md`.
