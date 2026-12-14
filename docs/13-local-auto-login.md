# 13 — Local Auto-Login (Development Only)

Status: 2026-12-14. **Hanya untuk local/testing. Jangan aktifkan di production.**

## 1. Tujuan

Menghilangkan layar login saat development lokal. Setiap request web otomatis
diautentikasi sebagai user dan tenant sintetis yang dikonfigurasi.

## 2. Konfigurasi

Di `backend/.env`:

```env
LOCAL_AUTH_BYPASS=true
LOCAL_AUTH_EMAIL=admin@example.invalid
LOCAL_AUTH_TENANT="Tenant Alpha (Synthetic)"
```

Setelah mengubah env:

```bash
php artisan optimize:clear
```

Buka `/` atau `/employees`; tidak ada redirect ke `/login`.

## 3. Guard keamanan

Middleware `LocalAutoLogin`:

- hanya berjalan jika `LOCAL_AUTH_BYPASS=true`;
- **wajib** `APP_ENV=local` atau `testing`; di production flag diabaikan;
- memakai user/membership/tenant dari database seed, bukan input request;
- jika user/tenant tidak ditemukan, login normal tetap tersedia;
- tidak dipakai di test suite: `phpunit.xml` memaksa
  `LOCAL_AUTH_BYPASS=false`.

## 4. Yang berubah di UI

- `Keluar` diganti label `Local mode` saat auto-login aktif.
- Root `/` redirect ke `/app` saat auto-login aktif.
- Login manual tetap ada untuk kondisi flag dimatikan.

## 5. Mematikan lagi

```env
LOCAL_AUTH_BYPASS=false
```

Lalu:

```bash
php artisan optimize:clear
```

Buka `/login` dan masuk dengan akun sintetis:

```text
admin@example.invalid
synthetic-password
```

## 6. Peringatan

- Jangan deploy dengan `LOCAL_AUTH_BYPASS=true`.
- Jangan memakai password sintetis di production.
- Auto-login bukan pengganti RBAC/Policy; ini hanya melewati layar login.
- Semua request tetap memakai tenant context dari membership yang dipilih.
