# 11 — UI-first Parallel Workflow

Status: 2026-12-14. Berlaku untuk PH2 (T11–T15).

## 1. Prinsip

FE dan BE boleh berjalan paralel setelah **contract** fitur disetujui.

- Contract membekukan route produksi, bentuk view data, form, validasi, state,
  dan redirect.
- FE membangun view/komponen dan mengujinya dengan fixture di test/local
  sehingga tidak membutuhkan route produksi yang belum siap.
- BE membangun migration, domain, Policy, controller, dan test.
- Integration menyambungkan FE ke data nyata, menghapus fixture dari jalur
  produksi, dan menjalankan acceptance.

**Tidak ada route preview di aplikasi.** Semua UI produksi memakai route di
`backend/routes/web.php`. Fixture hanya untuk test/local dan tidak didaftarkan
sebagai route aplikasi.

## 2. Dependency

```text
T01-T03 -> T04
T04 -> T05 -> T06 -> T07 -> T10
T04 -> T09

T03/T04 + A03/A04 -> T11-contract
T09 + T11-contract -> T11-FE
T05 + T07 + T10 + T11-contract -> T11-BE
T11-FE + T11-BE -> T11-integration

T11-contract + A04 -> T12-contract
T09 + T12-contract -> T12-FE
T07 + T10 + T11-BE + T12-contract -> T12-BE
T12-FE + T12-BE -> T12-integration

T11/T12-contract + A06 -> T13-contract
T09 + T13-contract -> T13-FE
T08 + T11-BE + T12-BE + T13-contract -> T13-BE
T13-FE + T13-BE -> T13-integration

T11/T12-contract + A07/A08 -> T14-contract
T09 + T14-contract -> T14-FE
T08 + T10 + T11-BE + T12-BE + T14-contract -> T14-BE
T14-FE + T14-BE -> T14-integration

T13/T14-contract -> T15-contract
T09 + T13-FE + T14-FE + T15-contract -> T15-FE
T10 + T13-BE + T14-BE + T15-contract -> T15-BE
T15-FE + T15-BE -> T15-integration
```

T05 dan T09 adalah peer. T05/T06/T07 tidak boleh diparalelkan; UI boleh paralel
dengan jalur backend.

## 3. Ownership file

| Pekerjaan | Boleh mengubah |
|---|---|
| Contract | `docs/contracts/Txx.md` |
| FE | `backend/resources/views/<fitur>/**`, `backend/resources/css/**`, komponen feature-local |
| BE | `backend/app/Domain/**`, `app/Models/**`, `database/migrations/**`, `app/Http/Controllers/Web/**`, `app/Http/Requests/**`, `app/Policies/**`, `tests/Feature|Integration/**` |
| Integration | glue route/controller/view yang disepakati; tidak menambah fitur baru |

- FE tidak menulis migration/domain/Policy.
- BE tidak menulis ulang view/CSS.
- `routes/web.php` milik BE/integration.
- Komponen shared, `tokens.css`, `app.css`, dan layout dibekukan saat FE
  paralel. Jika butuh komponen shared baru, jadwalkan task terpisah.
- Fixture FE hanya untuk test/local; jangan mendaftarkan route aplikasi baru
  untuk fixture.

## 4. Aturan paralel

- Contract harus `approved` sebelum FE/BE mulai.
- FE dan BE boleh berjalan bersamaan setelah contract.
- Maksimal 3–4 worker FE paralel dengan scope file disjoint.
- Jangan paralelkan T05/T06/T07.
- Satu worker = satu task ID.
- Integration adalah satu-satunya task yang boleh menyambungkan kedua sisi.
- QA memverifikasi acceptance setelah integration; `BLOCKED` bukan `PASS`.

## 5. Definition of done

- **Contract:** disetujui backend + blade-ui + QA.
- **FE:** semua state contract; responsive/a11y; fixture hanya test/local;
  build dan UI test lulus.
- **BE:** acceptance domain/authorization/tenant/idempotency lulus; migration
  dan MySQL test lulus.
- **Integration:** FE memakai data nyata; fixture tidak ada di jalur produksi;
  acceptance end-to-end lulus; QA + reviewer PASS.
