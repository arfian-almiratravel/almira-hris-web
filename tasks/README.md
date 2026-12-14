# Tasks — format dan aturan

## Status

`planned → ready → in progress → in review → verified → accepted`
`blocked` jika menunggu keputusan/dependensi; tulis alasan dan owner di
`STATUS.md`/`HANDOFF.md`.

## Format task

Setiap task minimal memuat:

- **ID dan judul**
- **Tujuan/deliverable**
- **Dependensi**
- **Scope file** yang boleh diubah
- **Dokumen acuan**
- **Acceptance** terukur
- **Verifikasi** (perintah/test)
- **Bukti** yang harus dikumpulkan
- **Out of scope**

## Aturan

- Satu worker mengerjakan satu task/unit; jangan menyerempet task lain.
- Task `accepted` hanya oleh orchestrator setelah acceptance + review.
- Jangan mulai coding sebelum T01–T03 accepted.
- Jangan mengerjakan modul R2/mobile; lihat `docs/00-scope.md`.
- PH2 dipecah menjadi `Txx-contract`, `Txx-FE`, `Txx-BE`, `Txx-integration`
  (T11–T15). Contract harus approved sebelum FE/BE mulai. Aturan:
  `docs/11-ui-first-parallel.md`.
- Satu task ID = satu worker; FE dan BE boleh paralel setelah contract.
- Status dan bukti tinggal di `STATUS.md`; task file tidak menyimpan status
  runtime agar tidak duplikatif.

## Urutan R1

```text
PH0 (T01-T03)
  -> PH1 (T04-T10)
  -> PH2 (T11-T15)
  -> R1 release gate
```

PH1 boleh paralel terbatas: T09 (UI kit) dapat mulai setelah T04; T05/T06/T07
berurutan karena schema/auth/Policy saling bergantung.
