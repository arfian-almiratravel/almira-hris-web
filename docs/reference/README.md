# Reference — salinan read-only

Folder ini berisi salinan dokumen acuan terpilih dari `D:\Almira-HRIS`.
Jangan mengedit file di sini. Sumber asli adalah otoritas; perbarui di sana,
lalu jalankan:

```powershell
.\scripts\sync-reference.ps1
```

## Yang ada

- `PRD.md`, `PRD-WEBSITE.md`, `PRD-MOBILE.md`
- `IMPLEMENTATION_PLAN.md`
- `DESIGN_SYSTEM.md`, `UI-SPEC.md`
- `BRD.md`, `GAPS.md`, `TRACEABILITY.md`, `FLOW-DATABASE-AUDIT.md`
- `technical/02-architecture.md`, `03-data-model.md`, `04-data-flows.md`,
  `05-security.md`, `07-quality-acceptance.md`,
  `09-domain-extension-map.md`, `10-approved-stack.md`, `openapi.yaml`

## Yang tidak ada (sengaja)

Evidence screenshot, `observations.md`, public bundle Talenta, `schema.sql`
PostgreSQL, `.env.example` historis, runbook PostgreSQL, ZIP/SHA/validation
snapshot. Alasannya ada di `docs/08-reference-map.md`.

## Aturan

- Baca untuk konteks; jangan jadikan salinan ini tempat mengedit requirement.
- Jika butuh perubahan requirement, ubah `docs/00-scope.md` /
  `docs/01-decisions.md` dan catat di `HANDOFF.md`.
- Jangan menyalin isi folder ini ke build artifact publik.
