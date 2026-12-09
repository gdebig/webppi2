#!/usr/bin/env bash
# ==============================================================================
# FAIR2 — Web PPI FT UI | Skrip Setup Server Staging (Ubuntu 24.04 / Debian 12+)
# Stack: Apache 2.4 (mpm_event) + PHP 8.5/8.6/8.4 FPM + MySQL 8.4 + Supervisor
#
# Cara pakai di server Linux:
#   sudo bash deploy/setup-server.sh \
#     --host staging.fair.eng.ui.ac.id \
#     --zip /tmp/fair2-production-v2.0.0.zip
#
# Jika --host tidak diisi, skrip otomatis mendeteksi IP server untuk staging HTTP.
# ==============================================================================
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
APP_DIR="/var/www/fair2"
ZIP_FILE=""
SERVER_HOST=""
DB_NAME="fair2_staging"
DB_USER="fair2_app"
PHP_VER=""
SKIP_FIREWALL=0

usage() {
    cat <<EOF
Penggunaan: sudo bash $0 [opsi]

Opsi:
  --host <domain-atau-ip>   Domain staging atau IP server (default: deteksi IP otomatis)
  --zip <path-file-zip>     Path ke fair2-production-v2.0.0.zip (default: cari di folder saat ini / /tmp)
  --app-dir <path>          Direktori instalasi aplikasi (default: /var/www/fair2)
  --db-name <nama>          Nama database MySQL (default: fair2_staging)
  --db-user <user>          User MySQL hak minimal (default: fair2_app)
  --php-ver <8.6|8.5|8.4>   Paksa versi PHP tertentu (default: deteksi 8.6 -> 8.5 -> 8.4)
  --skip-firewall           Lewati konfigurasi UFW
  -h, --help                Tampilkan bantuan ini
EOF
}

while [[ $# -gt 0 ]]; do
    case "$1" in
        --host) SERVER_HOST="${2:?Nilai --host wajib diisi}"; shift 2 ;;
        --zip) ZIP_FILE="${2:?Nilai --zip wajib diisi}"; shift 2 ;;
        --app-dir) APP_DIR="${2:?Nilai --app-dir wajib diisi}"; shift 2 ;;
        --db-name) DB_NAME="${2:?Nilai --db-name wajib diisi}"; shift 2 ;;
        --db-user) DB_USER="${2:?Nilai --db-user wajib diisi}"; shift 2 ;;
        --php-ver) PHP_VER="${2:?Nilai --php-ver wajib diisi}"; shift 2 ;;
        --skip-firewall) SKIP_FIREWALL=1; shift ;;
        -h|--help) usage; exit 0 ;;
        *) echo "Opsi tidak dikenal: $1" >&2; usage; exit 1 ;;
    esac
done

if [[ "${EUID}" -ne 0 ]]; then
    echo "[ERROR] Skrip ini harus dijalankan sebagai root (gunakan sudo)." >&2
    exit 1
fi

# Validasi nama database & user agar aman dari karakter tidak sah
if [[ ! "${DB_NAME}" =~ ^[a-zA-Z0-9_]+$ ]] || [[ ! "${DB_USER}" =~ ^[a-zA-Z0-9_]+$ ]]; then
    echo "[ERROR] --db-name dan --db-user hanya boleh berisi huruf, angka, dan underscore." >&2
    exit 1
fi

# Deteksi OS
if [[ ! -f /etc/os-release ]]; then
    echo "[ERROR] /etc/os-release tidak ditemukan. Hanya mendukung Ubuntu/Debian." >&2
    exit 1
fi
# shellcheck disable=SC1091
source /etc/os-release
OS_ID="${ID:-unknown}"
if [[ "${OS_ID}" != "ubuntu" && "${OS_ID}" != "debian" ]]; then
    echo "[ERROR] OS '${OS_ID}' tidak didukung oleh skrip ini (hanya Ubuntu/Debian)." >&2
    exit 1
fi

# Cari file ZIP otomatis jika --zip tidak diberikan
if [[ -z "${ZIP_FILE}" ]]; then
    for candidate in \
        "${PWD}/fair2-production-v2.0.0.zip" \
        "${SCRIPT_DIR}/../dist/fair2-production-v2.0.0.zip" \
        "/tmp/fair2-production-v2.0.0.zip"; do
        if [[ -f "${candidate}" ]]; then
            ZIP_FILE="${candidate}"
            break
        fi
    done
fi

if [[ -z "${ZIP_FILE}" || ! -f "${ZIP_FILE}" ]]; then
    echo "[ERROR] File ZIP produksi tidak ditemukan. Berikan path dengan --zip /path/ke/fair2-production-v2.0.0.zip" >&2
    exit 1
fi

# Deteksi host/IP default untuk staging
if [[ -z "${SERVER_HOST}" ]]; then
    SERVER_HOST="$(hostname -I 2>/dev/null | awk '{print $1}')"
    SERVER_HOST="${SERVER_HOST:-localhost}"
fi
APP_URL="http://${SERVER_HOST}"

echo "======================================================================"
echo " FAIR2 — Web PPI FT UI | Setup Server Staging"
echo " OS           : ${PRETTY_NAME:-${OS_ID}}"
echo " Host / URL   : ${APP_URL}"
echo " Direktori    : ${APP_DIR}"
echo " Paket ZIP    : ${ZIP_FILE}"
echo " Database     : ${DB_NAME} (user: ${DB_USER})"
echo "======================================================================"

echo "[1/9] Memasang paket dasar sistem (Apache, MySQL, Supervisor, utilitas)..."
export DEBIAN_FRONTEND=noninteractive
apt-get update -y
apt-get install -y --no-install-recommends \
    ca-certificates curl gnupg lsb-release unzip git openssl \
    apache2 mysql-server supervisor ufw cron

# Tambahkan repositori PHP 8.5/8.6/8.4 (ondrej/php untuk Ubuntu, sury untuk Debian) bila belum ada
pick_php_version() {
    local requested="$1"
    if [[ -n "${requested}" ]]; then
        if apt-cache show "php${requested}-fpm" >/dev/null 2>&1; then
            echo "${requested}"
            return 0
        fi
        return 1
    fi
    for v in 8.6 8.5 8.4; do
        if apt-cache show "php${v}-fpm" >/dev/null 2>&1; then
            echo "${v}"
            return 0
        fi
    done
    return 1
}

if ! RESOLVED_PHP="$(pick_php_version "${PHP_VER}")"; then
    echo "[1b/9] Menambahkan repositori PHP resmi (${OS_ID}) agar PHP 8.5/8.4 tersedia..."
    if [[ "${OS_ID}" == "ubuntu" ]]; then
        apt-get install -y software-properties-common
        add-apt-repository -y ppa:ondrej/php
    else
        curl -fsSL https://packages.sury.org/php/apt.gpg | gpg --dearmor -o /usr/share/keyrings/sury-php.gpg
        echo "deb [signed-by=/usr/share/keyrings/sury-php.gpg] https://packages.sury.org/php/ $(lsb_release -sc) main" \
            > /etc/apt/sources.list.d/sury-php.list
    fi
    apt-get update -y
    RESOLVED_PHP="$(pick_php_version "${PHP_VER}")" || {
        echo "[ERROR] Paket php8.6/8.5/8.4-fpm tidak ditemukan di repositori apt." >&2
        exit 1
    }
fi
PHP_VER="${RESOLVED_PHP}"
echo "    -> Menggunakan PHP ${PHP_VER}"

echo "[2/9] Memasang PHP ${PHP_VER} FPM, CLI, seluruh ekstensi wajib, & Composer..."
apt-get install -y --no-install-recommends \
    "php${PHP_VER}" "php${PHP_VER}-fpm" "php${PHP_VER}-cli" \
    "php${PHP_VER}-mysql" "php${PHP_VER}-mbstring" "php${PHP_VER}-intl" \
    "php${PHP_VER}-curl" "php${PHP_VER}-zip" "php${PHP_VER}-gd" \
    "php${PHP_VER}-xml" "php${PHP_VER}-opcache"

# Set versi PHP CLI default
update-alternatives --set php "/usr/bin/php${PHP_VER}" >/dev/null 2>&1 || true

if ! command -v composer >/dev/null 2>&1; then
    echo "    -> Memasang Composer 2..."
    EXPECTED_CHECKSUM="$(curl -fsSL https://composer.github.io/installer.sig)"
    php -r "copy('https://getcomposer.org/installer', '/tmp/composer-setup.php');"
    ACTUAL_CHECKSUM="$(php -r "echo hash_file('sha384', '/tmp/composer-setup.php');")"
    if [[ "${EXPECTED_CHECKSUM}" != "${ACTUAL_CHECKSUM}" ]]; then
        rm -f /tmp/composer-setup.php
        echo "[ERROR] Checksum installer Composer tidak cocok!" >&2
        exit 1
    fi
    php /tmp/composer-setup.php --quiet --install-dir=/usr/local/bin --filename=composer
    rm -f /tmp/composer-setup.php
fi

echo "[3/9] Menerapkan konfigurasi hardening & optimasi PHP-FPM + OPcache..."
install -m 644 "${SCRIPT_DIR}/php/99-fair2-fpm.ini" "/etc/php/${PHP_VER}/fpm/conf.d/99-fair2.ini"
install -m 644 "${SCRIPT_DIR}/php/99-fair2-cli.ini" "/etc/php/${PHP_VER}/cli/conf.d/99-fair2.ini"
install -m 644 "${SCRIPT_DIR}/php/zz-fair2-pool.conf" "/etc/php/${PHP_VER}/fpm/pool.d/zz-fair2.conf"
"php-fpm${PHP_VER}" -t
systemctl enable --now "php${PHP_VER}-fpm"
systemctl restart "php${PHP_VER}-fpm"

echo "[4/9] Mengonfigurasi MySQL & membuat database/user hak minimal..."
MYSQL_VER="$(mysqld --version 2>/dev/null | grep -oE '[0-9]+\.[0-9]+\.[0-9]+' | head -n1 || echo '8.0.0')"
echo "    -> Versi MySQL terdeteksi: ${MYSQL_VER}"
if [[ ! "${MYSQL_VER}" =~ ^8\.4\. ]]; then
    echo "    [CATATAN] Rekomendasi produksi adalah MySQL 8.4 LTS. Versi terpasang saat ini ${MYSQL_VER} tetap kompatibel untuk staging."
fi

install -m 644 "${SCRIPT_DIR}/mysql/99-fair2.cnf" /etc/mysql/mysql.conf.d/99-fair2.cnf
# Jika MySQL < 8.0.30, ganti innodb_redo_log_capacity ke innodb_log_file_size
if dpkg --compare-versions "${MYSQL_VER}" lt "8.0.30"; then
    sed -i 's/^innodb_redo_log_capacity = .*/innodb_log_file_size = 256M/' /etc/mysql/mysql.conf.d/99-fair2.cnf
fi
systemctl enable --now mysql
systemctl restart mysql

DB_PASS="$(openssl rand -hex 20)"
mysql --protocol=socket -u root <<SQL
CREATE DATABASE IF NOT EXISTS \`${DB_NAME}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
CREATE USER IF NOT EXISTS '${DB_USER}'@'127.0.0.1' IDENTIFIED BY '${DB_PASS}';
ALTER USER '${DB_USER}'@'127.0.0.1' IDENTIFIED BY '${DB_PASS}';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, REFERENCES
  ON \`${DB_NAME}\`.* TO '${DB_USER}'@'127.0.0.1';
FLUSH PRIVILEGES;
SQL

echo "[5/9] Mengekstrak aplikasi ke ${APP_DIR} & memasang dependensi Composer (tanpa dev)..."
TMP_EXTRACT="$(mktemp -d)"
trap 'rm -rf "${TMP_EXTRACT}"' EXIT
unzip -q "${ZIP_FILE}" -d "${TMP_EXTRACT}"

SRC_ROOT="${TMP_EXTRACT}/fair2"
if [[ ! -d "${SRC_ROOT}" ]]; then
    SRC_ROOT="${TMP_EXTRACT}"
fi

mkdir -p "${APP_DIR}"
# Pertahankan .env dan storage/private bila ini re-run pada server staging yang sudah ada
if [[ -f "${APP_DIR}/.env" ]]; then
    cp -a "${APP_DIR}/.env" "${TMP_EXTRACT}/.env.existing"
fi
cp -a "${SRC_ROOT}/." "${APP_DIR}/"
if [[ -f "${TMP_EXTRACT}/.env.existing" ]]; then
    cp -a "${TMP_EXTRACT}/.env.existing" "${APP_DIR}/.env"
    echo "    -> .env yang sudah ada dipertahankan."
fi

cd "${APP_DIR}"
COMPOSER_ALLOW_SUPERUSER=1 composer install \
    --no-dev \
    --optimize-autoloader \
    --classmap-authoritative \
    --no-interaction \
    --prefer-dist

echo "[6/9] Menyiapkan .env staging & menjalankan instalasi aplikasi (migrate, seed, storage:secure)..."
if [[ ! -f "${APP_DIR}/.env" ]]; then
    sed \
        -e "s|__APP_URL__|${APP_URL}|g" \
        -e "s|__DB_NAME__|${DB_NAME}|g" \
        -e "s|__DB_USER__|${DB_USER}|g" \
        -e "s|__DB_PASS__|${DB_PASS}|g" \
        "${SCRIPT_DIR}/env.staging.template" > "${APP_DIR}/.env"
    chmod 640 "${APP_DIR}/.env"
else
    # Sinkronkan password DB baru bila .env sebelumnya dibuat dari template
    sed -i \
        -e "s|^DB_DATABASE=.*|DB_DATABASE=${DB_NAME}|" \
        -e "s|^DB_USERNAME=.*|DB_USERNAME=${DB_USER}|" \
        -e "s|^DB_PASSWORD=.*|DB_PASSWORD=${DB_PASS}|" \
        "${APP_DIR}/.env"
fi

php "${APP_DIR}/bin/console" install

echo "[7/9] Mengatur kepemilikan & izin berkas (750/640 sesuai SECURITY.md 8.2)..."
chown -R root:www-data "${APP_DIR}"
find "${APP_DIR}" -type d -exec chmod 750 {} \;
find "${APP_DIR}" -type f -exec chmod 640 {} \;
chmod 750 "${APP_DIR}/bin/console"
chown -R www-data:www-data "${APP_DIR}/storage"
find "${APP_DIR}/storage" -type d -exec chmod 750 {} \;
find "${APP_DIR}/storage" -type f -exec chmod 640 {} \;

echo "[8/9] Mengonfigurasi Apache 2.4 (mpm_event + PHP-FPM) & VirtualHost Staging..."
a2dismod mpm_prefork "php${PHP_VER}" 2>/dev/null || true
a2enmod mpm_event rewrite headers ssl deflate expires http2 proxy_fcgi setenvif
a2enconf "php${PHP_VER}-fpm"

if [[ -f /etc/apache2/conf-available/security.conf ]]; then
    sed -i -e 's/^ServerTokens .*/ServerTokens Prod/' -e 's/^ServerSignature .*/ServerSignature Off/' \
        /etc/apache2/conf-available/security.conf
fi

sed \
    -e "s|__SERVER_NAME__|${SERVER_HOST}|g" \
    -e "s|__APP_DIR__|${APP_DIR}|g" \
    -e "s|__PHP_VER__|${PHP_VER}|g" \
    "${SCRIPT_DIR}/apache/fair2-staging.conf" > /etc/apache2/sites-available/fair2.conf

a2ensite fair2.conf
a2dissite 000-default.conf 2>/dev/null || true
apache2ctl configtest
systemctl enable --now apache2
systemctl restart apache2

echo "[9/9] Mengaktifkan Supervisor worker, Cron scheduler, & Firewall (UFW)..."
sed "s|__APP_DIR__|${APP_DIR}|g" "${SCRIPT_DIR}/supervisor/fair2-worker.conf" \
    > /etc/supervisor/conf.d/fair2-worker.conf
systemctl enable --now supervisor
supervisorctl reread
supervisorctl update
supervisorctl restart fair2-worker || supervisorctl start fair2-worker

sed "s|__APP_DIR__|${APP_DIR}|g" "${SCRIPT_DIR}/cron/fair2-schedule" \
    > /etc/cron.d/fair2-schedule
chmod 644 /etc/cron.d/fair2-schedule
systemctl enable --now cron

if [[ "${SKIP_FIREWALL}" -eq 0 ]]; then
    ufw allow OpenSSH >/dev/null 2>&1 || true
    ufw allow 'Apache Full' >/dev/null 2>&1 || true
    ufw --force enable >/dev/null 2>&1 || true
fi

echo ""
echo "======================================================================"
echo " SETUP STAGING SELESAI!"
echo "======================================================================"
echo " URL Staging : ${APP_URL}/login"
echo " Lokasi App  : ${APP_DIR}"
echo " DB Staging  : ${DB_NAME} (user: ${DB_USER}, kredensial tersimpan di ${APP_DIR}/.env)"
echo ""
echo " Langkah WAJIB berikutnya:"
echo "   1. Buat akun Super Admin pertama:"
echo "      sudo -u www-data php ${APP_DIR}/bin/console admin:create"
echo "   2. Jalankan pemeriksaan pasca-deploy:"
echo "      sudo bash ${SCRIPT_DIR}/verify-deploy.sh ${APP_URL}"
echo "   3. Saat siap naik ke HTTPS Production (setelah DNS domain mengarah ke server):"
echo "      sudo bash ${SCRIPT_DIR}/enable-https.sh fair.eng.ui.ac.id admin@eng.ui.ac.id"
echo "======================================================================"
