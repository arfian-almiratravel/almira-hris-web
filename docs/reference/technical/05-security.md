# Security, RBAC dan audit — PROPOSED

Stack autentikasi/otorisasi disetujui 9 Desember 2026: session Laravel + Sanctum + Spatie Laravel Permission + Laravel Policies. Matriks izin di bawah tetap usulan bisnis. Lihat [keputusan stack](10-approved-stack.md).

## Authentication & session
Web Blade memakai session Laravel: cookie Secure/HttpOnly/SameSite, rotasi session, idle timeout dan TTL eksplisit. Mobile memakai token Sanctum per perangkat melalui HTTPS, disimpan pada secure storage, dengan expiry/revokasi. Akun atau membership nonaktif ditolak pada setiap request. MFA/step-up untuk operasi sensitif adalah kebutuhan yang harus diimplementasikan terpisah, bukan fitur otomatis Sanctum. OIDC/SSO bukan baseline yang disetujui.

Mutasi berbasis cookie web memakai anti-CSRF token dan Origin check. API mobile berbasis Authorization Bearer memakai Sanctum, bukan CSRF cookie browser. CORS hanya untuk browser dengan allowlist; bukan kontrol autentikasi mobile. GET tidak mengubah data. Idempotency key disimpan bersama hash request; key sama dan payload berbeda ditolak.

## RBAC plus atribut scope
Spatie mengatur role/permission tindakan; Policies mengatur SELF, DIRECT_REPORTS, ORG_SUBTREE, TENANT dan field mask server-side. Role/permission cache mengikuti tenant; token abilities tidak menggantikan Policies. Manager tidak otomatis mendapat salary tim. List, detail, search, autocomplete, download, report dan worker memakai aturan yang sama. Laravel Gate tidak boleh memberi bypass yang menghapus larangan self-approval.

| Aksi | Employee | Manager | HR admin | Payroll preparer | Payroll reviewer | Auditor |
|---|---|---|---|---|---|---|
| Profil diri (safe fields) | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| Directory sesuai scope | ✓ | ✓ | ✓ | ✓ | ✓ | — |
| Ubah master employee tenant | — | — | ✓ | — | — | — |
| Ajukan cuti diri | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| Approve cuti sesuai assignment | — | ✓ | ✓ | — | — | — |
| Lihat compensation tenant | — | — | — | ✓ | ✓ | — |
| Calculate payroll | — | — | — | ✓ | — | — |
| Finalize payroll bukan buatan sendiri | — | — | — | — | ✓ | — |
| Lihat audit metadata | — | — | — | — | — | ✓ |

Tabel adalah permission default usulan, bukan izin Talenta. Auditor hanya punya hak employee-self jika juga memiliki membership employee; permission efektif merupakan gabungan role yang disetujui, dengan explicit deny untuk konflik SoD. Admin akses tidak termasuk otomatis semua data payroll. Role provisioning membutuhkan jalur khusus dengan approval dan audit; jangan membuat default superadmin untuk penggunaan harian.

## Threat model dan mitigasi
| Risiko | Kontrol | Bukti acceptance yang diminta |
|---|---|---|
| Cross-tenant IDOR | Membership aktif + tenant query scope + Policies + FK komposit MySQL | UUID tenant B tidak dapat dibaca/diubah oleh tenant A |
| Field disclosure | DTO allowlist + permission salary terpisah | Salary absent, bukan null yang mengungkap data, pada response non-payroll |
| Privilege escalation | Role grant endpoint terpisah, step-up, audit, SoD | HR admin biasa tidak bisa grant payroll reviewer |
| Double approval / debit | Row lock + version + idempotency + ledger key | Concurrent approval hanya satu debit |
| Payroll tampering | Frozen snapshot, reviewer berbeda, final immutable | Perubahan item/component setelah final ditolak |
| XSS | Output escaping, CSP nonce, sanitasi rich text, no unsafe HTML | Stored payload tampil sebagai teks; CSP test |
| CSRF/session fixation | Anti-CSRF, Origin, session rotation | Cross-origin mutation ditolak |
| File injection | MIME/magic allowlist, quarantine, malware scan, size limit | Executable/polyglot ditolak, file belum scan tidak disajikan |
| SQL injection | Prepared statements + allowlist sort/filter | Query fuzz tidak mengubah struktur query |
| Data via logs | Redaction allowlist, no raw body/cookie | Scanner fixture secret/PII tidak muncul di log |
| Compromised backup | Encryption + separate access + restore audit | Restore hanya role recovery, access tercatat |
| Overbroad report | Reauthorize generation+download, expiry | Revoked user gagal download existing job |
| SSRF | Tidak menerima arbitrary remote fetch URL | Internal metadata endpoints tidak dapat diakses |

## Audit model
Audit menyimpan tenant, actor membership, action, entity type/id, timestamp UTC, request correlation, outcome dan nama field berubah. Nilai salary, nomor identitas, token dan body form tidak disimpan dalam audit biasa. Untuk kebutuhan perubahan sensitif, encrypted audit detail terpisah dengan akses lebih sempit dan retention khusus; belum dimodelkan pada baseline.

Log read sensitif (payslip/compensation/export), role change, authorization denied, calculation/finalization, policy edits, login anomaly dan impersonation support. Event denied dicatat walau transaksi domain dibatalkan melalui jalur audit aman terpisah; mencegah rollback menghapus jejak denial. Audit append-only tidak sama dengan tamper-proof: DBA masih bisa mengubah DDL; salinan audit ke storage WORM/signed digest dengan custodian berbeda diperlukan untuk integritas kuat.

## Enkripsi, retention dan operasional
TLS eksternal/internal; DB dan object at-rest encryption dengan key management terpisah. Field legal/bank memakai envelope encryption sebelum disimpan. Key ID/version disimpan, secret key tidak pernah di `.env.example`, repository atau file evidence. Rotasi key diuji dengan backfill bertahap dan rollback. Report expiry pendek; periode payroll/audit/backup ditetapkan legal, bukan asumsi engineer. Data subject request memiliki verification, legal-hold, anonymization dan audit workflow.

Tidak ada security assessment aktif terhadap Talenta dalam tugas ini. Rancangan ini membutuhkan threat review, test authorization, dependency scan dan penetration test aplikasi rekonstruksi sebelum produksi.
