# QA / acceptance matrix — PROPOSED

## Tambahan penerimaan stack 9 Desember 2026
S01–S08 pada [keputusan stack](10-approved-stack.md) belum diimplementasikan. Verifikasi migration pada MySQL, session/CSRF web, expiry/revokasi Sanctum, cache permission tenant Spatie, Policies pada web/API/job, penolakan akses lintas perusahaan, dan larangan self-approval. Bandingkan hasil transaksi web dan Flutter; uji token secure storage, logout perangkat, pagination/error API dan build Android/iOS. Tujuh tes pilot Python yang lulus bukan bukti stack baru. Referensi pengujian PostgreSQL di bawah bersifat historis; target aktif MySQL.

Status seluruh pengujian aplikasi di bawah: **NOT RUN**. Belum ada implementasi rekonstruksi. Pemeriksaan file dokumentasi/kontrak dipisahkan dalam `validation-report.json`; lulus parser bukan lulus security/runtime test. Bukti UI E## berasal dari `../evidence/observations.md` dan tidak membuktikan mutation/backend.

## Acceptance dan traceability
| ID | Kebutuhan / sumber | Skenario | Hasil yang harus dibuktikan | Level |
|---|---|---|---|---|
| QA01 | Tenant isolation, desain | Tenant A memakai UUID employee B pada list/detail/update/report | Tidak bocor data; detail 404; audit denied; tidak ada write | Integration/security |
| QA02 | Tenant isolation | Koneksi pool dipakai A lalu B; context tidak di-set | Scope tidak tertinggal; tanpa context tidak ada row | Database |
| QA03 | Role UI E44; desain permission | Employee mencoba compensation dan role grant | 403, field salary tidak ada di DTO umum | API/security |
| QA04 | Employee E02/E38 | Tambah fixture lewat wizard, invalid required/date/email | Error terhubung field; tidak ada partial employee | E2E/domain |
| QA05 | Employee uniqueness | Dua transaksi employee_number sama di tenant sama/berbeda | Sama ditolak; beda diizinkan | Database |
| QA06 | Employee optimistic lock | Dua editor version sama | Satu berhasil, kedua 412 dan data tidak hilang | Integration |
| QA07 | Attendance E09/E41 | Clock retry dengan client_event_id sama | Tepat satu immutable event | Concurrency |
| QA08 | Shift E41 | Shift 22:00–06:00 Asia/Jakarta melewati tanggal UTC | Workday diturunkan dari schedule, durasi benar | Domain |
| QA09 | Time off E08/E48 | Draft→submit; field policy/date/reason kosong | Validasi server; UI required label bukan satu-satunya guard | E2E/API |
| QA10 | Policy E39 | Fixed balance, anniversary, unlimited | Rule per policy version; unlimited tidak salah jadi zero balance | Domain |
| QA11 | Cuti atomik | Dua approval concurrent menghabiskan saldo sama | Tidak saldo negatif jika dilarang; satu debit per request | Concurrency |
| QA12 | Approval E43 | Approver salah, tahap belum aktif, self-approval | Ditolak; audit; tidak mengubah request/balance | Security |
| QA13 | Cuti reversal | Retry cancel approved request dua kali | Satu reversal ledger, saldo tepat | Domain/integration |
| QA14 | File E48 | 6 files, >10 MB, mismatch MIME, malware fixture | Ditolak/quarantine; belum scan tidak downloadable | Security/E2E |
| QA15 | Cutoff E42 | Start 1 dan 21, Februari/leap-year, prior attendance period | Period boundaries sesuai golden case finance | Domain |
| QA16 | Payroll E17/E47 | Golden employee with allowance/deduction/employer benefit | Decimal totals tepat dan trace rule version lengkap | Domain |
| QA17 | Payroll finalization | Preparer mencoba finalize, missing employee/error count >0 | Ditolak; review belum lengkap tidak bisa final | API/security |
| QA18 | Payroll immutability | Update/delete/add item/component setelah final | Semua ditolak di DB dan API; adjustment run terpisah | Database/API |
| QA19 | Payroll retry | Worker crash setelah result commit sebelum ack | Resume tanpa double item/notification | Fault injection |
| QA20 | Report E35/E49 | User hanya boleh Personal memilih Payroll fields | Field unavailable dan server menolak request tampered | Security |
| QA21 | Report lifecycle | Membership dicabut setelah job dibuat | Worker/download revalidate; data tidak dikirim | Integration |
| QA22 | CSV output | Cell diawali =,+,-,@ atau tab | Formula injection escaped; tipe data tervalidasi | Security |
| QA23 | Access audit E31 | Allowed/denied actions, domain rollback | Audit ada tanpa raw body/token/salary | Integration |
| QA24 | Queue E32 | Provider down lalu sehat, duplicate event | Backoff/dead letter/replay idempotent | Fault injection |
| QA25 | UI accessibility | Keyboard-only table/filter/modal; screen reader | Focus/labels/error announce; tidak ada keyboard trap | Accessibility |
| QA26 | UI responsiveness | 390px, 768px, desktop; panjang teks Indonesia | Tidak clipped action; tabel scroll terarah | Visual |
| QA27 | Localization | Bahasa Indonesia/English, timezone dan decimal | Label/status konsisten; tidak mengubah stored money/date | E2E |
| QA28 | API limits | Cursor tamper, limit=1000, invalid sort, SQL payload | 4xx; max 100; query parameterized | API/security |
| QA29 | Migration | Empty DB dan previous schema, rollback image | Migration checksum valid; compatible rollback | Integration |
| QA30 | Backup | Restore to isolated environment | RPO/RTO terukur, ledger/payroll reconciled, outbound off | Recovery drill |
| QA31 | Performance target | 10k synthetic employees tenant, 50 concurrent readers | p95 <500ms target, no cross-tenant cache keys | Load |
| QA32 | Authentication | Invalid issuer/audience, expired session, CSRF | Ditolak, generic error, no secret logging | Security |
| QA33 | Domain extensions E15/E16/E25/E29 | Reimbursement/loan/task/asset lifecycle | Spec modul tambahan lengkap sebelum parity dinyatakan | Product acceptance |

## Data uji
Gunakan dua tenant sintetis A/B; membership employee, manager, HR, preparer, reviewer, auditor; employee tanpa manager, terminated, transfer unit; schedule overnight; Februari leap-year; policy fixed/unlimited/anniversary; payroll amount decimal dan rounding edge. Semua nama/alamat/email palsu di domain example.invalid; tidak menyalin screenshot atau data employee target ke fixture. Golden payroll ditandatangani finance, memiliki expected amount, rule effective date dan alasan.

## Coverage versus target UI
Core desain mencakup employee, organization, attendance events, leave ledger/approval, payroll run/component, scoped reports, RBAC/audit. UI target lebih luas: recruitment/manpower, onboarding/offboarding, education, reimbursement, loan/installment, asset assignment, document templates/signing, project/task/timesheet, cost centers/GL mapper, custom forms/fields, notifications, integrations dan benefit/tax detail. Modul ini belum seluruhnya menjadi SQL/API runnable. `09-domain-extension-map.md` memberi desain tabel/relasi dan workflow lanjutan; perlu migration/API/test implementasi sebelum klaim feature parity.

## Gerbang penerimaan
1. Dokumentasi: source/classification setiap klaim jelas; link lokal valid; OpenAPI dapat diparse dan $ref resolve; SQL sintaks diuji jika engine/parser ada.
2. MVP: QA01–QA24 serta QA28/QA29/QA32 lulus; payroll golden review wajib; semua critical/high security defect ditutup.
3. Operasional: QA30/QA31 lulus, ownership alert/backup/incident tersedia.
4. Parity penuh: menu/subtab/role yang belum teramati dinilai ulang bersama pemilik produk; QA33 dan domain ekstensi diimplementasikan. Screenshots viewport tidak dianggap proof full-page completeness.

## Gap yang tidak disembunyikan
Belum diuji: backend/API live, validation server target, formula hukum, role selain sesi teramati, semua tab/permission/feature flags, load dan security target, rendering aplikasi baru, database migration execution jika PostgreSQL tidak tersedia. Data model baseline belum semua domain Talenta dan kontrak OpenAPI belum semua operasi termasuk cancellation/reversal, report download, employee create wizard, approval config atau payroll line-item browsing. Ini backlog eksplisit, bukan endpoint yang diam-diam dianggap tersedia.
