# PH2 — HR inti (UI-first parallel)

> **Catatan 2026-12-14:** preview route dihapus karena tidak pernah disetujui.
> File task di bawah adalah arsip perencanaan. Instruksi preview/fixture di
> dalamnya tidak berlaku; produk hanya memakai route produksi. Lihat
> `docs/11-ui-first-parallel.md` dan `docs/contracts/README.md`.

Tujuan: alur R1 end-to-end di web. PH2 dipecah menjadi contract, FE, BE, dan
integration per fitur agar UI bisa berjalan lebih dulu dan paralel dengan
backend. Aturan lengkap: `docs/11-ui-first-parallel.md`.

## Kondisi awal

- T05 (migration foundation) **accepted**.
- T09 (UI kit) **accepted**.
- T06 (session) **ready**, belum dimulai.
- T07 (Policy/tenant) dan T10 (audit/file/queue) **planned**; jalur backend
  tetap T06 → T07 → T10.
- T11-contract **ready**; T11-FE dapat mulai setelah contract approved.
- T11-BE menunggu T07 + T10.

## Pembagian task

| Fitur | Contract | FE | BE | Integration |
|---|---|---|---|---|
| T11 Employee & Organization | [T11-contract](T11-contract.md) | [T11-FE (3 slice)](T11-FE.md) | [T11-BE](T11-BE.md) | [T11-integration](T11-integration.md) |
| T12 Approval | [T12-contract](T12-contract.md) | [T12-FE](T12-FE.md) | [T12-BE](T12-BE.md) | [T12-integration](T12-integration.md) |
| T13 Attendance | [T13-contract](T13-contract.md) | [T13-FE](T13-FE.md) | [T13-BE](T13-BE.md) | [T13-integration](T13-integration.md) |
| T14 Leave | [T14-contract](T14-contract.md) | [T14-FE](T14-FE.md) | [T14-BE](T14-BE.md) | [T14-integration](T14-integration.md) |
| T15 Reports & Notifications | [T15-contract](T15-contract.md) | [T15-FE](T15-FE.md) | [T15-BE](T15-BE.md) | [T15-integration](T15-integration.md) |

## Dependency graph

```text
T05 -> T06 -> T07 -> T10
T09 ---------------------┐
T11-contract -----------┼-> T11-FE --┐
T05 + T07 + T10 --------┴-> T11-BE --┴-> T11-integration

T11-contract -----------┐
T12-contract -----------┼-> T12-FE --┐
T07 + T10 + T11-BE -----┴-> T12-BE --┴-> T12-integration

T11/T12-contract -------┐
T13-contract -----------┼-> T13-FE --┐
T08 + T11-BE + T12-BE --┴-> T13-BE --┴-> T13-integration

T11/T12-contract -------┐
T14-contract -----------┼-> T14-FE --┐
T08 + T10 + T11/T12-BE -┴-> T14-BE --┴-> T14-integration

T13/T14-contract -------┐
T15-contract -----------┼-> T15-FE --┐
T10 + T13/T14-BE -------┴-> T15-BE --┴-> T15-integration
```

### T11-FE slices

T11-FE dipecah agar bisa paralel tanpa bentrok:

- [T11-FE-1](T11-FE-1.md) — directory + filter.
- [T11-FE-2](T11-FE-2.md) — detail karyawan + master organisasi.
- [T11-FE-3](T11-FE-3.md) — wizard tambah karyawan.

Ketiganya memakai T09 dan T11-contract; file shared dibekukan. Setelah ketiganya
accepted, jalankan T11-integration.

## Urutan yang disarankan

1. **T11-contract** — bekukan route/view data/form/state.
2. **T11-FE** — mulai UI dengan fixture; paralel dengan T06 backend.
3. Backend: **T06 → T07 → T10**; jangan paralelkan ketiganya.
4. **T11-BE** setelah T07+T10; lalu **T11-integration**.
5. Lanjut contract/FE/BE/integration T12–T15 dengan pola yang sama.

## Aturan

- Contract harus `approved` sebelum FE/BE mulai.
- FE memakai fixture/local preview; mock tidak boleh masuk route produksi.
- BE tidak menulis ulang view/CSS; FE tidak menulis migration/domain/Policy.
- Integration adalah satu-satunya task yang menyambungkan kedua sisi.
- Satu worker = satu task ID; jangan menyerempet task lain.
- QA memverifikasi acceptance setelah integration; `BLOCKED` bukan `PASS`.

## Exit gate PH2

- T11–T15 (contract, FE, BE, integration) accepted.
- Alur cuti dan absensi end-to-end terbukti di web.
- UAT HR disetujui.
- R1 release gate `docs/04-acceptance.md` terpenuhi.
