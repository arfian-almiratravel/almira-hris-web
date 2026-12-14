# 12 — Production Routes dan Deploy

Status: 2026-12-14. Berlaku untuk deploy web R1.

## 1. Route produksi

Route aplikasi ada di `backend/routes/web.php`:

```text
/                       landing
/login                  login
/forgot-password        reset request
/reset-password/{token} reset
/app                    dashboard setelah login
/employees              karyawan
/organization           organisasi
/approvals              approval
/attendance             absensi
/time-off               cuti
/reports                laporan
/notifications          notifikasi
```

Semua route domain memakai middleware:

```text
auth
membership.active
session.absolute
tenant.context
```

Pengguna harus login dan memilih tenant. Data diambil dari database, bukan
fixture.

`/design-system` adalah katalog komponen T09 dan hanya tersedia di
`local`/`testing`; di production route ini tidak didaftarkan.

## 2. Deploy checklist

1. Set environment produksi:
   ```env
   APP_ENV=production
   APP_DEBUG=false
   APP_URL=https://domain-anda
   LOCAL_AUTH_BYPASS=false
   ```
2. Jangan memakai akun/password sintetis (`synthetic-password`) di production.
3. Build aset:
   ```bash
   npm ci
   npm run build
   ```
4. Migration:
   ```bash
   php artisan migrate --force
   ```
5. Cache konfigurasi/route/view **setelah** env final:
   ```bash
   php artisan config:cache
   php artisan route:cache
   php artisan view:cache
   ```
6. Pastikan storage private dan permission folder benar.
7. Cek:
   - `/health` 200;
   - `/design-system` 404;
   - `/login` 200;
   - `/employees` mengarah ke login jika belum masuk.

## 3. Catatan integrasi

Status integration T11–T15 masih belum selesai. Route produksi sudah ada,
tetapi beberapa halaman dapat menampilkan data kosong/error sampai integration
dan UAT selesai. Ini bukan blocker untuk mencoba deploy, tetapi jangan
menyatakan R1 selesai sebelum acceptance `docs/04-acceptance.md` lulus.

## 4. Local auto-login

Untuk development lokal tanpa layar login, lihat `docs/13-local-auto-login.md`.
Flag `LOCAL_AUTH_BYPASS=true` hanya berlaku di `local`/`testing` dan tidak
pernah aktif di production. Jangan set flag itu di server deploy.
