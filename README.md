# MOTIVA — Mobility & Overtime Integrated Application

**MOTIVA** adalah aplikasi web berbasis **Laravel 12** dan **Filament v3** untuk pengelolaan perjalanan dinas (Memo, SPPD, Biaya SPPD beserta Evidence per komponen), perintah & pertanggungjawaban kerja lembur (SPKL dengan validasi kepatuhan PP 35/2021), rekapitulasi tagihan bulanan (Rekap Perjalanan Dinas, Rekap Tiket & Akomodasi, Rekap Biaya Lembur), serta alur persetujuan berjenjang dengan tanda tangan digital dan notifikasi email.

---

## Fitur Utama

1. **Dokumen & Pengajuan**
   - **Memo & Perjalanan Dinas**: Pengajuan memo penugasan beserta daftar pegawai.
   - **SPPD**: Pembuatan otomatis dari Memo yang disetujui, persetujuan berjenjang (Supervisor → Manajer), dan cetak PDF SPPD.
   - **Lembur (SPKL)**: Penyimpanan draf terlebih dahulu, ajukan ke Manajer, perhitungan otomatis durasi & tarif sesuai pola kerja (Shift / Non-Shift, Normal / Libur), validasi batas lembur PP 35/2021, serta pelaporan realisasi (Bagian B).
2. **Keuangan & Rekapitulasi**
   - **Tarif Standar SPPD**: Pengelolaan tarif standar dalam/luar negeri.
   - **Biaya Perjalanan Dinas**: Perhitungan rincian biaya SPPD (single maupun bulking per Nomor Memo), upload evidence (foto/PDF) per jenis komponen biaya, tanda tangan persetujuan pegawai, dan cetak PDF beserta lampiran evidence.
   - **Rekap Perjalanan Dinas & Rekap Biaya Lembur**: Sinkronisasi otomatis/manual per periode bulan, persetujuan berjenjang (**Manajer → Division Head Perkasa → Division Head PGN**), dan cetak PDF.
   - **Rekap Tiket & Akomodasi**: Pengisian per pegawai atau gabungan 1 invoice beserta management fee & lampiran invoice.
3. **Persetujuan, Tanda Tangan Digital & Integrasi DIGIO**
   - Alur persetujuan berbasis otoritas struktural (`Supervisor`, `Manager`, `Business Division Head Perkasa`, `Division Head PGN`).
   - Tanda tangan digital (gambar / upload / QR verification token).
   - Mendukung mode **Standalone** maupun **Iframe SSO DIGIO** (berbagi sesi Redis DIGIO).

---

## Kebutuhan Sistem (Production Requirements)

Pastikan server production memenuhi spesifikasi berikut:

- **PHP**: `>= 8.3` (direkomendasikan `8.3.x`)
- **Ekstensi PHP Wajib**:
  - `pdo_sqlsrv` & `sqlsrv` (Microsoft Drivers for PHP for SQL Server)
  - `redis` (`phpredis`)
  - `intl`, `bcmath`, `zip`, `gd`, `mbstring`, `openssl`, `fileinfo`, `ctype`, `xml`, `curl`
- **Database**: **Microsoft SQL Server 2022** + **Microsoft ODBC Driver 18 for SQL Server**
- **Cache & Queue Broker**: **Redis Server** (`>= 6.x` / `7.x`)
- **PDF & Lampiran Utility**: `poppler-utils` (`pdftoppm`) — wajib terpasang di `$PATH` agar lampiran PDF pada evidence Biaya SPPD dapat dirender menjadi halaman gambar saat cetak PDF.
- **Build Tools** (saat build/deploy): Composer 2, Node.js `>= 20`, NPM.

---

## Konfigurasi Environment Production (`.env`)

Salin template `.env.production.example` menjadi `.env`:

```bash
cp .env.production.example .env
```

Sesuaikan variabel penting berikut di `.env`:

### 1. Aplikasi & Keamanan
```env
APP_NAME="MOTIVA"
APP_ENV=production
APP_KEY=                # isi dengan php artisan key:generate
APP_DEBUG=false
APP_URL=https://motiva.domain-anda.com
APP_LOCALE=id
LOG_CHANNEL=daily
LOG_LEVEL=warning
```

### 2. Database (SQL Server 2022)
```env
DB_CONNECTION=sqlsrv
DB_HOST=127.0.0.1
DB_PORT=1433
DB_DATABASE=motiva
DB_USERNAME=sa
DB_PASSWORD=password_sqlserver_anda
DB_ENCRYPT=true
DB_TRUST_SERVER_CERTIFICATE=true
```
> **Catatan:** Pastikan database target (misalnya `motiva`) sudah dibuat di SQL Server 2022 sebelum menjalankan migrasi.

### 3. Redis, Cache, Session & Queue
```env
SESSION_DRIVER=database
SESSION_CONNECTION=sqlsrv
SESSION_LIFETIME=120

CACHE_STORE=redis
QUEUE_CONNECTION=redis
REDIS_CLIENT=phpredis
REDIS_HOST=127.0.0.1
REDIS_PASSWORD=null
REDIS_PORT=6379
```

### 4. Mode Aplikasi (Standalone vs DIGIO Iframe)
- **Mode Standalone** (akses langsung lewat browser):
  ```env
  MOTIVA_AUTH_DRIVER=local
  MOTIVA_IFRAME_ENABLED=false
  SESSION_SAME_SITE=lax
  SESSION_SECURE_COOKIE=true
  ```
- **Mode DIGIO Iframe / SSO**:
  ```env
  MOTIVA_AUTH_DRIVER=digio
  MOTIVA_DIGIO_FALLBACK_LOGIN=false
  MOTIVA_IFRAME_ENABLED=true
  MOTIVA_IFRAME_ALLOWED_ORIGINS=https://digio.pgn.co.id

  DIGIO_PORTAL_URL=https://digio.pgn.co.id
  DIGIO_SESSION_COOKIE=digio_sessionID
  DIGIO_SESSION_PREFIX=digio:sessions
  DIGIO_SESSION_EXP_MIN=120
  DIGIO_SESSION_FORMAT=auto
  DIGIO_REDIS_HOST=10.129.14.138
  DIGIO_REDIS_PORT=6379
  DIGIO_REDIS_USERNAME=digio_app
  DIGIO_REDIS_PASSWORD=password_redis_digio

  # Wajib "none" dan true jika berjalan di dalam iframe HTTPS cross-site
  SESSION_SAME_SITE=none
  SESSION_SECURE_COOKIE=true
  ```

### 5. Email SMTP (Notifikasi Persetujuan)
Notifikasi email dikirim melalui queue (`QUEUE_CONNECTION=redis`), pastikan kredensial SMTP valid:
```env
MAIL_MAILER=smtp
MAIL_SCHEME=tls
MAIL_HOST=smtp.office365.com
MAIL_PORT=587
MAIL_USERNAME=notifikasi@domain-anda.com
MAIL_PASSWORD=password_atau_app_password
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS="motiva@domain-anda.com"
MAIL_FROM_NAME="${APP_NAME}"
```

---

## Panduan Deployment ke Production

### Opsi A: Deployment dengan Docker (FrankenPHP)

File `compose.yaml` dan `docker/php/Dockerfile` sudah menyediakan stack lengkap (`app` FrankenPHP, `worker`, `scheduler`, `sqlserver`, `redis`).

1. **Siapkan `.env` production**:
   ```bash
   cp .env.production.example .env
   # Edit .env sesuai host/port/kredensial production
   ```
2. **Build & jalankan container**:
   ```bash
   docker compose build --no-cache
   docker compose up -d
   ```
3. **Install dependency & build aset**:
   ```bash
   docker exec motiva-app composer install --no-dev --optimize-autoloader
   npm ci && npm run build
   ```
4. **Inisialisasi Laravel, Migrasi & Seeder Awal**:
   ```bash
   docker exec motiva-app php artisan key:generate
   docker exec motiva-app php artisan storage:link
   docker exec motiva-app php artisan migrate --force
   docker exec motiva-app php artisan db:seed --force
   ```
   > Jika hanya ingin menginisialisasi role, admin, dan master pegawai tanpa data sample:
   > ```bash
   > docker exec motiva-app php artisan db:seed --class=RolesAndPermissionsSeeder --force
   > docker exec motiva-app php artisan db:seed --class=AdminSeeder --force
   > docker exec motiva-app php artisan db:seed --class=SnapshotMasterAndEmployeeSeeder --force
   > ```
5. **Optimasi Cache Production**:
   ```bash
   docker exec motiva-app php artisan optimize
   docker exec motiva-app php artisan filament:optimize
   ```
6. **Pastikan Worker & Scheduler Berjalan**:
   ```bash
   docker compose ps
   # Pastikan motiva-app, motiva-worker, motiva-scheduler berstatus Up / healthy
   ```

---

### Opsi B: Deployment Native (Windows Server IIS / Linux Nginx + PHP-FPM)

1. **Pull kode terbaru**:
   ```bash
   git pull origin <branch>
   ```
2. **Install dependency PHP & build frontend**:
   ```bash
   composer install --no-dev --optimize-autoloader
   npm ci
   npm run build
   ```
3. **Konfigurasi `.env` & Generate Key**:
   ```bash
   cp .env.production.example .env
   php artisan key:generate
   ```
4. **Buat Symlink Storage & Atur Permission**:
   ```bash
   php artisan storage:link
   ```
   - Di **Linux**: pastikan user web server (`www-data` / `nginx`) memiliki hak tulis ke `storage/` dan `bootstrap/cache/`.
   - Di **Windows IIS**: pastikan `IUSR` dan `IIS_IUSRS` memiliki permission **Modify** pada folder `storage/` dan `bootstrap/cache/`.
5. **Jalankan Migrasi & Seeder Database**:
   ```bash
   php artisan migrate --force
   php artisan db:seed --force
   ```
   > Untuk deployment ulang / update aplikasi (tanpa hapus data): cukup jalankan `php artisan migrate --force`. **Jangan** jalankan `migrate:fresh` di server production yang sudah berisi data transaksi!
6. **Optimasi Cache Laravel & Filament**:
   ```bash
   php artisan optimize:clear
   php artisan optimize
   php artisan filament:optimize
   ```
7. **Konfigurasi Web Server**:
   - Arahkan **Document Root** ke folder `public/`.
   - Pastikan **HTTPS/SSL** aktif (wajib jika menggunakan `SESSION_SECURE_COOKIE=true` dan iframe DIGIO).
   - Naikkan `upload_max_filesize` dan `post_max_size` di `php.ini` minimal `20M` (untuk upload evidence foto/PDF).
8. **Jalankan Queue Worker & Scheduler (Wajib untuk Notifikasi Email)**:
   - **Queue Worker**:
     ```bash
     php artisan queue:work redis --sleep=1 --tries=3 --timeout=90 --max-jobs=1000 --max-time=3600
     ```
     - Di **Linux**: kelola menggunakan **Supervisor** atau **systemd** agar otomatis restart jika berhenti.
     - Di **Windows Server**: jalankan sebagai Windows Service menggunakan **NSSM** (Non-Sucking Service Manager).
   - **Scheduler** (setiap 1 menit):
     ```bash
     php artisan schedule:run --no-interaction
     ```
     - Di **Linux**: tambahkan ke crontab (`* * * * * cd /path/to/motiva && php artisan schedule:run >> /dev/null 2>&1`).
     - Di **Windows Server**: jadwalkan melalui **Windows Task Scheduler** setiap 1 menit.

---

## Checklist Update / Release ke Production

Setiap kali melakukan deploy pembaruan kode ke production:

```bash
php artisan down
git pull origin <branch>
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force
php artisan optimize:clear
php artisan optimize
php artisan filament:optimize
php artisan queue:restart
php artisan up
```

---

## Pengembangan & Pengujian Lokal

```bash
# Menjalankan seluruh container lokal (app, worker, scheduler, sqlserver, redis, mailpit)
docker compose up -d

# Reset database & seed data master terbaru
docker exec motiva-app php artisan migrate:fresh --seed

# Menjalankan automated tests
docker exec motiva-app php -d memory_limit=512M vendor/bin/phpunit
```

- Aplikasi lokal: `http://localhost:8080`
- Mailpit UI (preview email lokal): `http://localhost:8025`

---

## Troubleshooting Production

| Kendala | Penyebab Umum & Solusi |
| :--- | :--- |
| **Email notifikasi tidak terkirim** | Pastikan service `queue:work redis` aktif, Redis berjalan, dan kredensial SMTP di `.env` benar. Cek tabel `failed_jobs` atau `storage/logs/laravel.log`. |
| **Lampiran PDF pada cetak Biaya SPPD tidak muncul sebagai gambar** | Pastikan paket `poppler-utils` (`pdftoppm`) terpasang dan dapat dieksekusi oleh user PHP/web server. |
| **Gambar/evidence tidak tampil atau 404** | Jalankan `php artisan storage:link` dan pastikan folder `storage/app/public` dapat diakses serta dibaca oleh web server. |
| **Login gagal saat diakses lewat iframe DIGIO** | Pastikan `APP_URL` menggunakan `https://`, `SESSION_SAME_SITE=none`, `SESSION_SECURE_COOKIE=true`, serta koneksi ke `DIGIO_REDIS_HOST` terbuka. |
| **Perubahan UI/menu Filament belum muncul setelah deploy** | Jalankan `php artisan filament:clear-cached-components`, `php artisan optimize:clear`, lalu `php artisan filament:optimize`. |
