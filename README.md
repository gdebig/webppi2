# FAIR2 — Web PPI FT UI (Engine Baru)

Aplikasi portofolio FAIR untuk Program Profesi Insinyur Fakultas Teknik Universitas Indonesia (`fair.eng.ui.ac.id`). Dibangun ulang dari nol sebagai aplikasi monolit **PHP MVC murni tanpa framework** dengan MySQL 8.4 LTS, Bootstrap 5.3.9, Summernote 0.9.1 (self-hosted), Vite 6, DataTables (server-side), Tom Select, dan Captcha gambar lokal (GD) tanpa layanan pihak ketiga maupun CDN.

---

## 1. Persyaratan Sistem & Dependensi Production

### 1.1 Persyaratan Server, Web Server, PHP, Database, & JavaScript

| Komponen | Versi Produksi Wajib / Disarankan | Konfigurasi & Catatan Penting |
| --- | --- | --- |
| **Sistem Operasi** | **Ubuntu 24.04 LTS** atau **Debian 12+ (Bookworm)** | Minimal **2 vCPU**, **2–4 GB RAM**, **20+ GB SSD** (tambah ruang penyimpanan sesuai estimasi berkas bukti FAIR di `storage/private/`). |
| **Web Server (Utama)** | **Apache 2.4.58+** (`mpm_event`) | Modul wajib: `mod_rewrite`, `mod_headers`, `mod_ssl`, `mod_deflate`, `mod_expires`, `mod_http2`, `proxy_fcgi`, `setenvif`. `DocumentRoot` **wajib** menunjuk ke folder `public/`. Nonaktifkan `mpm_prefork` dan gunakan `php-fpm` agar hemat memori. |
| **Web Server (Alternatif)** | **Nginx 1.24+** + PHP-FPM | Didukung penuh (lihat contoh blok server di Langkah 7B). Wajib aktifkan `gzip`, `http2`, dan blokir akses ke file dot/folder `storage/`. |
| **PHP Runtime** | **PHP 8.6** (minimal **8.5** di produksi; kompatibel **8.4** untuk pengembangan lokal WAMP) | Mode **PHP-FPM** untuk web + **PHP CLI** untuk worker & cron. Tanpa framework PHP (Laravel, CI, Symfony, Slim, dll.). Aktifkan **OPcache + JIT** di produksi. |
| **Ekstensi PHP Wajib** | `pdo_mysql`, `mbstring`, `intl`, `fileinfo`, `sodium`, `curl`, `zip`, `gd`, `json`, `openssl`, `dom`, `opcache` | Dicek otomatis oleh `php bin/console install`. `gd` dipakai untuk Captcha lokal; `sodium` untuk enkripsi internal; `zip` & `dom` untuk XLSX/PDF. |
| **Database** | **MySQL 8.4 LTS** | Engine `InnoDB`, charset `utf8mb4`, collation `utf8mb4_0900_ai_ci`, `sql_mode` ketat (`STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION`), zona waktu `+07:00` (`Asia/Jakarta`). |
| **Composer** | **Composer 2.x** (teruji pada **2.10+**) | Di produksi wajib jalankan `composer install --no-dev --optimize-autoloader --classmap-authoritative` untuk memuat kelas tanpa disk stat berulang. |
| **JavaScript / Frontend Runtime** | **ES2022+ Modules** (Browser modern: Chrome/Edge 115+, Firefox 115+, Safari 16.4+) | Semua skrip aplikasi (`app`, `scoring`, `summernote-init`, `filters`, `data-table`) berupa modul ES tanpa inline script/handler (patuh CSP ketat). |
| **Node.js & npm** *(build-time / CI)* | **Node.js 20 LTS / 22 LTS** & **npm 10+** | Dipakai saat build aset Vite (`npm ci && npm run build`) dan uji E2E Playwright. Di produksi dapat di-build di CI lalu salin `public/build/`, atau gunakan aset lokal ter-minifikasi (`public/assets/{css,js}/*.min.{css,js}`) + vendor self-hosted di `public/assets/vendor/` tanpa CDN. |
| **Process Manager & Scheduler** | **Supervisor 4.x** (atau systemd) + **Cron** | Menjaga worker antrean (`php bin/console jobs:work`) tetap hidup dan menjalankan tugas berkala (`php bin/console schedule:run`) setiap menit. |
| **TLS / HTTPS** | **TLS 1.2 & TLS 1.3** (Let's Encrypt Certbot atau sertifikat resmi UI) | Wajib aktif di produksi karena cookie sesi menggunakan prefix `__Host-webppi` (`Secure`, `HttpOnly`, `SameSite=Lax`) dan header `HSTS`. |

### 1.2 Dependensi PHP (Composer — Daftar Tertutup)

Sesuai `AGENTS.md` dan `ARCHITECTURE.md`, hanya pustaka berikut yang digunakan di `composer.json`:

| Paket | Versi | Lingkup | Fungsi |
| --- | --- | --- | --- |
| `vlucas/phpdotenv` | `^5.6` | Produksi | Membaca variabel lingkungan dari `.env` |
| `ezyang/htmlpurifier` | `^4.18` | Produksi | Sanitasi HTML isian Summernote (profil `fair`) |
| `phpoffice/phpspreadsheet` | `^3.9 \|\| ^4.0` | Produksi | Template, pratinjau/import mahasiswa, dan ekspor laporan XLSX |
| `dompdf/dompdf` | `^3.1` | Produksi | Render laporan PDF (A4 potret & lanskap) |
| `phpmailer/phpmailer` | `^6.9` | Produksi | Pengiriman email aktivasi & reset password via SMTP TLS |
| `phpunit/phpunit` | `^11.5 \|\| ^12.0` | Dev/CI saja | Uji unit, fitur, dan keamanan (`--group security`) |
| `phpstan/phpstan` | `^2.1` | Dev/CI saja | Analisis statis ketat Level 8 |
| `friendsofphp/php-cs-fixer` | `^3.68` | Dev/CI saja | Standarisasi gaya kode PSR-12 + `declare(strict_types=1)` |

### 1.3 Dependensi Frontend (JavaScript, CSS, & Bundler)

| Paket | Versi | Lingkup | Fungsi |
| --- | --- | --- | --- |
| `bootstrap` + `@popperjs/core` | `5.3.9` + `^2.11.8` | Produksi | Komponen UI utama (Bootstrap 6 masih alpha, tidak dipakai) |
| `bootstrap-icons` | `^1.11.3` | Produksi | Ikon UI dibundel lokal (tanpa CDN) |
| `summernote` + `jquery` | `0.9.1` + `^3.7.1` | Produksi | Editor teks kaya self-hosted (`public/assets/vendor/`), dimuat **kondisional** hanya di halaman yang memiliki `<textarea>` |
| `datatables.net` + `datatables.net-bs5` | `^2.2.2` | Produksi | Tabel data server-side (pagination, pencarian, sort) |
| `tom-select` | `^2.4.1` | Produksi | Pemilih multi-opsi dengan pencarian (klaim kompetensi & dosen) |
| `vite` + `sass` | `^6.1.0` + `^1.83.0` | Build/Dev | Bundler & minifier aset ke `public/build/manifest.json` |
| `@playwright/test` | `^1.50.0` | Dev/CI saja | Uji End-to-End (E2E) browser |

### 1.4 Ringkasan Optimasi Performa yang Sudah Aktif di Kode

- **PHP & SQL**:
  - Menghilangkan pola kueri N+1 pada `FairEntryRepository` (batching relasi kompetensi & bukti dengan `IN (...)`; ringkasan kelengkapan 18 form dipadatkan dari ~29 kueri menjadi 2 kueri).
  - Memoization dalam satu siklus request (dengan invalidasi otomatis saat tulis) pada `AcademicPeriodRepository`, `CourseRepository`, `RubricRepository`, dan `ReferenceRepository`.
  - Inisialisasi sesi MySQL (`charset`, `collation`, `sql_mode`, `time_zone`) digabung ke satu perintah `SET` per koneksi di `Core\Database\Connection`.
- **CSS & JavaScript**:
  - Seluruh berkas fallback CSS/JS di `public/assets/` tersedia dalam versi ter-minifikasi (`.min.css` / `.min.js`) dan otomatis dipilih oleh helper `vite()` bersama cache-busting `?v=<filemtime>`.
  - Pemuatan kondisional di `views/layouts/app.php`: jQuery + Summernote (~308 KB) hanya dimuat di halaman ber-`<textarea>`; `filters.js` dan `data-table.js` hanya dimuat jika elemennya ada di halaman.
  - Atribut `defer` pada skrip vendor klasik agar tidak memblokir render awal (First Contentful Paint).
- **HTTP Delivery (`public/.htaccess`)**:
  - Kompresi Gzip (`mod_deflate`) untuk HTML, CSS, JS, JSON, SVG, dan font; header `Cache-Control: public, max-age=31536000, immutable` (`mod_expires` + `mod_headers`) untuk aset statis berversi; serta `FileETag None`.

---

## 2. Setup Pengembangan Lokal (WAMP / Windows)

1. Letakkan proyek di `C:\wamp64\www\webppi2` (atau `webppi-next`).
2. Pilih **PHP 8.5/8.6** (atau 8.4) dan **MySQL 8.4** di menu WampServer; aktifkan modul Apache `rewrite_module`, `headers_module`, `deflate_module`, dan `expires_module`, serta seluruh ekstensi PHP pada bagian 1.1.
3. Pasang dependensi:
   ```powershell
   composer install
   # Opsional jika Node.js 20+ terpasang:
   npm ci
   npm run build
   ```
4. Buat berkas `.env` dan isi kredensial database lokal:
   ```powershell
   copy .env.example .env
   ```
   Pastikan database `fair2` dan `fair2_test` sudah dibuat di MySQL 8.4 (`utf8mb4_0900_ai_ci`). Untuk akses lokal HTTP (`http://webppi.test`), atur `SESSION_SECURE=false` dan `MAIL_DRIVER=log` di `.env`.
5. Jalankan instalasi & buat akun Super Admin pertama:
   ```powershell
   php bin/console install
   php bin/console admin:create
   ```
6. **Menjalankan di browser lokal** — pilih salah satu cara:
   - **Cara cepat lewat `localhost` (tanpa edit file `hosts`)**:
     ```powershell
     php -S localhost:8000 -t public bin/router.php
     ```
     Lalu buka **`http://localhost:8000`** di browser. *(Skrip `bin/router.php` memastikan route bertitik seperti `/mahasiswa/fair/1.1` tetap diteruskan ke `public/index.php`.)*
   - **Cara WAMP Apache VirtualHost**:
     Buat VirtualHost WAMP `webppi.test` (atau port tersendiri seperti `localhost:8080`) dengan `DocumentRoot` ke `C:/wamp64/www/webppi2/public` (bukan root proyek, karena `.htaccess` root proyek menolak akses langsung demi keamanan). Jika memakai `webppi.test`, tambahkan `127.0.0.1 webppi.test` pada `C:\Windows\System32\drivers\etc\hosts`.
7. Jalankan worker antrean di terminal terpisah bila menguji import mahasiswa:
   ```powershell
   php bin/console jobs:work
   ```

---

## 3. Panduan Step-by-Step Deploy ke Server Production

Panduan ini mengasumsikan server Linux **Ubuntu 24.04 LTS** / **Debian 12+** dengan **Apache 2.4 (`mpm_event`)**, **PHP 8.5/8.6 FPM + OPcache**, **MySQL 8.4 LTS**, **Supervisor**, **Cron**, dan **TLS/HTTPS**.

> **Catatan versi PHP**: Ganti `8.5` dengan `8.6` pada seluruh perintah & path `/etc/php/...` apabila PHP 8.6 sudah tersedia di repositori server Anda.

### Langkah 1 — Siapkan Server, Paket Sistem, & Modul Apache

```bash
sudo apt update && sudo apt upgrade -y
sudo apt install -y apache2 mysql-server unzip git curl supervisor certbot python3-certbot-apache ufw

# Pasang PHP 8.5/8.6 FPM beserta seluruh ekstensi wajib
sudo apt install -y php8.5 php8.5-fpm php8.5-cli php8.5-mysql php8.5-mbstring \
  php8.5-intl php8.5-curl php8.5-zip php8.5-gd php8.5-xml php8.5-opcache

# Pasang Composer 2.x (bila belum ada)
curl -sS https://getcomposer.org/installer | php
sudo mv composer.phar /usr/local/bin/composer

# Beralih ke mpm_event (jauh lebih hemat memori dibanding mpm_prefork) dan aktifkan modul wajib
sudo a2dismod mpm_prefork php8.5 2>/dev/null || true
sudo a2enmod mpm_event rewrite headers ssl deflate expires http2 proxy_fcgi setenvif
sudo a2enconf php8.5-fpm
```

### Langkah 2 — Hardening & Optimasi PHP (`php.ini`, OPcache/JIT, & PHP-FPM Pool)

1. Sunting `/etc/php/8.5/fpm/php.ini`:
   ```ini
   ; Keamanan & batas upload
   display_errors = Off
   display_startup_errors = Off
   log_errors = On
   expose_php = Off
   memory_limit = 256M
   max_execution_time = 60
   upload_max_filesize = 6M
   post_max_size = 8M
   date.timezone = Asia/Jakarta

   ; Hardening sesi (selaras dengan SESSION_IDLE_MINUTES=30)
   session.use_strict_mode = 1
   session.use_only_cookies = 1
   session.cookie_httponly = 1
   session.cookie_secure = 1
   session.cookie_samesite = Lax
   session.gc_maxlifetime = 1800

   ; Optimasi OPcache & JIT (produksi)
   opcache.enable = 1
   opcache.memory_consumption = 128
   opcache.interned_strings_buffer = 16
   opcache.max_accelerated_files = 10000
   opcache.validate_timestamps = 0
   opcache.save_comments = 1
   opcache.jit = tracing
   opcache.jit_buffer_size = 64M
   ```
   > Karena `opcache.validate_timestamps = 0`, jalankan `sudo systemctl reload php8.5-fpm` setiap kali Anda men-deploy kode baru agar cache bytecode diperbarui.

2. Pada `/etc/php/8.5/cli/php.ini` (untuk worker import XLSX & laporan besar), atur `memory_limit = 512M` dan `date.timezone = Asia/Jakarta`.

3. Optimasi pool PHP-FPM di `/etc/php/8.5/fpm/pool.d/www.conf` (sesuaikan `pm.max_children` dengan RAM server; contoh berikut untuk server 4 GB RAM, estimasi ~40 MB/proses PHP):
   ```ini
   pm = dynamic
   pm.max_children = 30
   pm.start_servers = 6
   pm.min_spare_servers = 4
   pm.max_spare_servers = 12
   pm.max_requests = 500
   ```

4. Terapkan konfigurasi:
   ```bash
   sudo php-fpm8.5 -t
   sudo systemctl enable --now php8.5-fpm
   sudo systemctl restart php8.5-fpm
   ```

### Langkah 3 — Optimasi MySQL 8.4 LTS (`my.cnf`) & Buat Database Hak Minimal

1. Tambahkan konfigurasi produksi di `/etc/mysql/mysql.conf.d/99-fair2.cnf`:
   ```ini
   [mysqld]
   character-set-server = utf8mb4
   collation-server = utf8mb4_0900_ai_ci
   default-time-zone = '+07:00'
   sql_mode = STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION

   # Memori InnoDB (~50% RAM jika MySQL satu server dengan web, ~70% jika server DB khusus)
   innodb_buffer_pool_size = 1G
   innodb_log_file_size = 256M
   innodb_flush_log_at_trx_commit = 1
   max_connections = 150

   # Observabilitas kueri lambat
   slow_query_log = 1
   slow_query_log_file = /var/log/mysql/fair2-slow.log
   long_query_time = 1
   ```
   Restart MySQL: `sudo systemctl enable --now mysql && sudo systemctl restart mysql`.

2. Buat database dan user hak minimal (jangan pernah memakai `root` di `.env` produksi):
   ```sql
   CREATE DATABASE fair2_prod CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
   CREATE USER 'fair2_app'@'127.0.0.1' IDENTIFIED BY 'GANTI_PASSWORD_ACAK_PANJANG';
   GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, REFERENCES
     ON fair2_prod.* TO 'fair2_app'@'127.0.0.1';
   FLUSH PRIVILEGES;
   ```

### Langkah 4 — Unduh Kode, Optimasi Autoloader, & Build Aset Frontend

```bash
sudo mkdir -p /var/www/fair2
sudo chown $USER:www-data /var/www/fair2
cd /var/www/fair2

# Clone repositori rilis (branch main atau tag rilis tertentu)
git clone <URL_REPO_ANDA> .

# Pasang dependensi PHP produksi dengan authoritative classmap (tercepat & paling ringan)
composer install --no-dev --optimize-autoloader --classmap-authoritative --no-interaction --prefer-dist

# Opsional: Build aset Vite bila Node.js 20/22 LTS tersedia di server atau pipeline CI
# (Bila tidak menjalankan npm build, aplikasi otomatis memakai berkas .min.css/.min.js & vendor self-hosted di public/assets/)
npm ci
npm run build
```

### Langkah 5 — Konfigurasi `.env` Produksi

```bash
cp .env.example .env
chmod 640 .env
```

Sunting `.env` dan isi seluruh kredensial produksi:

```dotenv
APP_NAME="FAIR2 — Web PPI FT UI"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://fair.eng.ui.ac.id
APP_KEY=

DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=fair2_prod
DB_USERNAME=fair2_app
DB_PASSWORD=GANTI_PASSWORD_ACAK_PANJANG

SESSION_COOKIE_NAME=__Host-webppi
SESSION_SECURE=true
SESSION_IDLE_MINUTES=30
HIBP_CHECK_ENABLED=true

# Konfigurasi SMTP TLS
MAIL_DRIVER=smtp
MAIL_HOST=smtp.ui.ac.id
MAIL_PORT=587
MAIL_USERNAME=<SMTP_USER>
MAIL_PASSWORD=<SMTP_PASS>
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS=no-reply@fair.eng.ui.ac.id
MAIL_FROM_NAME="FAIR2 PPI FT UI"

# SSO UI (set true jika CAS/SSO UI telah disetujui)
SSO_ENABLED=true
SSO_BASE_URL=https://sso.ui.ac.id/cas2
SSO_SERVICE_URL=https://fair.eng.ui.ac.id/sso/callback

# Integrasi FAIP PII (wajib HTTPS; tetap nonaktifkan di menu Pengaturan jika endpoint belum HTTPS)
FAIP_API_URL=https://updmember.pii.or.id/api
FAIP_API_KEY=<FAIP_KEY>
FAIP_API_SECRET=<FAIP_SECRET>
```

### Langkah 6 — Inisialisasi Aplikasi, Pengamanan Storage, & Super Admin Pertama

```bash
php bin/console install
php bin/console admin:create
```

> Simpan password acak yang ditampilkan sekali oleh `admin:create`. Akun akan wajib mengganti password saat login pertama (`must_change_password = 1`). `php bin/console install` otomatis menjalankan `key:generate`, `migrate`, `db:seed`, dan `storage:secure`.

Atur kepemilikan dan izin berkas sesuai `SECURITY.md` bagian 8.2 (aplikasi read-only bagi `www-data`, kecuali `storage/`):

```bash
sudo chown -R root:www-data /var/www/fair2
sudo find /var/www/fair2 -type d -exec chmod 750 {} \;
sudo find /var/www/fair2 -type f -exec chmod 640 {} \;
sudo chmod 750 /var/www/fair2/bin/console
sudo chown -R www-data:www-data /var/www/fair2/storage
sudo find /var/www/fair2/storage -type d -exec chmod 750 {} \;
sudo find /var/www/fair2/storage -type f -exec chmod 640 {} \;
```

### Langkah 7 — Konfigurasi Web Server & HTTPS (HTTP/2 + Gzip + Cache)

#### 7A. Apache 2.4 VirtualHost (Disarankan)

1. Terbitkan sertifikat TLS lebih dulu (bila memakai Let's Encrypt):
   ```bash
   sudo certbot certonly --apache -d fair.eng.ui.ac.id
   ```
2. Buat `/etc/apache2/sites-available/fair2.conf`:
   ```apache
   <VirtualHost *:80>
       ServerName fair.eng.ui.ac.id
       Redirect permanent / https://fair.eng.ui.ac.id/
   </VirtualHost>

   <VirtualHost *:443>
       ServerName fair.eng.ui.ac.id
       DocumentRoot /var/www/fair2/public
       Protocols h2 http/1.1

       # TLS 1.2 & 1.3 hardening
       SSLEngine on
       SSLProtocol all -SSLv3 -TLSv1 -TLSv1.1
       SSLHonorCipherOrder off
       SSLCertificateFile /etc/letsencrypt/live/fair.eng.ui.ac.id/fullchain.pem
       SSLCertificateKeyFile /etc/letsencrypt/live/fair.eng.ui.ac.id/privkey.pem

       # Sembunyikan tanda tangan server
       ServerSignature Off

       <Directory "/var/www/fair2">
           Require all denied
           AllowOverride None
       </Directory>

       <Directory "/var/www/fair2/public">
           Require all granted
           Options -Indexes -MultiViews -ExecCGI
           AllowOverride FileInfo Indexes
       </Directory>

       <Directory "/var/www/fair2/storage">
           Require all denied
           Options None
       </Directory>

       # Pastikan PHP diproses melalui PHP-FPM (bukan mod_php)
       <FilesMatch "\.php$">
           SetHandler "proxy:unix:/run/php/php8.5-fpm.sock|fcgi://localhost"
       </FilesMatch>

       ErrorLog ${APACHE_LOG_DIR}/fair2-error.log
       CustomLog ${APACHE_LOG_DIR}/fair2-access.log combined
   </VirtualHost>
   ```
   > **Tips performa tambahan**: Di `/etc/apache2/conf-available/security.conf`, pastikan `ServerTokens Prod` dan `ServerSignature Off`. Aturan kompresi Gzip, cache `immutable` 1 tahun, dan rewrite sudah tersedia di `public/.htaccess`.
3. Aktifkan site dan muat ulang Apache:
   ```bash
   sudo a2ensite fair2.conf
   sudo a2dissite 000-default.conf
   sudo apache2ctl configtest
   sudo systemctl reload apache2
   ```

#### 7B. Alternatif Nginx 1.24+ *(Opsional bila server memakai Nginx)*

```nginx
server {
    listen 80;
    server_name fair.eng.ui.ac.id;
    return 301 https://$host$request_uri;
}

server {
    listen 443 ssl http2;
    server_name fair.eng.ui.ac.id;
    root /var/www/fair2/public;
    index index.php;

    server_tokens off;
    client_max_body_size 8m;

    ssl_certificate     /etc/letsencrypt/live/fair.eng.ui.ac.id/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/fair.eng.ui.ac.id/privkey.pem;
    ssl_protocols       TLSv1.2 TLSv1.3;

    gzip on;
    gzip_vary on;
    gzip_comp_level 5;
    gzip_types text/plain text/css application/javascript application/json image/svg+xml font/woff2 font/woff font/ttf;

    location ~ /\.(?!well-known) {
        deny all;
    }

    location ~* \.(css|js|woff2|woff|ttf|eot|png|jpe?g|svg|ico)$ {
        expires 1y;
        add_header Cache-Control "public, max-age=31536000, immutable";
        access_log off;
        try_files $uri =404;
    }

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.5-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
    }
}
```

### Langkah 8 — Worker Antrean (`jobs:work`) & Cron (`schedule:run`)

1. Buat konfigurasi Supervisor `/etc/supervisor/conf.d/fair2-worker.conf`:
   ```ini
   [program:fair2-worker]
   command=/usr/bin/php /var/www/fair2/bin/console jobs:work
   directory=/var/www/fair2
   user=www-data
   autostart=true
   autorestart=true
   stopwaitsecs=30
   numprocs=1
   redirect_stderr=true
   stdout_logfile=/var/www/fair2/storage/logs/worker.log
   stdout_logfile_maxbytes=10MB
   stdout_logfile_backups=5
   ```
   Aktifkan:
   ```bash
   sudo supervisorctl reread
   sudo supervisorctl update
   sudo supervisorctl start fair2-worker
   sudo supervisorctl status fair2-worker
   ```

2. Tambahkan cron untuk `www-data` (`sudo crontab -u www-data -e`):
   ```cron
   * * * * * /usr/bin/php /var/www/fair2/bin/console schedule:run >> /var/www/fair2/storage/logs/schedule.log 2>&1
   ```

### Langkah 9 — Firewall (UFW) & Backup Harian Terenkripsi

1. Aktifkan firewall minimal (izinkan hanya SSH, HTTP, dan HTTPS; tutup port MySQL `3306` dari publik):
   ```bash
   sudo ufw default deny incoming
   sudo ufw default allow outgoing
   sudo ufw allow OpenSSH
   sudo ufw allow 'Apache Full'
   sudo ufw enable
   ```
2. Siapkan cron backup harian (user `root`, simpan di luar `/var/www/fair2`, misalnya `/var/backups/fair2/`, retensi 30 hari, dienkripsi GPG/age):
   - Dump database konsisten: `mysqldump --single-transaction --routines --triggers fair2_prod | gzip > /var/backups/fair2/db-$(date +%F).sql.gz`
   - Sinkronisasi berkas unggahan terenkripsi: `rsync -a /var/www/fair2/storage/private/ /var/backups/fair2/private/`
   - Jadwalkan uji restore ke server staging setiap semester.

### Langkah 10 — Migrasi Data Engine Lama *(Opsional saat Cutover)*

1. Bekukan engine lama (mode baca-saja) dan siapkan akses baca ke database `2022ppirpl` di `.env` (`LEGACY_DB_*` dan `LEGACY_UPLOADS_PATH`).
2. Jalankan migrasi idempoten & cek rekonsiliasi:
   ```bash
   php bin/console legacy:import
   ```
3. Pastikan keluaran `"reconciled": true`, lalu hapus variabel `LEGACY_*` dari `.env` dan pindahkan/hapus folder `public/uploads/docs/` lama.

### Langkah 11 — Prosedur Update / Rilis Berikutnya

Setiap kali memperbarui kode ke versi terbaru di server produksi, jalankan urutan berikut:

```bash
cd /var/www/fair2
sudo -u root git pull origin main
composer install --no-dev --optimize-autoloader --classmap-authoritative --no-interaction --prefer-dist
# Jika ada perubahan aset frontend & Node.js terpasang:
# npm ci && npm run build
php bin/console migrate
sudo systemctl reload php8.5-fpm          # Wajib agar OPcache memuat ulang bytecode baru
sudo supervisorctl restart fair2-worker   # Wajib agar worker memuat kode baru
```

### Langkah 12 — Checklist Verifikasi Pasca-Deploy

- [ ] `https://fair.eng.ui.ac.id/login` terbuka lewat HTTP/2 dengan TLS valid dan gambar Captcha lokal (`/captcha`) tampil.
- [ ] Request langsung ke `/.env`, `/storage/.htaccess`, `/storage/private/...`, `/composer.json`, dan `/src/...` menghasilkan **403/404**.
- [ ] Header respons memuat `Content-Security-Policy`, `Strict-Transport-Security`, `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`.
- [ ] DevTools → tab Network menunjukkan aset `.css`/`.js` terkompresi (`Content-Encoding: gzip`), ber-cache `max-age=31536000, immutable`, dan halaman dashboard **tidak** memuat `summernote-lite.min.js`.
- [ ] Login Super Admin pertama memaksa ganti password; buat Periode Akademik aktif dan tinjau seluruh pengaturan bertanda *"Menunggu keputusan prodi"* di `/admin/settings` dan `/admin/master/grade-scales`.
- [ ] Uji sesi idle 30 menit otomatis logout kembali ke `/login`.
- [ ] Jalankan pemindaian baseline OWASP ZAP tanpa temuan High sebelum membuka akses ke mahasiswa/dosen.

---

## 4. Perintah Kualitas & Pengujian

```powershell
# Gaya kode PSR-12
php vendor/friendsofphp/php-cs-fixer/php-cs-fixer fix --sequential --using-cache=no --dry-run --diff

# Analisis statis Level 8
php vendor/phpstan/phpstan/phpstan analyse --no-progress

# Seluruh uji (Core, Unit Rubrik, Feature FR-*, Security)
php vendor/phpunit/phpunit/phpunit --testdox

# Uji grup keamanan wajib (SECURITY.md bagian 11)
php vendor/phpunit/phpunit/phpunit --group security --testdox

# Audit kerentanan dependensi
composer audit
```
