# T11-View-Gap — Employee Edit & Organization Screens

- **Status:** ready
- **Dep:** T11-BE, T11-FE-1/2/3, T09, T09-Fix-T11.
- **Owner:** blade-ui + backend (route/controller wiring); QA.
- **Tujuan:** menutup dua view gap yang memblokir T11-integration.

## Gap 1 — Employee edit

Saat ini `EmployeeController::edit()` mengembalikan `show()`, sehingga
`GET /employees/{id}/edit` menampilkan halaman detail, bukan form edit.

**Scope:**
- `backend/resources/views/employees/edit.blade.php` (baru) atau mode edit yang
  eksplisit pada view create.
- `backend/resources/views/employees/partials/**` bila perlu.
- `backend/app/Http/Controllers/Web/EmployeeController.php` — `edit()` harus
  merender form edit dengan data contract yang sudah tersedia.
- `backend/tests/Feature/Employee/**`.

**Wajib:**
- Form personal/employment/private yang boleh diedit; field read-only untuk
  yang tidak berizin.
- Tampilkan `version` untuk optimistic lock; stale/409 ditangani.
- Error validasi per field + ringkasan; pertahankan input.
- Assignment/invite tetap sesuai izin; jangan menduplikasi logika backend.
- Tombol simpan/kembali; fokus dan aksesibilitas.
- Tidak menampilkan payroll/salary.

**Acceptance:** `/employees/{id}/edit` menampilkan form; update berhasil;
validasi/stale/tenant/izin negatif lulus; screenshot.

## Gap 2 — Organization screens

Saat ini route `organization.structure`, `organization.statuses`,
`organization.masters.index/create/edit` semuanya merender
`organization.index` (hub). Partial `master-table`, `master-form`, `org-tree`,
`status-list` ada tetapi tidak di-`@include`.

**Scope:**
- `backend/resources/views/organization/structure.blade.php` (baru)
- `backend/resources/views/organization/statuses.blade.php` (baru)
- `backend/resources/views/organization/masters/index.blade.php` (baru)
- `backend/resources/views/organization/masters/create.blade.php` (baru)
- `backend/resources/views/organization/masters/edit.blade.php` (baru)
- `backend/resources/views/organization/partials/**` — pakai partial yang ada.
- `backend/app/Http/Controllers/Web/OrganizationController.php` — render view
  yang sesuai, bukan selalu `organization.index`.
- `backend/tests/Feature/Organization/**`.

**Wajib:**
- Hub `/organization` tetap ada; link ke structure/statuses/masters.
- Structure menampilkan `org-tree` + filter archived.
- Statuses menampilkan `status-list`.
- Masters index menampilkan `master-table`; create/edit memakai `master-form`.
- Archive/update/create mengikuti izin dan validasi backend.
- Empty/error state; responsive/a11y.

**Acceptance:** semua route organization menampilkan layar yang sesuai; tidak
ada partial orphan; CRUD master dan struktur berfungsi; tenant/izin negatif
lulus; screenshot.

## Acceptance integrasi T11

- W02/W03 dengan UI state nyata + E2E + screenshot.
- `/employees/{id}/edit` dan seluruh layar organisasi 200 dan berfungsi.
- Tidak ada fixture/mock di jalur produksi.
- QA + reviewer PASS.

## Verifikasi

```powershell
php artisan test --filter=Employee
php artisan test --filter=Organization
.\vendor\bin\pint --test
.\vendor\bin\phpstan analyse
```

## Out of scope

- Perubahan domain backend di luar wiring view.
- Payroll, master organisasi baru, mobile.
- Shared DataTable/layout; jika perlu, koordinasikan dengan owner.
