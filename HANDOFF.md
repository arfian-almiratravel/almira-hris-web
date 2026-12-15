# HANDOFF — konteks antar sesi/worker

Terakhir diperbarui: 2026-12-14

## 1. Keadaan saat ini

- Repo `D:\almira-hris-web` sudah di-init Git, **belum ada commit**.
- Scaffold dokumen/orchestration sudah dibuat.
- **Backend Laravel sudah ada.** T04/T05/T09 accepted; `backend/` berisi
  Laravel 13 + migration foundation + UI kit.
- Scope R1 disetujui: fondasi + karyawan + absensi + cuti + approval; payroll,
  mobile, dan R2 ditunda.
- **PH0 selesai:** T01, T02, T03 `accepted`.
- **A02/A03/A04/A06/A07/A08/A10 APPROVED (R1)**; A12 masih OPEN (bukan blocker
  awal). `docs/03-data-dictionary.md` sudah FINAL R1.
- **T04 `accepted`** 2026-12-11. Laravel 13.46/PHP 8.4.28/MySQL 8.4.13/Node 24;
  compose `almira-hris`; pipeline `backend/scripts/verify.sh`; reviewer PASS.
- **T05 dan T09 `accepted`**. T05: migration/model/seed foundation + Spatie
  ULID + upgrade T04→ULID. T09: tokens/AppShell/komponen/katalog. Reviewer PASS.
- **T12-contract `approved`** 2026-12-12; T12-FE biteable, T12-BE blocked T07/T10/T11-BE.
- **T13/T14-contract `approved`** 2026-12-12. T13: shift/schedule/CSV
  backend-only, UI read-only. T14: delegate read-only. T13/T14-FE accepted;
  T13/T14-BE belum dimulai.
- **T15-contract `approved`** 2026-12-12; **T07/T08/T10 accepted**; T15-FE in
  review. **T11-BE accepted** (backend; view gap integration). **T12-BE in progress**.
- **T11-contract `approved`** 2026-12-12. T11-FE-1/2/3 **accepted**: directory,
  detail+organization, wizard 4 langkah; fixture test/local; build/test/
  screenshot PASS; QA PASS; reviewer PASS. T11-BE blocked T07/T10;
  T11-integration blocked T09-Fix-T11 + T11-BE.
- **PH2 dipecah UI-first** menjadi `Txx-contract`, `Txx-FE`, `Txx-BE`,
  `Txx-integration` untuk T11-T15. T11-contract `approved`; T11-FE-1/2/3
  **accepted**; T11-integration belum dimulai (menunggu T11-BE + T09-Fix-T11).
  Aturan: `docs/11-ui-first-parallel.md`, index: `tasks/PH2.md`.
- **Preview routes dihapus** 2026-12-14 karena tidak pernah disetujui dan tidak
  ada di PRD/Implementation Plan. Semua UI memakai route produksi di
  `routes/web.php`. Fixture FE hanya untuk test/local dan tidak didaftarkan
  sebagai route aplikasi. Lihat `docs/12-production-routes.md`.
- **Test DB safety:** `phpunit.xml` memaksa `APP_ENV=testing`,
  `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:` dengan `force="true"`. Jangan
  menjalankan test dengan `DB_CONNECTION=mysql DB_DATABASE=almira`; itu bisa
  mengosongkan database dev. `backend/scripts/verify.sh` memakai
  `migrate --seed`, bukan `migrate:fresh`. Jika user hilang, jalankan
  `php artisan db:seed --force`.
- **Local auto-login:** `LOCAL_AUTH_BYPASS=true` di `backend/.env` untuk
  development lokal tanpa layar login. Middleware menolak berjalan di luar
  `local`/`testing`; test suite memaksa `LOCAL_AUTH_BYPASS=false`. Jangan
  aktifkan di production. Lihat `docs/13-local-auto-login.md`.

## 2. Hasil sesi 2026-12-11 (T01–T03)

### T01 — Acceptance (accepted)

- `docs/04-acceptance.md` disetujui 2026-12-11.
- Mencakup P01–P08/P18 + T15 (laporan inti/notifikasi), W01–W06/W13, 92
  acceptance ID, AC-X01..X18, QA minimum, deferred eksplisit.
- Mapping W diperbaiki: **W02 = P02–P03**, **W03 = P04**, **W04 = P05**,
  **W05 = P06–P07**, **W06 = P08**.
- QA read-only review: 18 temuan high/medium/low diperbaiki; re-review PASS.
- Parameter T03 (A03/A04/A06/A07/A08/A10) sudah disetujui; acceptance tetap
  mengikat pada invariant.

### T02 — Toolchain (accepted)

- Docker client/server `29.9.3`, Compose `v5.7.0`.
- Host WSL: PHP 8.5.4, Composer 2.9.5, Node 22.22.1, npm 9.2.0, Git 2.53.0;
  MySQL client host tidak ada (bukan blocker). Baseline = container.
- Image lokal: `serversideup/php:8.4-cli` (PHP 8.4.28, Composer 2.11.2),
  `mysql:8.4` (8.4.13), `axllent/mailpit`. `sail-8.4/app` hanya referensi
  (dibangun project `kankei`); `node:20`/`php:8.2` EOL.
- A02 APPROVED: Laravel 13, PHP 8.4, MySQL 8.4 LTS, Node 24, compose project
  `almira-hris`, dev server 8081. Pull `node:24-bookworm-slim` disetujui.
- Belum ada compose/app; dibuat di T04. Container `wadesk`/`hrmgo` tidak
  disentuh.

### T03 — Data dictionary (accepted)

- `docs/03-data-dictionary.md` FINAL R1: ERD, 31 tabel, PK/FK, unique, tenant
  scope, state transition, invariant, deferred R2, catatan migration T05.
- Reviewer read-only: PASS setelah fix `approval_instances` (fallback A04),
  delegasi (`acted_for_membership_id`/`delegation_id`), ULID role, migration
  order, absolute session TTL, timestamps master, dan audit pre-auth nullable.
- `docs/10-decision-brief.md` menjadi catatan opsi/brief; keputusan final ada
  di `docs/01-decisions.md`.

### T04 — Laravel init & pipeline (accepted)

- Laravel **13.46.0**, PHP **8.4.28**, Composer **2.11.2**, MySQL **8.4.13**,
  Node **24.24.0**, Vite 8.4.2, Larastan/PHPStan level 5.
- `backend/compose.yaml` project `almira-hris`, service app/db/node (node profile
  `build`), network/volume terpisah, tanpa `container_name`; app 8081, db 3307
  loopback; healthcheck `MYSQL_PWD`.
- `/health` stateless (tanpa session/cookie/DB), 200 JSON.
- Bukti: `artisan test` 5 passed/13 assertions; Pint 28 files; PHPStan no errors;
  `npm ci`/build; `migrate:fresh --seed` MySQL; full `backend/scripts/verify.sh`
  PASS end-to-end.
- Reviewer PASS. Tidak ada kode domain/R2; tidak ada commit/push.
- Residual untuk T05/T10: test framework/health masih SQLite `:memory:`;
  MySQL integration test belum ada. Migration `users` bawaan Laravel masih
  auto-increment/email global dan **harus diganti** dengan skema A03.
- Operasional: jangan menjalankan dua `npm ci`/node container bersamaan pada
  bind mount yang sama (ENOTEMPTY). Jika node_modules korup: hapus
  `backend/node_modules`, lalu jalankan satu `npm ci` berurutan.

### T05 — Migration fondasi (accepted)

- 12 migration, 25 tabel fondasi: identity/membership/user, Spatie akses,
  organization/employee, framework cache/jobs/sessions.
- ULID `CHAR(26) ascii_bin`, unique per tenant, FK komposit, CHECK status,
  memberships/invitations unique, role pada membership (teams=false).
- Upgrade T04 bigint → ULID dibuktikan via `verify_t04_upgrade.sh` pada DB
  terpisah; non-empty T04 DB sengaja menolak dan harus `migrate:fresh`.
- Seed sintetis 2 tenant/8 user/5 employee/9 membership; tidak ada tabel
  transaksi. Full tests 27/176; MySQL 26/190; Pint 73; PHPStan bersih.
- Catatan T06/T07: FK sessions tenant/membership ditunda T06; fail-closed
  global tenant scope + Policy adalah T07; gunakan
  `vendor/bin/phpunit --configuration=phpunit.mysql.xml` untuk suite MySQL.

### T09 — Blade UI kit (accepted)

- Token CSS + Inter/fallback, light-only; AppShell, DataTable, FilterBar,
  FormField, Wizard, StatusBadge, AttachmentPicker, ApprovalTimeline,
  JobStatus, ConfirmDialog/Modal, EmptyState/ErrorState.
- Katalog `/design-system` (hanya local/testing), state lengkap, a11y
  keyboard/focus/dialog/live region, responsive 390/768/desktop.
- 12 UI tests/114 assertions; build PASS; screenshot lokal
  `/tmp/almira-t09-screens` (full-page, dialog, tabel, lampiran, timeline,
  jobs, no-JS). Reviewer PASS.
- Catatan: screenshot dialog memakai query `?dialog=open`; katalog bukan
  halaman produksi.

### T11-FE-1/2/3 — UI accepted

- FE-1: directory, filter/search/sort/pagination UI, masking, state loading/
  empty/filtered-empty/error/denied/disabled, fixture test/local.
- FE-2: detail (private masking, assignment history snapshot, inline no-JS
  archive/assignment/invite) + organization hub/tree/master/status.
- FE-3: wizard 4 langkah (personal, employment, login/invite, review), no
  payroll fields, explicit invite, error summary.
- Scope disjoint; shared T09/CSS/layout/routes produksi/database/models tidak
  diubah. Tidak ada preview route; route produksi 200.
- Evidence: full tests 81 passed/601 assertions; FE UI tests 54/425; Pint 82
  files; PHPStan no errors; npm build PASS; screenshots
  `/tmp/almira-t11-fe-screens`.
- Residual integration: **T09-Fix-T11** (DataTable query preservation) wajib;
  fixture test/local tidak boleh didaftarkan sebagai route; error view
  mapping dan state fixture integration diselesaikan T11-BE/integration.
- Reviewer residual (non-blocking FE): FE-2 fixture memakai beberapa URL
  produksi, organization test gap stale/success/disabled/loading, FE-3
  duplicate state di step 2; dicatat untuk integration/QA.

### T15 reviewer findings — pending resolution (2026-12-14)

Reviewer read-only selesai. **QA final: PASS tanpa critical/high**, tetapi QA
tidak menguji reset-filter/pagination/open-audit. Orchestrator mengonfirmasi
temuan HIGH reset 422 nyata (lihat di bawah) — jadi T15 **belum** accepted.
Preview route/controller **tidak ada** (dihapus permanen) — bukan temuan.
T15-FE memakai route produksi `/reports*`, `/notifications` dan
`tests/Feature/Ui/ReportUiTest.php`. Temuan yang harus diperbaiki sebelum T15
accepted:

- **HIGH — reset 422 (CONFIRMED oleh orchestrator).**
  `views/reports/attendance.blade.php:33-34`, `leave.blade.php:31-32`:
  `$resetHref = $filterAction` (route tanpa query), padahal
  `ReportAttendanceRequest` wajib `date_from/date_to` dan
  `ReportLeaveRequest` wajib `year`. Setiap klik "Reset" → 422. Perbaiki ke
  default query (mis. `route('reports.attendance', $attendanceDefaultQuery)` /
  `route('reports.leave', ['year' => now()->year])`).
- **MEDIUM — open audit bypass.** `views/notifications/index.blade.php:138-142`
  "Buka" langsung ke `link_url`, tidak lewat `notifications.open` (redirect +
  recheck + audit). Ganti ke `route('notifications.open', $item['id'])`.
- **MEDIUM — notif pagination.** `notifications/index.blade.php:172-179` hanya
  "Menampilkan x–y dari n"; tidak ada link halaman (service paginate 25). Halaman
  >1 tidak terjangkau.
- **MEDIUM — jobs pagination.** `views/reports/partials/jobs-table.blade.php`
  mengabaikan `$table['pagination']` (service paginate 25). Halaman >1 tidak
  terjangkau.
- **MEDIUM — ReportUiTest tipis.** `tests/Feature/Ui/ReportUiTest.php` hanya 3
  assertion (hub, 1 baris attendance, preview 404). Belum mencakup leave, jobs,
  export state, notif read/unread, filtered-empty, pagination.
- **MEDIUM — duplicate export race.** `ReportExportService.php:77-87` dedupe
  hanya `queued|running` dengan `lockForUpdate()` pada baris yang belum ada;
  dua submit concurrent sama-sama insert → 2 job/file/notif (langgar AC-T15-4).
  Migration `create_report_exports_table` tidak punya unique guard. Pakai
  `IdempotencyService` (tenant+requester+filters_hash) atau unique + recheck
  dalam lock.
- **MEDIUM — in-memory report query.** `ReportQueryService.php:420-520,607-624`
  mematerialisasi seluruh set (s/d 366 hari × 10k employee) di PHP, `usort`,
  lalu paginate in-memory. Risiko OOM/timeout (A12 open). Dorong order/paginate
  ke SQL atau batasi baris.
- **LOW — permissionRevoked.** `ReportQueryService.php:288-291` hardcode
  `permissionRevoked => false`; banner `reports/jobs.blade.php:50-55` mati.
- **LOW — idempotency_key diabaikan.** `ReportExportRequest.php:37` menerima
  `idempotency_key` tetapi `ReportController.php:102-131` tidak meneruskannya ke
  `ReportExportService::request()`.
- **LOW — komponen drift.** `views/reports/partials/table.blade.php:8` memakai
  `x-t11.data-table`, bukan `x-t15.data-table`/`x-t15.job-status`/
  `x-t15.notification-item` (contract §2.1). Perilaku OK, drift kontrak.

Yang sudah PASS: tenant scope fail-closed, cross-tenant 404 / same-tenant 403,
job/export role, self-approval/masking, CSV kolom tetap + formula escaping +
semua baris (chunked), scope snapshot + recheck demotion, job tenant-timezone,
retry 409/idempotent, notif outbox + owner-only recheck, no raw SQL/`{!! !!}`.

**Re-review independen 2026-12-14 (verdict):** T15 **belum accepted**.
- T15-FE: **FINDINGS** — HIGH reset 422 (attendance+leave; filter-bar bahkan
  menandai `aria-disabled="true"` pada link yang justru berfungsi) + MEDIUM
  open-audit bypass, notif pagination, jobs pagination + LOW drift komponen.
- T15-BE: **FINDINGS** — MEDIUM duplicate-export guard + in-memory attendance
  query (leave/jobs sudah SQL-paginated) + LOW `permissionRevoked`/`idempotency_key`.
- Tidak ada critical/high baru di BE. Nuansa: klaim "ReportUiTest hanya 3
  assertion" = PARTIAL (3 method/10 assertion; leave/jobs/export/notif sudah
  dicakup test lain, residual nyata = tak ada assertion UI untuk reset/open/
  pagination). Klaim duplicate-export race = PARTIAL (defect struktural
  terkonfirmasi; "dua submit pasti insert" belum terbukti karena gap lock).
- Hardening LOW tambahan: CSV download (`ReportController.php:218-223`) tanpa
  `Cache-Control: no-store`.

## 3a. Integration findings — pending fix

**T14-integration reviewer (2026-12-14) — FINDINGS, no critical/high:**
- MEDIUM `LeaveEndToEndTest.php:97-101` — assertion edit hanya cek `reason` +
  nama attachment; field prefill utama (`start_date`, `end_date`,
  `leave_policy_id`, `duration_type`, `half_day_period`, `start_time`/`end_time`
  via `timeInput()`) **tanpa assertion**. Tambah draft half-day/hour dan cek
  `input value="YYYY-MM-DD"`, selected `half_day_period`, `value="09:00"`.
- MEDIUM — "failed PATCH keeps old input" belum diuji. Tambah kasus PATCH
  invalid (`reason`/`end_time`) → redirect back + error + form menampilkan
  nilai submit (bukan DB), lalu valid PATCH persist.
- LOW `LeaveEndToEndTest.php:60,172,223` — assertion ke substring markup
  (`'12'`, `tabular">9</dd>`); pakai hook `data-balance-value="ledger"`.
- LOW `LeaveController.php:514-521` — `timeInput()` `substr($value,0,5)`
  buta; format Carbon/`preg_match('/^\d{2}:\d{2}/')`, null bila tidak cocok.
- LOW `LeaveController.php:204` — guard `old() === []` global session; flash
  form lain bisa prefill draft ini. Tag hidden `leave_request_id` /
  bandingkan `old('expected_version')`.
- LOW `LeaveController.php:81,88` — duplikat `$membership = $this->membership();`.

Jangan perbaiki sebelum T14 QA selesai (hindari flaky run). Setelah itu
delegasikan fix T14 (tests + LeaveController) lalu QA/reviewer ulang.

QA T14 (2026-12-14): **PASS**, no critical/high; konfirmasi MEDIUM sama (failed
PATCH old-input tak diuji + true concurrency butuh MySQL); full 396/3026, Pint
384, PHPStan clean.

**T13-integration reviewer (2026-12-14) — FINDINGS, no critical/high:**
- MEDIUM `AttendancePresenter.php:105-107,136-144` — filter `source` menyaring
  `$events`, tetapi `$keys` tetap di-seed dari semua schedule non-cancelled;
  `source=web` masih menampilkan baris schedule bersource `—`, dan hari yang
  punya event `manual` berubah jadi `absent` (event tersaring) alih-alih status
  benar. Contract §2.2 menyebut `source` filter nyata; **tidak ada test**. Ini
  defect BE nyata (di luar file yang diedit worker). Fix: bila `$sourceFilter`
  aktif, buang key tanpa event source cocok; tambah regression test. Route ke BE;
  jangan accepted diam-diam.
- LOW `correction-detail.blade.php:205` — cabang lock pada detail belum diuji;
  `AttendanceE2ETest` hanya cek create-form + list-alert. Tambah assert
  `data-correction-lock` ada saat locked, hilang saat unlock.
- LOW `AttendanceController.php:541` (pre-existing BE) — retry
  `PeriodLockedException` → `attendance.period-locks.index` yang 403 untuk
  Employee; arahkan self-submitter ke `attendance.index`.
- LOW `components/filter-bar.blade.php:63` (shared T09) — Reset link
  `aria-disabled="true"` padahal berfungsi; di luar scope T13, catatan.

Jangan perbaiki sebelum T13 QA selesai. Delegasikan fix T13 (AttendancePresenter
+ tests + view test) lalu QA/reviewer ulang.

QA T13 (2026-12-14): **PASS**, tanpa critical/high/medium/low (full 396/3026,
Pint 384, PHPStan clean). Catatan: QA tidak menguji filter `source`, jadi MEDIUM
reviewer (presenter source filter) tetap berlaku dan wajib diperbaiki.

**T12-integration reviewer (2026-12-14) — FINDINGS, no critical/high:**
- MEDIUM `ApprovalRealSubjectEndToEndTest.php:599-622,519-531` — fixture
  attendance `attendance_event_id => null`; hanya jalur `add` yang terbukti.
  Invariant "event asli immutable; koreksi buat event baru" tak diuji. Fix: seed
  `AttendanceEvent` asli, set `attendance_event_id`, assert `occurred_at/status`
  asli tidak berubah setelah approve.
- MEDIUM `:432-454` — `test_two_approvers_race` sekuensial; engine cek
  `isPending()` sebelum `expectedVersion`, jadi 409 kedua = `already-decided`,
  bukan konflik versi; tak bisa deteksi double-write/ledger race nyata. Fix:
  pakai harness MySQL (`ApprovalConcurrencyMySqlTest`/`LeaveConcurrencyMySqlTest`)
  atau koneksi DB kedua; atau rename jadi "sequential second decision rejected"
  + dokumentasikan concurrency dicakup di tempat lain.
- LOW `:262-271` — cancel cek `acted_for`/`delegation_id` decision, tapi tidak
  audit/outbox metadata (§6). Assert `AuditEvent.changed_fields` + outbox payload.
- LOW `:544-556` — replay idempoten hanya cek `AttendanceEvent` count; tambah
  decision=1, outbox=1, correction version/status, approval instance version=2.
- LOW `:354-365` — wrong-approver 403 same-tenant tanpa denied-audit (hanya leg
  cross-tenant). AC-P08-6 butuh audit.
- LOW `:107` tautologis (`employee_id === id`); `:84` `assertDontSee('Rp')` lemah.
- LOW `:57-171` — replay idempotency leave approval tak diuji (hanya attendance);
  tambah assert `LeaveLedger` count=1, balance 9.00 setelah replay approve.

Jangan perbaiki sebelum T12 QA selesai. Delegasikan fix T12 (tests) lalu
QA/reviewer ulang.

QA T12 (2026-12-14): **PASS**, no critical/high (47/343; full 396/3026 setelah
rerun). Catatan: full run 1 flake `Files/FileServiceTest:53` (lulus isolated +
rerun) — order/env-dependent, bukan T12; perlu ditangani sebagai baseline.
Gap: true concurrency tetap BLOCKED (MySQL); active-delegate approve & leave
replay dijadwalkan di fix worker. **Fix T12 berjalan.**

**Baseline flake (catat, bukan T12/T13/T14):** `tests/Feature/Files/FileServiceTest.php:53`
(`Storage::disk('local')->exists` false) gagal sekali di full run lalu lulus
isolated + rerun. Perlu investigasi terpisah (isolasi storage/urutan) sebelum
release gate.

### Fix round 2 — re-review findings (2026-12-14)

QA konsolidasi SQLite setelah fix: **full 403 passed / 3167 assertions**, Pint
384 files, PHPStan clean (tanpa flake run ini).

**T13 fix re-review — FINDINGS (belum accepted):**
- MEDIUM `AttendancePresenter.php:105-107,698-724` — status/duration/`actual`
  dihitung dari subset event yang sudah difilter source, bukan dari seluruh
  event efektif hari itu. Hari campuran source (self `web` clock-in + HR
  `manual` clock-out) di bawah `source=manual` → baris shift tanpa clock-in →
  status **`absent`** (padahal hadir); KPI absent/incomplete melambung. Fix:
  filter hanya keanggotaan baris by source; hitung status/durasi dari SEMUA
  event efektif untuk key tsb.
- LOW `AttendanceListTest.php:82-85` — regression test belum mencakup (a) hari
  ber-event tanpa schedule di bawah filter source; (b) hari campuran source.
- LOW `AttendanceE2ETest.php:230-232` — komentar klaim "Employee 403" tanpa
  assertion request; branch sendiri teruji.

**T14 fix re-review — FINDINGS (belum accepted):**
- MEDIUM `LeaveController.php:210-212` — guard stale-old-input di-key pada
  `expected_version`, bukan identitas draft/form. Setiap draft mulai version 1;
  halaman edit juga memuat form submit yang old input-nya membawa
  `expected_version` + `idempotency_key` tanpa tanggal. Akibat: failed submit
  validation (redirect ke edit) → `oldBelongsToDraft` true → tanggal/policy/
  durasi/reason render **blank** (DB utuh). Juga failed PATCH draft A (v1)
  meracuni edit draft B (v1) dalam jendela flash satu request → nilai salah bisa
  dipersist. Fix: syaratkan `($oldInput['action'] ?? null)==='draft'` DAN marker
  draft-scoped (flash `leave.edit_draft_id` atau hidden draft-id) dibandingkan
  `$leaveRequest->id`; version tetap cek concurrency. Tambah test kedua jalur.
- LOW `LeaveController.php:208-217` — error bag masih global; stale error bisa
  tampil di atas field DB-prefill. LOW `timeInput` `99:99` lolos (acceptable,
  tambah unit test normalisasi). LOW detail summary masih cetak `09:00:00`
  (pre-existing, di luar file fix).

T12 fix re-review (2026-12-14): **PASS**, no critical/high; hanya low kosmetik
(nama tenant "Race" sisa rename, assertion echo vs immutability eksplisit,
`assertDontSee` label-proxy, "no form" check lemah, comment MySQL "run by
orchestrator" padahal `phpunit.mysql.xml` belum mencakup). Acceptance T12 tetap
ditahan sampai MySQL concurrency + build dijalankan.

Fix round 2 (T13 status-from-all-events, T14 draft-scoped guard) berjalan.

**Hasil round 2 (2026-12-14):**
- QA konsolidasi SQLite: **full 407 passed / 3220 assertions**, Pint 384, PHPStan clean.
- Re-review T13 fix2: **PASS** (low: kolom Sumber menampilkan "Manual" saat `source=web` mixed day; test gap source+status; duplikasi loop). Re-review T14 fix2: **PASS** (low: error submit tak relevan tampil di edit; test gap error-clearing/marker).
- MySQL (almira_test, `phpunit.mysql.xml` + file eksplisit): Approval concurrency **6/25**, Attendance **8/30**, Leave concurrency **9/33**, Reports **5/23** — semua PASS.
- MySQL Foundation: semula **1 failure** `FoundationSchemaTest.php:118` (test basi meng-assert tabel T13/T14/T15 ABSEN). Diperbaiki: test kini assert tabel T13/T14/T15 ADA + guard hanya R2 (payroll/asset/reimbursement/loan) yang memang belum ada. Foundation MySQL **26/199 PASS**.
- **Build: `npm run build` PASS** (Vite, 5.44s).
- **T12/T13/T14-integration ACCEPTED** 2026-12-14.

Catatan: project `phpstan.neon` paths = `app,routes,database` (tests TIDAK termasuk gate). Temuan PHPStan di tests/Feature/Leave (`LeavePolicyBalanceTest.php:197`, `LeaveTestCase.php:249`) hanya muncul bila tests dianalisis eksplisit — bukan gate, catat untuk cleanup opsional.

### T15-Fix-Review (2026-12-14) — fix selesai, QA/MySQL pending

Worker backend menyelesaikan T15 findings: reset 422 (attendance/leave), open-audit
(`notifications.open`), duplicate-export guard (migration baru
`2026_12_14_000026_add_active_key_to_report_exports_table.php`: `active_key` CHAR(64)
nullable unique + `IdempotencyService` operation `reports.export.request`,
forward `idempotency_key`), pagination notif/jobs (`fullUrlWithQuery`), attendance
query chunked (ATTENDANCE_CHUNK=100 + windowed page, CSV all-rows chunked),
`permissionRevoked` diturunkan dari service. Drift `x-t15` di-skip (tak ada
referensi; pakai T09). Targeted suite 36/226, Pint 9 files, PHPStan clean.

Belum dijalankan: MySQL concurrency `tests/Integration/Reports/ReportExportConcurrencyMySqlTest.php`
+ benchmark 10k (dicatat untuk orchestrator/T24). QA/reviewer final belum.

### Dashboard-R1 (2026-12-14) — impl selesai, reviewer pending

DashboardService role-aware (HR/Admin tenant-wide, Manager direct report, Employee
self, Auditor aggregate/audit), widget permission-gated, tenant fail-closed, no PII,
notifikasi query model langsung. Tests 14/149, Pint/PHPStan clean. Tidak ada
migration/route/shared edit.

**Sudah diperbaiki:** `tests/Feature/Http/DashboardTest.php` kini seed Admin ber-role
+ data, assert tidak menyentuh `employee_private`, query tabel domain wajib
membawa `tenant_id` (regex lintas dialek), dan scan semua `dashboard/partials/**`.
Screenshot 390/768/desktop **belum** dibuat (residual).

### Hasil tiga task (2026-12-14) — accepted

**Dashboard-R1 accepted**: `/app` role-aware (HR/Admin tenant-wide, Manager
direct report, Employee self, Auditor aggregate/audit), widget permission-gated,
tenant fail-closed, no PII, delegasi per-fitur. Fix round menutup self-scope
leak (HIGH) + Manager-without-direct-report + filter cancelled + regex dialek.
Tests 21/311. Reviewer PASS. Residual: screenshot multi-viewport belum.

**T15-Fix-Review accepted**: reset 422, `notifications.open` audit, duplicate
export guard (`active_key` unique + `IdempotencyService`, migration
`2026_12_14_000026`), chunked + streaming CSV dengan k-way merge urutan global,
page-cap notice, `config/reports.php`. Reviewer final PASS (low/info saja).
MySQL concurrency 3/11 (harness diperbaiki: Queue::fake + READ COMMITTED +
beforeExecuting; guard produksi tak berubah).

**T11-View-Gap accepted**: `employees/edit.blade.php` form (version/optimistic
lock, error ringkasan, no payroll) + organization struktur/statuses/masters
screens (partial tak orphan). Security fix: field privat hanya ditulis bila
`EmployeePolicy::viewPrivate` (server-side), `ConflictException` → 409.
Tests 64/428. Reviewer PASS (low: audit changedFields bisa menyesatkan; copy
notice; normalisasi mati).

**Konsolidasi pasca-tiga-task**: SQLite full **461/3763**, Pint 396, PHPStan
clean, `npm run build` PASS; MySQL Foundation 26/199, Employee 7/17,
Authorization 6/14, Reports 8/34.

**Next:** `T11-integration` sekarang **ready** (view gap tertutup). T15 fully
accepted (lihat di bawah). Screenshot Dashboard multi-viewport belum.

### T15-integration (2026-12-15) — accepted

FE/BE sign-off accepted lalu T15-integration dijalankan. Worker backend: tidak ada
perubahan produksi diperlukan — grep `preview|mock|fixture|dummy|data-preview|sample`
di routes/controllers/services/requests/policy/views reports+notifications = **0**;
route produksi lengkap (8 reports: index/attendance/leave/jobs/exports.show/download/store/jobs.retry;
4 notifications: index/open/read/read-all); **0 preview route**. Tambah E2E real-DB:
`ReportFilterE2ETest`, `ReportMaskingAccessE2ETest`, `ReportDownloadSecurityE2ETest`,
`ReportJobStateE2ETest` + `NotificationTest` audit. Coverage: empty/filled, filter
date/branch/status, forbidden fields (NIK/NPWP/salary/payroll) di HTML/JSON/CSV,
cross-tenant 404/403, HR vs Auditor, permission dicabut sebelum download + audit,
link expired 410, scan pending/rejected 403, job 4-state render, retry Admin-only
idempotent/409 (idempotency-conflict branch diuji via export failed kedua), notif
read/read-all/open audit. Reviewer: no critical/high; 2 medium test-rigor fixed
(masking recursive key denylist; idempotency-conflict branch). E2E SQLite-only;
MySQL Reports integration (8/34) dijalankan terpisah. **T15 accepted 2026-12-15.**

### T11-integration (2026-12-15) — accepted

Worker backend menemukan & memperbaiki 1 bug glue nyata: `EmployeeController::wizardView()`
mengirim `errors => []` yang menimpa `ViewErrorBag` (error wizard tak pernah tampil)
dan `old` tidak mengambil old input sesi. Fix: baca error bag sesi ke map
field→messages, merge old input allowlist, paksa `invite_now` dari old input
(checkbox unchecked pada step-3 gagal), plus test escaping metacharacter. Tambah
E2E `EmployeeEndToEndTest` (10 test) + `OrganizationEndToEndTest` (5 test): wizard
4-step valid/invalid + old input, duplicate employee_number per tenant, masking
per role, assignment/archive/invitation, cross-tenant 404, role 403, stale 409,
organization hub/structure/statuses/masters CRUD/archive + negatif. No
fixture/mock/preview di produksi; route tetap; tidak ada view/route/request diubah
selain glue wizard. Targeted Employee+Organization 78/737 (Employee 56/564 setelah
low fix), SQLite full 487/5863, Pint 402, PHPStan clean, build PASS, MySQL
Foundation 26/199 + Employee 7/17 + Authorization 6/14 + Reports 8/34. Reviewer no
critical/high/medium (low checkbox + escaping fixed). **T11-integration accepted.**

**Sisa release:** UAT HR cuti/absensi, test negatif MySQL (eksekusi gate),
migration fresh/upgrade, screenshot Dashboard multi-viewport. Semua task
implementasi/integrasi R1 sudah accepted.

## 3b. Aksi berikutnya

0. **Gelombang integration T12/T13/T14 — SELESAI & ACCEPTED 2026-12-14.**
1. **T15-Fix-Review — ACCEPTED 2026-12-14** (reset 422, open-audit,
   duplicate-export `active_key` unique + idempotency + MySQL concurrency,
   chunked/streaming query + page-cap notice, pagination). Reviewer final PASS.
2. **T11-View-Gap — ACCEPTED 2026-12-14**: employee edit form + organization
   screens + private-field server authz. `T11-integration` kini **ready**.
3. **Dashboard-R1 — ACCEPTED 2026-12-14**: role-aware home. Residual: screenshot
   multi-viewport belum.
4. **T11-integration accepted 2026-12-15** (E2E W02/W03 + wizard glue fix).

5. Sisa release: UAT HR cuti/absensi, test negatif MySQL (eksekusi gate),
   migration fresh/upgrade, screenshot Dashboard multi-viewport.
6. **MySQL catatan:** `phpunit.mysql.xml` hanya testsuite Foundation;
   `Foundation/Employee/Authorization/Reports` dijalankan eksplisit (lulus).
7. Jangan paralelkan T05/T06/T07; schema/auth/Policy berurutan.
8. Aturan split dan ownership: `docs/11-ui-first-parallel.md`; task:
   `tasks/PH2.md`, `tasks/T09-Fix-T11.md`, `tasks/T15-Fix-Review.md`,
   `tasks/T11-View-Gap.md`, `tasks/Dashboard-R1.md`, dan
   `tasks/Txx-{contract,FE,BE,integration}.md`.

## 4. Status keputusan

| ID | Status | Catatan |
|---|---|---|
| A01 | APPROVED | Scope R1 |
| A02 | APPROVED 2026-12-11 | Laravel 13/PHP 8.4/MySQL 8.4 LTS/Node 24; compose `almira-hris`; dev 8081 |
| A03 | APPROVED R1 | User global + membership; email login unik global; employee link opsional; ULID; role pada membership |
| A04 | APPROVED R1 | Admin/HR/Manager/Employee (+Auditor); direct reports; satu level; delegasi; self-approval deny; field mask |
| A05 | DEFERRED | Payroll R2 |
| A06 | APPROVED R1 | Web clock + manual + CSV; koreksi approval; lock bulanan; overnight; clock_in/out |
| A07 | APPROVED R1 | Fixed/anniversary/unlimited; unit hari; half-day disiapkan; negative default deny; ledger; lampiran 5×10 MB |
| A08 | APPROVED R1 | Local private storage; scanner status + stub dev; Mailpit; queue/cache/session database |
| A09 | DEFERRED | Mobile R3 |
| A10 | APPROVED R1 | Database session; idle 8j/absolute 12j; reset 60m; invitation 72m; MFA deferred |
| A11 | DEFERRED | Tidak ada migrasi data riil R1 |
| A12 | OPEN | SLA/performa; T24, bukan blocker awal |

Rincian: `docs/01-decisions.md`.

Residual non-blocker: AC-P03-2 masih menandai status marital/agama sebagai
"menunggu persetujuan HR" (observed, bukan field wajib final). Ini tidak
memblokir T04; putuskan saat T11 validasi employee.

## 5. Prompt T04 (selesai 2026-12-11; arsip)

```text
Task: T04 — Laravel/Blade init & pipeline (Almira HRIS Web R1)
Tujuan: Menyiapkan aplikasi Laravel 13 + Blade + MySQL 8.4 + Vite/Node 24 di
backend/, beserta compose project `almira-hris` yang terisolasi dan pipeline
verifikasi lokal. Belum ada fitur domain.

Scope file: backend/** saja. Termasuk backend/compose.yaml, backend/Dockerfile,
backend/.env.example, backend/composer.json, backend/package.json,
backend/routes/web.php, backend/tests/**, backend/phpstan.neon,
backend/pint.json, backend/scripts/verify.sh. Jangan mengubah root
scripts/verify.ps1, docs/**, STATUS.md, HANDOFF.md, tasks/** (orchestrator).

Baca:
- AGENTS.md
- docs/01-decisions.md A02/A03/A08/A10 (approved)
- docs/02-architecture.md bagian stack, folder target, request flow, tenancy
- docs/03-data-dictionary.md konvensi + catatan migration T05 (jangan buat
  migration domain di T04)
- docs/04-acceptance.md AC-P01/AC-X08 (health/auth skeleton saja)
- docs/06-security.md session/CSRF/secret
- docs/07-test-plan.md lapisan static/unit/feature
- docs/09-docker.md (stack, compose, port, volume, network)
- tasks/PH1.md T04

Batasan:
- Jangan membuat migration/model/Policy/domain fitur (employee, attendance,
  leave, approval). Itu T05+.
- Jangan mengerjakan payroll/mobile/R2.
- Jangan membuat CI vendor (.github/workflows dll) karena belum diputuskan.
- Jangan commit/push/deploy.
- Jangan menyentuh container/volume/network `wadesk`/`hrmgo` atau project lain.
- Jangan memakai data nyata/screenshot/aset Talenta.
- Jangan mengubah docs/reference/.
- Jangan pull image besar selain `node:24-bookworm-slim` yang sudah disetujui.
- Gunakan `docker compose -p almira-hris -f backend/compose.yaml ...`; jangan
  `docker compose down` global.

Acceptance terukur:
1. backend/artisan ada; `php artisan about` menunjukkan Laravel 13 + PHP 8.4.
2. `backend/compose.yaml` valid (`docker compose config`); service app + db;
   network/volume berprefix `almira-hris`; tanpa `container_name`; port web
   127.0.0.1:8081; DB 3307 opsional; node profile build; mailpit opsional.
3. `composer install` sukses; `php artisan migrate:fresh --seed` sukses di
   MySQL 8.4 (hanya migration default Laravel + seed default).
4. `php artisan test` lulus (minimal health/example test).
5. `vendor/bin/pint --test` lulus; `vendor/bin/phpstan analyse` lulus dengan
   level yang dicatat (minimal level 5; dokumentasikan baseline).
6. `npm ci` + `npm run build` lulus dengan Node 24.
7. `curl http://127.0.0.1:8081/health` -> 200 (route health sederhana).
8. `.env.example` hanya placeholder; `.env` tidak di-commit; APP_KEY tidak
   nyata di repo.
9. Tidak ada container/volume/network wadesk/hrmgo yang berubah; `docker
   compose ls` menunjukkan project almira-hris.
10. Tidak ada kode domain/R2; tidak ada commit/push.

Verifikasi (dari root repo):
  docker compose -p almira-hris -f backend/compose.yaml config
  docker compose -p almira-hris -f backend/compose.yaml up -d db
  docker compose -p almira-hris -f backend/compose.yaml run --rm app composer install
  docker compose -p almira-hris -f backend/compose.yaml run --rm app php artisan migrate:fresh --seed
  docker compose -p almira-hris -f backend/compose.yaml run --rm app php artisan test
  docker compose -p almira-hris -f backend/compose.yaml run --rm app vendor/bin/pint --test
  docker compose -p almira-hris -f backend/compose.yaml run --rm app vendor/bin/phpstan analyse
  docker compose -p almira-hris -f backend/compose.yaml --profile build run --rm node npm ci
  docker compose -p almira-hris -f backend/compose.yaml --profile build run --rm node npm run build
  docker compose -p almira-hris -f backend/compose.yaml up -d app
  curl -i http://127.0.0.1:8081/health
  docker compose -p almira-hris -f backend/compose.yaml ps
  docker compose ls

Laporan: outcome, file diubah, perintah/tes + hasil aktual, versi image/PHP/
MySQL/Node, blocker, bukti (log ringkas), konfirmasi tidak menyentuh
wadesk/hrmgo, dan daftar yang belum dikerjakan (domain T05+).
```

## 6. Konflik/catatan yang harus dijaga

- **Mapping W**: gunakan referensi PRD-WEBSITE (W02 = P02–P03, W03 = P04,
  W04 = P05, W05 = P06–P07, W06 = P08). Jangan kembali ke mapping lama.
- **Versi host**: dokumen lama mencatat host Windows Node 26.13.1/npm 11.20.0/
  Git 2.56.0; sesi T02 berjalan di WSL dengan Node 22.22.1/npm 9.2.0/Git
  2.53.0. Baseline proyek = container. Catat environment saat test.
- **Image `sail-8.4/app`**: referensi versi, dibangun project lain; jangan
  jadikan dependensi compose Almira.
- **T04 belum dimulai**: jangan menandai `in progress`/`accepted` tanpa
  instruksi dan bukti runtime.
- **Docker**: jangan menghentikan/menghapus/memakai database container
  `wadesk`/`hrmgo`. Jangan `docker compose down` global.

## 7. Aturan penting

- Orchestrator tidak mengedit kode aplikasi; worker yang mengerjakan.
- Jangan memakai folder `D:\Almira-HRIS` sebagai build input. Hanya
  `docs/reference/` yang boleh dibaca.
- Jangan menyalin evidence, screenshot, public bundle, schema PostgreSQL, atau
  aset Talenta.
- Jangan mengerjakan payroll/mobile di R1.
- Jangan commit/push/deploy tanpa instruksi pengguna.
- Setiap task accepted butuh test/evidence; `BLOCKED` bukan `PASS`.

## 8. Jika memakai worker

- Setiap spec worker self-contained: tujuan, file yang boleh diubah,
  acceptance, perintah verifikasi.
- Jangan menjalankan beberapa worker yang mengubah migration/schema yang sama
  secara paralel. Urutkan T05–T07, lalu paralelkan UI/test yang independen.
- FE paralel maksimal 3–4 worker; scope file harus disjoint; komponen shared,
  CSS global, layout, dan route dibekukan. FE tidak membuat route aplikasi.
- Setelah worker selesai, orchestrator membaca laporan dan memperbarui
  `STATUS.md`/`HANDOFF.md`.

## 9. Catatan permission

- Orchestrator: `shell`, `question`, edit `STATUS.md`/`HANDOFF.md`/`tasks/**`,
  dan edit `docs/01-decisions.md`/`docs/03-data-dictionary.md`/
  `docs/04-acceptance.md` = **allow**.
- Pada sesi ini, tool `edit` menolak path dokumen karena pencocokan permission;
  perubahan dokumen diterapkan lewat `shell`. Jangan mengubah permission tanpa
  instruksi pengguna.
- Global `opencode.jsonc`: `external_directory` = allow; `read *.env` dan
  `*.env.*` = allow. Jangan commit `.env`.
