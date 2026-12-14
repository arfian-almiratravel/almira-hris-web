# Audit kelengkapan flow dan transaksi database

Status: katalog acceptance rekonstruksi; bukan bukti semua perilaku Talenta sudah teramati atau terimplementasi. Baseline bukti: E01–E50 pada evidence/observations.md, screenshot S001–S068, technical/09-domain-extension-map.md. Seluruh nama entitas dan transaksi di bawah PROPOSED. Implementasi wajib melaporkan status per flow: implemented-tested, implemented-untested, specified-only, unknown-target, external-dependency. Tidak boleh menyebut semua flow lengkap hanya karena semua menu tersedia.

## 1. Matriks flow menyeluruh
| ID | Flow utama | Write/read database dan invariant | Cabang/error yang wajib diuji |
|---|---|---|---|
| F01 | Login → membership → tenant → role → logout | principal/session/membership/role; scope server-side | expired/revoked session, disabled member, tenant switch, privilege escalation |
| F02 | Master branch/org/job/level/grade/class | org_unit + reference catalogs; historical references retained | duplicate code, cycle, archive referenced master, cross-tenant FK |
| F03 | Employee personal → employment → payroll → invite | employee/private/assignment/contract/profile + invitation/outbox | incomplete wizard, retry, duplicate identity, expired/revoked invite |
| F04 | Employee transfer → effective date → history | close old assignment and open new atomically | overlap, retroactive change, payroll snapshot retained |
| F05 | Manpower plan → requisition → approval → hiring | planning_period/headcount_plan/requisition/steps | exceed budget, reject, cancel, amend approved plan |
| F06 | New joiner form → submission → onboarding | form version/submission/cycle/task/document | expired link, invalid document, duplicate submission, resend |
| F07 | Offboarding → clearance → final pay → revoke | case/tasks/asset return/contract termination/session revoke | outstanding loan/assets, cancel resignation, future termination |
| F08 | Reprimand type → issue → history/report | reprimand_type/reprimand/attachment/audit | expiry, correction/revocation, scoped disclosure; details target unknown |
| F09 | Shift/break → cycle → employee schedule | immutable shift versions + dated assignments | overnight, timezone, overlap, holiday/day off, bulk assignment errors |
| F10 | Attendance event → correction → approve → lock | immutable event, correction record, approval, period lock | duplicates, clock missing, DST/timezone, late retry after lock |
| F11 | Leave policy → assignment → accrual/expiry | policy version/account/ledger; balance reconciles SUM(delta) | anniversary/leap year, unlimited, prorate, carryover, expiry retry |
| F12 | Leave draft → submit → approve/reject/cancel | request/approval/ledger/outbox single transaction | insufficient balance, overlap, half-day/hour, concurrent approval, reversal |
| F13 | Overtime request → approve → compensation | policy/request/approval/payroll source reference | break, max duration, overlapping shift, reject/cancel, cutoff |
| F14 | On-call assign → activity → compensation | category/assignment/activity/payroll source | overlap, cancel assignment, activity outside window |
| F15 | Calendar → events/birthday/time off | event + projections with scope | private events, timezone boundaries, recurrence exceptions |
| F16 | Reimbursement policy → claim → approval → settlement | policy/benefit ledger/claim/receipt/payment reference | over-limit, taxable/payroll flags, duplicate receipt, cancellation, payment retry |
| F17 | Loan → installments → payroll deduction → repayment | agreement/installment/repayment/payroll linkage | early payoff, missed installment, interest rounding, resignation, reversal |
| F18 | Compensation component → effective adjustment | component definition + compensation history | overlapping dates, currency, formula invalid, approval/reversal |
| F19 | Payroll setup → snapshot → calculate → review → finalize | run/item/component/rule snapshot + source consumption | concurrent workers, partial failure, rerun, preparer vs reviewer, immutable final |
| F20 | Payslip publish → employee view → correction | publication + immutable run + correction run | unpublished access, access revoked, wrong employee, duplicate publish |
| F21 | Disbursement → reconciliation | payment batch/reference/status ledger separate from payroll | provider timeout, duplicate callback, partial rejection, retry without double pay |
| F22 | Tax/BPJS/THR/PKWT → compliance reports | effective rule versions + benefit/tax profiles + snapshot | midyear join/resign, previous earnings, legal rate changes, rounding; golden cases required |
| F23 | Cost center → allocation → GL mapping | dated allocations sum 100%, versioned mappings | missing mapping, currency imbalance, retroactive change |
| F24 | Salary structure → compensation plan → approve → push | band/plan/change + compensation effective records | rejected plan, min/max, conflicting approved plan, repeated push |
| F25 | Project → task → timesheet → approval/payroll | project/task/assignee/timesheet/source linkage | overlapping time, reassignment, completed task edit, duplicate inclusion |
| F26 | Forms/custom fields → version → submission | definitions/version/answers/typed custom values | schema drift, hidden-field tamper, edit policy, delete referenced definition |
| F27 | Template → generate → sign → archive | template version/generated object/signature envelope | missing merge field, provider unavailable, duplicate webhook, revoked access |
| F28 | Asset create → assign → return → retire | asset/category/assignment/attachment | duplicate number, double assignment, terminated employee, pending return |
| F29 | Announcement → audience → publish/expire | content/scope/schedule/acknowledgement | XSS, audience change, timezone, cancelled publication |
| F30 | Files → upload → scan → share → retention | object metadata/checksum/ACL/retention | oversize/MIME mismatch, malicious archive, revoked link, legal hold |
| F31 | Report definition → queue → generate → download | definition/field catalog/job/object/schedule | denied fields, injection, permission changed after enqueue, expired download |
| F32 | Audit/notifications/queue → delivery/retry | append-only audit/outbox/job/notification | transaction rollback, worker crash, duplicate delivery, secret redaction |
| F33 | Approval configuration → routing → delegation | versioned rules/steps/delegation/snapshot | no approver, circular chain, self approval, expired delegate, changed rules mid-request |
| F34 | Integrations → sync/webhook → reconcile | connection secret refs/mappings/cursor/event dedup | invalid signature, replay, rate limit, partial sync, disconnect |
| F35 | Recruitment/LMS/performance/benefit apps | external boundary; actual contracts unknown | SSO failures, role mapping, tenant mismatch, disabled subscription |
| F36 | Import/export/migration → preview → commit → reconcile | batch/row errors/mapping/checksum/audit | partial rows, duplicate import, rollback policy, formula injection exports |
| F37 | Backup → restore → validation → cutover | schema version + database/object consistency | point-in-time mismatch, ledger totals, no external sends in restored environment |

## 2. Transaksi atomik wajib
### Cuti
Authenticate → authorize tenant/object → lock request/account → check expected version/state → resolve active approval step → validate policy and balance → insert decision → append debit/reversal ledger with unique business event key → update cached balance/status → insert outbox/audit → commit. Notification runs after commit. Failed notification does not rollback approved leave. Repeated command must return original outcome or safe conflict, never a second debit.

### Payroll
Authorize preparer → create run with business-key uniqueness → freeze employee/compensation/attendance/leave/rule inputs → calculate deterministic decimal outputs → persist items/components and exceptions → reconcile gross/deductions/net → reviewer authorizes finalization with row lock → mark finalized and prevent all child edits. Payslip publication/payment each uses separate state and idempotency key. Corrections create linked adjustment runs instead of rewriting final history.

### Reimbursement/loan
Approval reserves or debits entitlement exactly once, according to explicit policy. Payment and payroll deduction consume a unique source reference. Provider timeout records uncertain status and reconciles before retry. Repayment changes loan balance through a journal; never infer paid solely from request approval.

### Asset assignment
Lock asset → validate available and active employee → close prior assignment only for explicit return → insert new dated assignment with no active overlap → append audit → commit. UI availability alone is insufficient against concurrent assignment.

### Offboarding
Prepare case/checklist → return assets and reconcile obligations → review final pay → approve effective termination → scheduled worker updates access at effective time → revoke sessions/invitations → outbox notification. Each step resumable and audited; cancelling before effective termination must cancel scheduled commands.

## 3. Database lifecycle per field
Identity/contact: encrypted sensitive attributes, explicit field permissions, retention policy. Employment and compensation: effective-dated histories. Attendance and financial ledgers: append-only source records plus compensating entries. Approval: frozen routing version per request. Payroll: frozen input/rule/output snapshot. Reports: disposable projections that revalidate permissions. Audit: append-only minimal metadata. Files: private object storage with metadata and scan lifecycle. Session/token: hashed/secret-managed, never business report fields.

## 4. Parity gate
For each F-ID record: source evidence, target unknowns, UI route/screens, API operations, concrete migration tables, transition guards, permission matrix, automated test IDs, manual acceptance result. A flow is complete only when all applicable cells are verified. Full target parity remains unverified for production mutations, alternate roles, external apps and legal payroll calculations until sandbox evidence is available.

## 5. Implementasi dan deployment
Codebase delivery must include dependency lockfile, migration order, synthetic seed, local start command, configuration validation, health checks, build/test results, container definition, production secret instructions, backup/restore steps and rollback strategy. Demo payroll rates must be labelled examples and cannot be represented as verified statutory calculations. Feature gaps must be visible in a coverage file and the UI; a navigation entry or generic CRUD does not establish workflow parity.
