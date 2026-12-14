# Data Flow Diagrams — PROPOSED

Diagram menggambarkan rekonstruksi, bukan traffic capture atau arsitektur server Talenta. Panah adalah aliran data; label proses bukan urutan klik. Boundary: pengguna/browser tidak dipercaya, API dipercaya setelah auth, storage private, provider eksternal dibatasi kontrak.

## L0 — konteks
```mermaid
flowchart LR
 E[Karyawan] -->|Profil, clock event, request cuti| S((0 HRIS))
 S -->|Profil tersaring, saldo, status, payslip| E
 M[Manager / Approver] -->|Keputusan + alasan| S
 S -->|Antrian scope tim| M
 H[HR / Payroll officer] -->|Master data, policy, payroll command| S
 S -->|Validasi, review, laporan| H
  I[Session Laravel / Sanctum] -->|Identitas terverifikasi| S
  S -->|Validasi akses Spatie + Policies| I
 S -->|Template + reference minim PII| N[Notification provider]
 A[Auditor] -->|Filter audit berizin| S
 S -->|Audit metadata| A
```

## L1 — dekomposisi HRIS
```mermaid
flowchart TB
  U[Blade browser / Flutter mobile] -->|Session web / token Sanctum| P1((1 Identity & scope))
 P1 <-->|Membership / role| D1[(D1 Identity)]
 P1 -->|Verified context| P2((2 Employee management))
 P1 -->|Verified context| P3((3 Time management))
 P1 -->|Verified context| P4((4 Approval))
 P1 -->|Verified context| P5((5 Payroll))
 P1 -->|Verified context| P6((6 Report delivery))
 P2 <-->|Employee / compensation| D2[(D2 Workforce)]
 P3 <-->|Clock / leave / policy| D3[(D3 Time)]
 P4 <-->|Stage / decision| D4[(D4 Approval)]
 P4 -->|Approved event / reversal| P3
 D2 -->|Effective snapshot| P5
 D3 -->|Cut-off inputs| P5
 P5 <-->|Run / item / component| D5[(D5 Payroll)]
 D2 -->|Scoped projection| P6
 D3 -->|Scoped projection| P6
 D5 -->|Scoped projection| P6
 P6 -->|Private report| D6[(D6 Objects)]
 P2 -->|Action metadata| D7[(D7 Audit / outbox)]
 P3 -->|Action metadata| D7
 P4 -->|Action metadata| D7
 P5 -->|Action metadata| D7
 P6 -->|Action metadata| D7
 D7 -->|Idempotent event| N[Notification adapter]
 P2 -->|DTO| U
 P3 -->|DTO| U
 P4 -->|DTO| U
 P5 -->|DTO| U
 P6 -->|Authorized short-lived download| U
```

## L2 — 3/4 request dan approval cuti
```mermaid
flowchart TB
 U[Employee] -->|Dates / policy / quantity / idempotency key| A((3.1 Validate request))
 D2[(Workforce)] -->|Employment + calendar| A
 D3[(Policy / account)] -->|Version + balance| A
 A -->|Validated draft| B((3.2 Submit and snapshot approvers))
 B -->|Request + ordered steps| D4[(Request / approval)]
 D4 -->|Current stage| C((4.1 Authorize approver))
 M[Approver] -->|Decision + expected version| C
 C -->|Allowed command| D((4.2 Lock request / account))
 D3 -->|Locked balance| D
 D4 -->|Locked request / version| D
 D -->|Conflict or policy error| M
 D -->|Valid final approval| E((4.3 Atomic commit))
 E -->|Decision + request status| D4
 E -->|Debit ledger + updated balance| D3
 E -->|Audit + outbox| D7[(Audit / outbox)]
 D7 -->|Status reference only| N[Notification worker]
 N -->|Request outcome| U
```

Atomic boundary 4.3 mencakup saldo, request, keputusan dan outbox. Jika tahap bukan terakhir, hanya keputusan dan next stage yang berubah, tanpa debit. Rejected tidak mengurangi saldo. Reversal setelah approval menggunakan event berkey unik dan mengembalikan debit tepat sekali. Tidak ada request body/reason pribadi dalam log.

## L2 — 5 payroll
```mermaid
flowchart TB
 H[Preparer] -->|Period / pay group| A((5.1 Create run))
 A -->|Draft| D5[(Payroll)]
 H -->|Calculate + expected version| B((5.2 Freeze input snapshot))
 D2[(Compensation)] -->|Effective compensation| B
 D3[(Attendance / adjustments)] -->|Approved cut-off inputs| B
 R[(Versioned rule set)] -->|Tax / benefits / rounding| B
 B -->|Snapshot hash / version| D5
 B -->|Job| C((5.3 Decimal calculation))
 C -->|Items / components / validation failures| D5
 D5 -->|Preview + reconciliation totals| D((5.4 Independent review))
 V[Reviewer] -->|Approval command| D
 D -->|Reviewed complete run| E((5.5 Finalize atomically))
 E -->|Immutable finalized state| D5
 E -->|Audit / outbox| D7[(Audit / outbox)]
 D7 -->|Payslip generation job| F((5.6 Private artifact generation))
 D5 -->|Authorized payslip fields| F
 F -->|Encrypted private object| O[(Objects)]
 O -->|Authorized expiring download| U[Employee]
```

Rekonsiliasi: jumlah employee expected=calculated, gross=sum earning, deduction=sum employee deduction, net=gross−deduction, seluruh currency sesuai run; rule version dan input digest konsisten. Bank transfer tidak ada dalam diagram karena di luar scope dan tidak teramati.

## L2 — 6 reporting
Browser → 6.1 authorize filter/field → report_job + audit; worker → 6.2 revalidate membership/scope → scoped read database → 6.3 render private object → job succeeded + expiry; browser → 6.4 reauthorize download → short-lived link. Failed job menyimpan error code generik, bukan isi data. Expiry menghapus object, menandai expired, mempertahankan audit metadata sesuai kebijakan.

## Data lifecycle dan trust boundaries
| Aliran | Kontrol ingress | Storage | Egress |
|---|---|---|---|
| Profile update | Server validation + field permission | Transaction + version | Minimal DTO |
| Clock event | Dedup + timestamp bounds + employee scope | Append-only | Daily aggregate |
| Leave approval | Active approver + lock + no self-approval | Atomic ledger | Status notification |
| Payroll inputs | Locked rule snapshot + privileged role | Restricted table | Review DTO/payslip |
| Report | Allowlisted filters/fields + scope | Private expiring object | Reauthorized download |
| Audit | Server-generated metadata | Append-only | Auditor scoped view |
