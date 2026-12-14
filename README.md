# Almira HRIS Web — R1

Repo aplikasi web pertama Almira HRIS. Status: **scaffold perencanaan**, belum ada kode Laravel.

## Scope R1 (disetujui 11 Desember 2026)

Fondasi + karyawan + absensi + cuti + approval, untuk kanal web Laravel Blade.
Payroll, mobile Flutter, reimbursement, pinjaman, aset, lifecycle, produktivitas,
report builder, dan integrasi **ditunda** ke rilis berikutnya.

## Struktur

```text
AGENTS.md                 aturan proyek untuk semua agent
opencode.jsonc            konfigurasi OpenCode
.opencode/agents/         orchestrator + worker agents
.opencode/commands/       command praktis (/next, /verify)
docs/                     scope, keputusan, arsitektur, data dictionary, acceptance
docs/reference/           salinan dokumen acuan terpilih (read-only)
docs/adr/                 architecture decision records
tasks/                    spesifikasi task per fase
scripts/                  setup, verify, sync-reference
backend/                  aplikasi Laravel (dibuat pada T04)
STATUS.md                 status task
HANDOFF.md                konteks antar sesi/worker
```

## Mulai

1. Baca `AGENTS.md`, `docs/00-scope.md`, `docs/01-decisions.md`.
2. Buka `STATUS.md`; task aktif pertama adalah PH0/T01–T03.
3. Jalankan `scripts/setup.ps1` untuk memeriksa toolchain.
4. Jangan mulai T04 sebelum T01–T03 accepted.

## Sumber asli analisis

Folder `D:\Almira-HRIS` adalah reference vault, bukan source aplikasi. Dokumen
terpilih disalin ke `docs/reference/` oleh `scripts/sync-reference.ps1`.
Evidence, screenshot, public bundle, dan schema PostgreSQL historis **tidak**
disalin dan tidak boleh masuk build.
