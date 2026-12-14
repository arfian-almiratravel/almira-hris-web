# 09 — Docker dan Toolchain

Status: **T02 verified; A02 APPROVED 2026-12-11; T04 implemented 2026-12-11**.
Compose final ada di `backend/compose.yaml`; aplikasi Laravel 13 ada di
`backend/`.

## 1. Lingkungan terverifikasi (2026-12-11)

Perintah dijalankan dari sesi Linux/WSL pada repo ini. Versi host Windows yang
tercatat sebelumnya (Node 26.13.1, npm 11.20.0, Git 2.56.0) **bukan** baseline
proyek; baseline adalah container. Jangan memakai versi host sebagai asumsi
build.

| Item | Nilai terverifikasi | Catatan |
|---|---|---|
| Docker client/server | `29.9.3 / 29.9.3` | Berjalan |
| Docker Compose | `v5.7.0` | Berjalan |
| PHP (WSL host) | `8.5.4` | Bukan baseline; hanya untuk verifikasi |
| Composer (WSL host) | `2.9.5` | Bukan baseline |
| Node.js (WSL host) | `22.22.1` | Maintenance LTS; bukan baseline |
| npm (WSL host) | `9.2.0` | Bukan baseline |
| Git (WSL host) | `2.53.0` | Bukan baseline |
| MySQL client (host) | tidak ada | Bukan blocker; MySQL di container |
| Disk bebas | ±502 GB | Cukup untuk image/build |

Compose project yang berjalan (jangan disentuh):

| Project | Container | Status |
|---|---|---|
| `wadesk` | `wadesk-app-1`, `wadesk-db-1` | running |
| `hrmgo` | `hrmgo-app`, `hrmgo-db` | running |
| lain | `form-builder-event`, `kankei`, `open_core_hr_backend`, `sales-visit-tracker`, `tiket-almira` | exited |

Port host yang sudah dipakai: `8000` (hrmgo), `8001` (wadesk). Port `3306`
tidak dipublikasikan oleh container lain, tetapi tetap dihindari agar tidak
bertabrakan dengan instalasi lokal di masa depan.

## 2. Inventaris image lokal yang relevan

Tidak ada image yang di-pull atau di-build pada T02.

| Image lokal | Ukuran | Isi/versi terverifikasi | Keputusan |
|---|---|---|---|
| `serversideup/php:8.4-cli` | 779 MB | PHP 8.4.28; Composer 2.11.2; ekstensi inti Laravel (ctype, curl, dom, fileinfo, filter, hash, iconv, json, libxml, mbstring, openssl, pcntl, pcre, PDO, pdo_mysql, Phar, posix, random, redis, Reflection, session, SimpleXML, sodium, SPL, tokenizer, xml, zip, opcache); **tanpa** fpm/nginx; tanpa intl/gd/bcmath | **Baseline app dev** |
| `sail-8.4/app` | 3.19 GB | PHP 8.4.28; Composer 2.11.3; Node 24.22.3; npm 12.2.3; ekstensi lengkap; label compose milik project `kankei` | Jangan dijadikan dependensi; image dibangun proyek lain |
| `composer:2` | 353 MB | Composer 2.11.2, tetapi berjalan di PHP 8.6.0 | Jangan dipakai sebagai runtime; boleh sebagai sumber binary di Dockerfile |
| `mysql:8.4` | 1.12 GB | MySQL Community Server 8.4.13 (LTS) | **Baseline DB** |
| `mysql:8.0` | 1.1 GB | MySQL 8.0 | Cadangan kompatibilitas; bukan default |
| `node:20-bookworm-slim` | 293 MB | Node 20.20.2 | **Jangan dipakai**: Node 20 EOL 2026-04-30 |
| `php:8.2-cli` | 741 MB | PHP 8.2 | **Jangan dipakai**: PHP 8.2 EOL 2026-12-31 |
| `axllent/mailpit` | 51.1 MB | Mail sink lokal | Opsional dev |
| `redis:alpine` | 162 MB | Redis | Tidak perlu jika queue/cache/session = database |
| nginx/php-fpm | tidak ada | — | Perlu pull kecil atau ditunda ke produksi |

Catatan: `sail-8.4/app` berguna sebagai referensi versi, tetapi bukan image
milik proyek Almira. Jangan memakai volume/container `kankei` atau image itu
sebagai dependensi jangka panjang.

## 3. Usulan versi (A02)

| Komponen | Usulan | Alasan | Status |
|---|---|---|---|
| Laravel | **13.x** | Rilis stabil 2026-03-17; mendukung PHP 8.3–8.5; security fix sampai 2028-03. Laravel 12 hanya security-only setelah 2026-08 dan EOL 2027-02 | APPROVED |
| PHP | **8.4** | Didukung Laravel 13; security support lebih panjang dari 8.3; image lokal 8.4.28 tersedia | APPROVED |
| Composer | **2.11.x** | Sudah ada di `serversideup/php:8.4-cli` | APPROVED |
| MySQL | **8.4 LTS** | Image lokal 8.4.13; LTS; hindari 8.0 yang lebih tua | APPROVED |
| Node | **24 LTS** | Didukung sampai 2028-04; image lokal hanya Node 20 (EOL), sehingga perlu pull `node:24-bookworm-slim` atau memakai host Node 22 sementara | APPROVED |
| npm | **12.x** | Bawaan Node 24 | Mengikuti Node |
| Queue/cache/session | **database** | Menghindari Redis; cukup untuk R1 dan outbox (`jobs`, `failed_jobs`, `sessions`, `cache`) | Usulan A08 |
| Mail dev | **mailpit** | Image lokal; SMTP lokal; tidak mengirim email nyata | Opsional |
| Web server dev | **`php artisan serve`** | Tidak perlu nginx/fpm; port 8081; cukup untuk T04/UAT awal | APPROVED |
| Web server produksi | **FPM + nginx** | Ditunda ke keputusan deploy; bukan T04 | Deferred |

Catatan versi:

- Laravel 13 minimum PHP 8.3. PHP 8.5 didukung Laravel 13, tetapi 8.4 dipilih
  untuk stabilitas ekosistem paket; dapat ditinjau jika ada paket yang menuntut
  8.5.
- Jangan memakai `composer:2` sebagai runtime karena image itu berjalan di PHP
  8.6.0, di luar rentang yang diverifikasi untuk Laravel 13.
- Jangan memakai `sail-8.4/app` sebagai dependensi proyek; image itu dibangun
  oleh project `kankei`.
- CI vendor (GitHub Actions/GitLab) belum diputuskan. Repo belum di-push. CI
  dibahas di T04 setelah remote/CI tersedia.

## 4. Usulan compose project Almira

Nama project: **`almira-hris`**. Semua service, network, dan volume memakai
prefix project ini. Jangan memakai `container_name` eksplisit agar tidak
bertabrakan dengan project lain.

| Service | Fungsi | Image/versi usulan | Port host | Volume | Network |
|---|---|---|---|---|---|
| `app` | PHP 8.4 CLI, Composer, Artisan, dev server | `serversideup/php:8.4-cli` (lokal) atau image proyek `almira-hris/app:8.4` di T04 | `127.0.0.1:8081` → `8000` | bind `./backend:/var/www/html`; `storage` | `almira-hris_default` |
| `db` | MySQL | `mysql:8.4` (lokal) | `127.0.0.1:3307` → `3306` (opsional) | `mysql-data:/var/lib/mysql` | `almira-hris_default` |
| `node` | Vite/asset build | `node:24-bookworm-slim` (perlu pull ±200–300 MB) atau host Node 22 sementara | `127.0.0.1:5173` (opsional) | bind `./backend:/app` | `almira-hris_default` |
| `mailpit` | Mail sink lokal | `axllent/mailpit` (lokal) | `127.0.0.1:8025` (UI), `1025` (SMTP) | — | `almira-hris_default` |
| `web` | Nginx reverse proxy | **Deferred**; tidak ada image lokal | — | — | — |

Konvensi:

- `compose.yaml`/`docker-compose.yml` final dibuat di **T04**, bukan T02.
- `app` menjalankan `php artisan serve --host=0.0.0.0 --port=8000`; mapping ke
  host `8081`.
- `db` hanya diekspos ke `127.0.0.1:3307` bila developer butuh GUI; aplikasi
  memakai network internal.
- Volume: `almira-hris_mysql-data`, `almira-hris_storage` (atau bind
  `backend/storage`). Jangan memakai volume `wadesk_*`, `hrmgo_*`, `*_sail-*`.
- Network: `almira-hris_default` (compose-managed). Jangan join network
  `wadesk_default`/`hrmgo_default`.
- `.env` lokal tidak di-commit; `.env.example` hanya placeholder. Password DB
  runtime dan root berasal dari `.env` lokal, bukan repo.
- User DB runtime dibatasi; migrator terpisah dipertimbangkan T05.
- `scripts/setup.ps1` dan `verify.ps1` masih PowerShell/Windows. T04 harus
  menambah `scripts/verify.sh` atau memanggil compose dari shell yang dipakai.

## 5. Perintah target setelah T04

Compose final: `backend/compose.yaml`. Selalu sebut `-f` dan project name.

```bash
# dari root repo, memakai project name eksplisit
docker compose -p almira-hris -f backend/compose.yaml up -d db
docker compose -p almira-hris -f backend/compose.yaml run --rm app composer install
docker compose -p almira-hris -f backend/compose.yaml run --rm app php artisan migrate:fresh --seed
docker compose -p almira-hris -f backend/compose.yaml run --rm app php artisan test
docker compose -p almira-hris -f backend/compose.yaml --profile build run --rm node npm ci
docker compose -p almira-hris -f backend/compose.yaml --profile build run --rm node npm run build
docker compose -p almira-hris -f backend/compose.yaml up -d
```

Verifikasi isolasi sebelum/sesudah:

```bash
docker compose -p almira-hris -f backend/compose.yaml config
docker ps --format 'table {{.Names}}\t{{.Image}}\t{{.Ports}}'
docker compose ls
```

Pastikan tidak ada container/volume/network `wadesk`/`hrmgo` yang berubah.

## 6. Yang belum dilakukan di T02 (historis)

- Tidak membuat `docker-compose.yml`/`compose.yaml` final.
- Tidak membuat aplikasi Laravel, `composer.json`, atau `package.json`.
- Tidak pull image, tidak build image, tidak menjalankan container proyek.
- Tidak mengubah container/volume/network `wadesk`/`hrmgo` atau project lain.

T04 sudah membuat `backend/compose.yaml`, `backend/Dockerfile`, scaffold Laravel
13, health endpoint, dan `backend/scripts/verify.sh`. Root `scripts/verify.ps1`
masih host/PowerShell; gunakan `backend/scripts/verify.sh` untuk pipeline
container.
- Tidak memilih CI vendor.
- Tidak memutuskan FPM/nginx produksi.

## 7. Keputusan A02 (disetujui 2026-12-11)

1. **Disetujui:** Laravel 13 + PHP 8.4 + MySQL 8.4 + Node 24.
2. **Disetujui:** pakai `serversideup/php:8.4-cli` lokal sebagai baseline dan
   bangun image proyek di T04 (tanpa pull base PHP).
3. **Disetujui:** pull `node:24-bookworm-slim` (±200–300 MB) untuk service build.
4. **Disetujui:** dev server `php artisan serve` di port 8081; nginx/FPM
   produksi ditunda.
5. **Disetujui:** queue/cache/session = database (tanpa Redis), sesuai A08.
6. **Disetujui:** belum ada CI vendor; CI diputuskan di T04.
