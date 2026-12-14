# AGENTS.md — Almira HRIS Web (R1)

## Status

Scaffold perencanaan. **Belum ada kode aplikasi.** Folder `backend/` baru dibuat pada T04.
Jangan mengklaim fitur selesai tanpa bukti runtime dan test.

## Scope R1 — disetujui pengguna 11 Desember 2026

Kanal web Laravel Blade, MySQL, satu backend. Lingkup:

- Fondasi identity/tenant/session, role/izin, audit, file privat, queue/outbox.
- Organisasi dan master karyawan.
- Absensi, shift, koreksi, period lock.
- Kebijakan cuti, saldo ledger, pengajuan cuti ESS.
- Approval engine dan keputusan persetujuan.
- Laporan inti dan notifikasi in-app.

Mapping kebutuhan: P01–P08 + P18; W01–W06 + W13.
Rincian di `docs/00-scope.md`.

**Di luar R1:** payroll (P12–P14), lembur/piket (P09), reimbursement/pinjaman
(P10–P11), aset/lifecycle (P15–P16), produktivitas/konten (P17), report builder
(P19), integrasi (P20), aplikasi Flutter. Jangan mengerjakan modul ini tanpa
keputusan baru.

## Sumber otoritas

Urutan bacaan dan penyelesaian konflik:

1. `docs/00-scope.md` — scope rilis yang disetujui.
2. `docs/01-decisions.md` — keputusan A01–A12 dan statusnya.
3. `docs/03-data-dictionary.md` — kamus data dan invariant R1.
4. `docs/04-acceptance.md` — acceptance criteria R1.
5. `docs/02-architecture.md` — arsitektur dan batas modul.
6. `docs/06-security.md`, `docs/07-test-plan.md`.
7. `docs/09-docker.md` — Docker dan toolchain.
8. `docs/11-ui-first-parallel.md` dan `docs/contracts/` — aturan UI-first,
   contract, dan ownership.
9. `tasks/PH0.md`, `tasks/PH1.md`, `tasks/PH2.md` — urutan pekerjaan.
10. `docs/reference/` — salinan dokumen acuan asli. **Read-only.**

Jika dokumen saling bertentangan, PRD induk menang; catat konflik di
`HANDOFF.md` dan minta keputusan pengguna. Jangan mengubah keputusan diam-diam.

## Aturan arsitektur

- Laravel modular monolith; Blade untuk web; MySQL/InnoDB; migration Laravel.
- Controller tipis. Validasi di Form Request, otorisasi di Policy, transaksi dan
  invariant di application service/domain action.
- Web tidak memanggil API HTTP ke dirinya sendiri. API `/api/v1` ditunda sampai
  fase mobile; application service tetap dipakai bersama.
- Jangan menaruh perhitungan saldo, eligibility, atau otorisasi otoritatif di
  Blade/JavaScript. Server adalah sumber kebenaran.
- Uang memakai decimal, bukan float. Waktu disimpan UTC; tanggal kerja memakai
  tipe date dan timezone tenant. Tampilan mengikuti timezone organisasi.
- Semua query data domain harus tenant-scoped; ID tenant dari request tidak
  dipercaya. MySQL tidak punya RLS: gunakan scope query, Policy, FK komposit,
  dan test negatif.
- Mutasi saldo/approval memakai transaksi, row lock/version check, dan
  idempotency key. Approve/cancel berulang tidak boleh menggandakan ledger.
- Self-approval ditolak server-side. Menyembunyikan tombol bukan otorisasi.
- File lampiran: private storage, validasi MIME/content/size, status scan,
  download berizin. Jangan menyajikan file yang belum lolos scan.
- Audit mencatat actor, tenant, action, outcome, correlation; tanpa password,
  token, body mentah, atau PII sensitif.

## Konvensi kode (target setelah T04)

- PHP mengikuti Pint/Laravel preset; static analysis Larastan/PHPStan level
  yang disepakati di T04.
- Nama tabel snake_case plural; model singular; enum domain eksplisit.
- Form Request per aksi; Policy per entity; service/action per transaksi.
- Blade component reusable; tidak ada query database di view.
- Test: PHPUnit/Pest sesuai keputusan T02; feature test untuk route/Policy;
  integration test untuk MySQL/transaksi.
- Commit kecil dan bertema; jangan campur refactor besar dengan fitur.

## Perintah target

Belum aktif sampai `backend/` dan compose project dibuat. Setelah T04, jalankan
perintah di dalam container proyek Almira (bukan container `wadesk`/`hrmgo`):

```powershell
# dari root repo, setelah compose project tersedia
docker compose run --rm app composer install
docker compose run --rm app php artisan migrate:fresh --seed
docker compose run --rm app php artisan test
docker compose run --rm node npm ci
docker compose run --rm node npm run build
```

Verifikasi cepat dari root: `scripts/verify.ps1` (akan memakai host bila
tersedia; sesuaikan untuk container pada T04). Jangan menjalankan perintah
database terhadap container proyek lain.

## Aturan kerja agent

- Orchestrator memilih task, memberi spec self-contained, dan menjaga scope.
- Satu worker = satu task/deliverables. Jangan menyentuh task lain.
- Worker wajib membaca `AGENTS.md`, task terkait, dan dokumen acuan yang relevan.
- Jangan mengedit `docs/reference/`, `docs/00-scope.md`, `docs/01-decisions.md`,
  atau `docs/04-acceptance.md` tanpa instruksi eksplisit pengguna/orchestrator.
- Jangan membaca atau menyalin `D:\Almira-HRIS\evidence`, `public-bundles`,
  `schema.sql`, `.env.example` lama, atau artefak ZIP/SHA lama.
- Jangan memakai data karyawan nyata, screenshot Talenta, aset/merek Talenta,
  atau kode proprietary sebagai seed/build input.
- Setiap laporan worker memuat: outcome, file yang diubah, perintah/tes yang
  dijalankan, hasil, blocker, dan bukti.
- Jika blocked oleh keputusan A03/A04/A06/A07/A08/A10, berhenti dan tulis
  pertanyaan di `HANDOFF.md`; jangan menebak.

## Mode UI-first parallel (PH2)

- Contract `docs/contracts/Txx.md` harus `approved` sebelum FE/BE mulai.
- FE (`blade-ui`) hanya mengubah view/komponen/CSS feature-local; memakai
  fixture di test/local, bukan data produksi. FE tidak membuat route aplikasi.
- FE besar boleh dipecah menjadi `Txx-FE-1..n` (maks 3–4 paralel) dengan scope
  file disjoint; komponen shared, CSS global, layout, dan route produksi
  dibekukan.
- BE (`backend`) hanya mengubah migration/model/domain/controller/request/
  Policy/test; tidak menulis ulang view/CSS.
- `routes/web.php` milik BE/integration; FE tidak mendaftarkan route.
- Integration dijalankan setelah FE + BE selesai; fixture dihapus dari jalur
  produksi.
- T05/T06/T07 tidak boleh diparalelkan; UI boleh paralel dengan jalur backend.
- Detail: `docs/11-ui-first-parallel.md` dan `tasks/PH2.md`.

## Definition of done

Sebuah task accepted hanya jika:

1. Deliverable ada di path yang disetujui dan direview.
2. Acceptance positif/negatif lulus di environment relevan.
3. Test/static analysis/build relevan lulus.
4. Tenant scope, authorization, idempotency, audit, dan file handling yang
   relevan diuji.
5. Tidak ada secret/PII di repo, log, fixture, atau screenshot.
6. `STATUS.md` dan `HANDOFF.md` diperbarui oleh orchestrator.
