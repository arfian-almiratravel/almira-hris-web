# T11-FE — Employee UI (coordinator)

T11-FE dipecah menjadi tiga slice paralel dengan scope file disjoint:

| Slice | Fokus | Task |
|---|---|---|
| T11-FE-1 | Directory + filter/search/sort/pagination | [T11-FE-1](T11-FE-1.md) |
| T11-FE-2 | Detail karyawan + master organisasi | [T11-FE-2](T11-FE-2.md) |
| T11-FE-3 | Wizard tambah karyawan | [T11-FE-3](T11-FE-3.md) |

## Aturan

- Semua slice bergantung pada **T11-contract** dan **T09**.
- Ketiga slice boleh berjalan paralel setelah contract approved.
- **Jangan** mengedit file shared: `resources/views/components/**`,
  `resources/css/tokens.css`, `resources/css/app.css`,
  `resources/views/layouts/**`, `routes/web.php`.
- **Preview route** dimiliki satu worker: **T11-FE-1** membuat
  `backend/routes/preview.php` + `Preview/EmployeePreviewController.php` dan
  mendaftarkan blok preview local/testing di `routes/web.php`. FE-2/3 hanya
  menambah view di folder `preview/` dan tidak mengedit route/controller.
- Jika butuh komponen baru yang shared, berhenti dan laporkan ke orchestrator;
  jangan edit komponen bersama.
- T11-FE dianggap selesai untuk integration setelah ketiga slice accepted.
- Setelah ketiganya selesai, jalankan **T11-integration**.

## Deliverable gabungan

- Directory, detail, organization, dan wizard tampil sesuai contract.
- Semua state dan field masking benar.
- Fixture hanya local/testing; tidak ada data nyata.
- Build dan UI test lulus; screenshot 390/768/desktop tersedia.
