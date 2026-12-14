# 08 — Reference Map

Dokumen ini memetakan sumber acuan dan batasnya. `docs/reference/` adalah
salinan read-only dari `D:\almira-hris` yang dibuat oleh
`scripts/sync-reference.ps1`. Jangan mengedit salinan; perbarui sumber asli lalu
jalankan ulang sync.

## 1. Urutan otoritas

1. `docs/reference/PRD.md` — P01–P20, aturan bisnis, acceptance, NFR.
2. `docs/reference/PRD-WEBSITE.md` — W01–W14.
3. `docs/reference/technical/10-approved-stack.md` — stack dan S01–S08.
4. `docs/reference/DESIGN_SYSTEM.md` + `docs/reference/UI-SPEC.md` — visual/UX.
5. `docs/reference/IMPLEMENTATION_PLAN.md` — fase, task, dependensi, keputusan.
6. `docs/reference/BRD.md`, `GAPS.md`, `TRACEABILITY.md`,
   `FLOW-DATABASE-AUDIT.md` — bisnis, gap, traceability, flow.
7. `docs/reference/technical/02-architecture.md`,
   `03-data-model.md`, `04-data-flows.md`, `05-security.md`,
   `07-quality-acceptance.md`, `09-domain-extension-map.md`, `openapi.yaml`.
8. `docs/reference/PRD-MOBILE.md` — hanya untuk menjaga kontrak lintas kanal;
   mobile bukan R1.

Konflik diselesaikan di PRD induk, lalu PRD-WEBSITE, lalu keputusan stack.
Catat konflik di `HANDOFF.md`; jangan mengubah dokumen acuan.

## 2. Yang disalin

| File | Kegunaan |
|---|---|
| `PRD.md` | Sumber kebutuhan induk |
| `PRD-WEBSITE.md` | Kebutuhan web |
| `PRD-MOBILE.md` | Kontrak lintas kanal (bukan scope R1) |
| `IMPLEMENTATION_PLAN.md` | Fase/task/dependensi |
| `DESIGN_SYSTEM.md`, `UI-SPEC.md` | Visual dan komponen |
| `BRD.md`, `GAPS.md`, `TRACEABILITY.md`, `FLOW-DATABASE-AUDIT.md` | Bisnis/gap/flow |
| `technical/02-architecture.md` | Arsitektur |
| `technical/03-data-model.md` | Model data |
| `technical/04-data-flows.md` | DFD |
| `technical/05-security.md` | Security |
| `technical/07-quality-acceptance.md` | QA matrix |
| `technical/09-domain-extension-map.md` | Domain lanjutan (referensi) |
| `technical/10-approved-stack.md` | Stack disetujui |
| `technical/openapi.yaml` | Kontrak API parsial (planned) |

## 3. Yang sengaja TIDAK disalin

| Sumber | Alasan |
|---|---|
| `evidence/*.png`, `screenshot-manifest.json`, `gallery.html` | Internal, besar, dapat memuat data perusahaan |
| `evidence/observations.md` | Catatan internal; bukan requirement final |
| `technical/public-bundles/*.js` | Aset proprietary Talenta; jangan disalin/di-build |
| `technical/rea-evidence-bundle.json`, `static-candidates.json` | Artefak analisis statis; bukan kontrak |
| `technical/schema.sql` | DDL PostgreSQL historis, bukan MySQL |
| `technical/.env.example` | Konfigurasi historis, bukan Laravel |
| `technical/06-deploy-runbook.md` | Banyak bagian PostgreSQL/RLS historis |
| ZIP, `SHA256SUMS.txt`, `package-validation.json`, `validation-report.json` | Snapshot lama, bukan build input |

## 4. Label bukti

- **OBSERVED** — terlihat pada UI/artefak, hanya pada waktu/akun itu.
- **INFERRED** — dugaan beralasan, bukan konfirmasi backend.
- **PROPOSED** — desain baru; butuh implementasi/validasi.
- **UNKNOWN** — belum ada bukti.

Jangan mengubah PROPOSED menjadi fakta hanya karena ada di dokumen.

## 5. Batas penting

- Tidak ada akses source/backend/database Talenta.
- Semua mutation di Talenta belum dieksekusi; kontrak API live = 0.
- Screenshot bukan spesifikasi mobile.
- Payroll legal formulas belum diverifikasi; karena itu R2, bukan R1.
- Pilot Python/SQLite bukan implementasi Laravel dan tidak disalin.
