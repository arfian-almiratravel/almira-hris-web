# STATUS — Almira HRIS Web R1

Terakhir diperbarui: 2026-12-14
Fokus saat ini: **T12/T13/T14-integration accepted; T15 findings pending**

## Legend

`planned` · `ready` · `in progress` · `in review` · `verified` · `accepted` · `blocked`

## PH0 — Keputusan

| Task | Status | Owner | Dep | Bukti / catatan |
|---|---|---|---|---|
| T01 — Scope & acceptance R1 | **accepted** | Pengguna + orchestrator | — | `docs/04-acceptance.md` disetujui 2026-12-11; traceability P01–P08/P18/T15 + W01–W06/W13; 92 acceptance ID; deferred eksplisit; QA re-review PASS. |
| T02 — Verifikasi toolchain | **accepted** | Orchestrator | T01 | Docker 29.9.3/29.9.3 + Compose v5.7.0 terverifikasi; A02 APPROVED: Laravel 13/PHP 8.4/MySQL 8.4 LTS/Node 24, compose `almira-hris`, dev 8081; `docs/09-docker.md`. |
| T03 — Data dictionary & invariant | **accepted** | Orchestrator | T01 | `docs/03-data-dictionary.md` FINAL R1; A03/A04/A06/A07/A08/A10 APPROVED 2026-12-11; reviewer PASS setelah fix approval_instances/delegasi/ULID/migration order. |

## PH1 — Fondasi

| Task | Status | Owner | Dep | Bukti / catatan |
|---|---|---|---|---|
| T04 — Laravel/Blade init & pipeline | **accepted** | backend | T02, T03 | Laravel 13.46/PHP 8.4.28/MySQL 8.4.13/Node 24; compose `almira-hris`; 5 tests, Pint 28 files, PHPStan level 5, health 200 stateless; full `verify.sh` PASS; reviewer PASS. |
| T05 — Migration fondasi & fixture | **accepted** | backend | T03, T04 | 12 migration; 25 tabel fondasi; ULID/FK/unique; Spatie ULID; seed 2 tenant; upgrade T04→ULID PASS; 27 full tests, 26 MySQL tests; reviewer PASS. |
| T06 - Session web & auth lifecycle | **accepted** | backend | T05 | Auth/session/middleware/reset/user menu; 32 auth tests; reviewer/QA PASS; route produksi terproteksi. |
| T07 — Spatie/Policies & tenant scope | **accepted** | backend | T06 | 60 feature + 6 MySQL; fail-closed tenant scope; QA/reviewer PASS |
| T08 — Route web, Form Request, error | **accepted** | backend | T03, T07 | 35 Http tests + regression; `/app`; error/request/list query; correlation; QA/reviewer PASS |
| T09 — Blade tokens & components | **accepted** | blade-ui | T04 | Token/Inter/light-only; AppShell + 11 komponen; katalog `/design-system`; a11y/responsive; 12 UI tests; screenshot 390/768/1440 + dialog/no-JS; reviewer PASS. |
| T10 — Audit, file, queue, outbox | **accepted** | backend | T05, T07 | 53 feature + 6 MySQL; atomic outbox/redaction/file guard; QA/reviewer PASS |

## PH2 — HR inti (UI-first parallel)

Aturan: `docs/11-ui-first-parallel.md`. Task: `tasks/PH2.md`.

| Fitur | Contract | FE | BE | Integration | Catatan |
|---|---|---|---|---|---|
| T11 Employee & Organization | **approved** | **accepted** | **accepted** | blocked | T11-BE backend accepted; sisa view gap edit/org + T09-Fix-T11 untuk integration |
| T12 Approval | **accepted** | **accepted** | **accepted** | **accepted** | E2E real subject + fix; re-review PASS; MySQL concurrency 6/25; SQLite full 407/3220; build PASS |
| T13 Attendance | **approved** | **accepted** | **accepted** | **accepted** | Fix lock UI + source filter (status dari semua event); re-review PASS; MySQL 8/30; build PASS |
| T14 Leave | **approved** | **accepted** | **accepted** | **accepted** | Fix edit-prefill + draft-scoped guard; re-review PASS; MySQL 9/33; build PASS |
| T15 Reports & Notifications | **approved** | **in review** | **in review** | blocked | QA final PASS tanpa critical/high; reviewer temuan dikonfirmasi: HIGH reset 422 + MEDIUM open-audit/pagination/duplicate-export/in-memory. Perbaiki dulu (HANDOFF). |
| T09-Fix-T11 | **accepted** | backend | T09, T11-FE | DataTable fullUrlWithQuery/sort_key; full 376/2669; Pint 381; PHPStan clean. |

### Jalur paralel

- **UI track:** T11-contract → T11-FE-1/2/3 → T12-contract → T12-FE → ...
- **Backend track:** T06 → T07 → T10 → T11-BE → T12-BE → ...
- **Integration:** setelah FE + BE masing-masing selesai.
- FE memakai fixture test/local; mock tidak masuk route produksi.

**T11-FE slices:** `T11-FE-1` directory + filter, `T11-FE-2` detail + organization,
`T11-FE-3` wizard create. Ketiganya **accepted**; file shared dibekukan.

## R1 release gate

| Gate | Status | Catatan |
|---|---|---|
| Acceptance R1 | accepted (T01) | `docs/04-acceptance.md` approved; release gate eksekusi belum |
| Test negatif tenant/authorization/idempotency | planned | Wajib MySQL |
| UAT HR cuti/absensi | planned | |
| Migration fresh + upgrade | planned | |
| Docs/status/handoff | in progress | PH0 evidence lengkap |

## Blocker aktif

1. **T15-FE/T15-BE in review.** Reviewer (2x) konfirmasi temuan: HIGH reset 422;
   MEDIUM open-audit bypass, notif/jobs pagination, duplicate-export race,
   in-memory report query; LOW drift. Detail di `HANDOFF.md` §3a. Perbaikan
   ditahan karena T15 read-only di wave ini — perlu keputusan pengguna.
2. **T12/T13/T14-integration ACCEPTED** 2026-12-14: SQLite full 407/3220,
   MySQL concurrency (Approval 6, Attendance 8, Leave 9, Reports 5) + Foundation
   26/199, Pint 384, PHPStan clean, build PASS, re-review PASS.
3. **T11-integration** menunggu view gap master organisasi dan halaman edit.
4. **T15-integration** menunggu T15-FE/BE accepted (setelah fix findings).
5. **A12** SLA/performa masih OPEN; T24 nanti, bukan blocker awal.
6. **CI vendor, hosting, browser minimum** belum diputuskan.
7. **Root `scripts/verify.ps1`** masih host/PowerShell; pipeline T04 ada di
   `backend/scripts/verify.sh`.

## Evidence sesi 2026-12-11

- Persetujuan pengguna: T01 accepted; A02 penuh; bundel A03/A04/A06/A07/A08/A10
  disetujui.
- QA read-only review `docs/04-acceptance.md`: 18 temuan high/medium/low
  diperbaiki; re-review PASS.
- Docker client/server 29.9.3; Compose v5.7.0. Image lokal diverifikasi tanpa
  pull/build: `serversideup/php:8.4-cli` (PHP 8.4.28, Composer 2.11.2),
  `mysql:8.4` (8.4.13), `sail-8.4/app` (referensi, milik project lain),
  `node:20`/`php:8.2` EOL, `axllent/mailpit`.
- Container `wadesk`/`hrmgo` tidak diubah; tidak ada `docker compose down`,
  prune, atau pemakaian volume/network proyek lain.
- Pada akhir PH0 belum ada aplikasi Laravel; setelah T04/T05/T09, backend
  Laravel sudah ada (lihat bukti di atas). Tidak ada commit, push, atau deploy.
- `docs/03-data-dictionary.md` FINAL R1: 776 baris, 31 tabel, ERD, invariant,
  deferred R2, catatan migration T05. Reviewer read-only PASS setelah fix
  `approval_instances`, delegasi (`acted_for`/`delegation_id`), ULID role,
  migration order, absolute session TTL, dan `audit_events.tenant_id` nullable.
- T04: `backend/` Laravel 13.46, PHP 8.4.28, Composer 2.11.2, MySQL 8.4.13,
  Node 24; compose `almira-hris`; `php artisan test` 5 passed/13 assertions;
  Pint 28 files; PHPStan level 5; `npm ci`/build; `/health` 200 JSON tanpa
  session/cookie; `bash backend/scripts/verify.sh` PASS end-to-end. Reviewer
  PASS. Container `almira-hris-app-1`/`-db-1` berjalan; wadesk/hrmgo tidak
  berubah.
- T05: 12 migration, 25 tabel fondasi (identity/membership/org/employee +
  framework), Spatie ULID, seed 2 tenant; upgrade T04→ULID PASS; full tests
  27/176; MySQL constraint 26/190; Pint 73; PHPStan bersih; tidak ada tabel
  transaksi. Reviewer PASS.
- T09: token CSS + Inter + light-only; AppShell dan komponen reusable; katalog
  `/design-system` (local/testing); 12 UI tests/114 assertions; build PASS;
  screenshot `/tmp/almira-t09-screens` (390/768/1440, dialog, no-JS).
  Reviewer PASS.

- T11-FE: FE-1/2/3 **accepted**; directory/detail+wizard/organization; fixture test/local; full tests 81/601; FE UI tests 54/425; Pint 82; PHPStan clean; npm build PASS; QA per-slice PASS; reviewer no critical/high; screenshots `/tmp/almira-t11-fe-screens`.

- T06: 32 auth tests PASS; route produksi terproteksi; DB dev 2 tenant/8 user/5 employee/9 membership; QA/reviewer PASS.
- T12/T13/T14-FE: full suite 182 passed/3148 assertions; T12 22, T13 25, T14 22 UI tests; Pint 115; PHPStan clean; build PASS; screenshots `/tmp/almira-t12-t14-screens`.

- T07: 55 feature authz + 6 MySQL (`almira_test`); full 258/3927; Pint 169; PHPStan clean; guard SQLite mencegah wipe dev.
- T15-FE: 21 UI tests/383; `npm run build` PASS; route produksi T15; screenshots `/tmp/almira-t15-screens`.
- Insiden: DB dev `almira` sempat kosong setelah test; dipulihkan `migrate:fresh --seed` → 2/8/5/9; T07 guard ditambahkan.

- T08: 26 Http + 52 regression PASS; route `/app` protected; error 403/404/409/422/500; FormRequest/ListQuery; route produksi.
- T10: 36 feature + 3 MySQL tests; audit/file/outbox/idempotency; 4 migration applied dev; dev seed 2/8/5.
- Full suite 320/4309; Pint 210; PHPStan clean; T15-FE final build PASS.

- T09-Fix-T11 accepted: DataTable sort/pagination fullUrlWithQuery, sort_key presenters, T11+T12 query preservation tests; full 376/2669, Pint 381, PHPStan clean.
- T12/T13/T14-integration **accepted 2026-12-14**: approval E2E real subject, attendance lock+source filter, leave prefill+draft-scoped guard; 2 putaran fix; SQLite full 407/3220; MySQL concurrency Approval 6/25, Attendance 8/30, Leave 9/33, Reports 5/23, Foundation 26/199; Pint 384; PHPStan clean; `npm run build` PASS.
- T15-FE masih in review: `ReportUiTest` production sudah ada; preview dihapus permanen dan **bukan** syarat acceptance. T15-BE menunggu perbaikan findings (HIGH reset 422 dll.).

Lihat `docs/01-decisions.md`, `docs/03-data-dictionary.md`,
`docs/04-acceptance.md`, `docs/09-docker.md`, `docs/10-decision-brief.md`, dan
`HANDOFF.md`.
