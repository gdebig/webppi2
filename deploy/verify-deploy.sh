#!/usr/bin/env bash
# ==============================================================================
# FAIR2 — Web PPI FT UI | Verifikasi Pasca-Deploy (Staging & Production)
# Cara pakai:
#   sudo bash deploy/verify-deploy.sh http://<IP-SERVER>
#   sudo bash deploy/verify-deploy.sh https://fair.eng.ui.ac.id
# ==============================================================================
set -euo pipefail

BASE_URL="${1:-http://127.0.0.1}"
BASE_URL="${BASE_URL%/}"
APP_DIR="${2:-/var/www/fair2}"
FAIL=0

pass() { echo "  [PASS] $1"; }
fail() { echo "  [FAIL] $1"; FAIL=$((FAIL + 1)); }

echo "======================================================================"
echo " FAIR2 — Verifikasi Server Deployment (${BASE_URL})"
echo "======================================================================"

echo "1. Runtime PHP & Ekstensi Wajib:"
PHP_VER="$(php -r 'echo PHP_VERSION;')"
echo "  PHP CLI: ${PHP_VER}"
for ext in pdo_mysql mbstring intl fileinfo sodium curl zip gd json openssl dom "Zend OPcache"; do
    if php -m | grep -iq "^${ext}$"; then
        pass "Ekstensi ${ext} aktif"
    else
        fail "Ekstensi ${ext} TIDAK aktif"
    fi
done

echo "2. Layanan Sistem:"
PHP_SHORT="$(php -r 'echo PHP_MAJOR_VERSION . "." . PHP_MINOR_VERSION;')"
for svc in apache2 "php${PHP_SHORT}-fpm" mysql supervisor cron; do
    if systemctl is-active --quiet "${svc}"; then
        pass "Service ${svc} berjalan"
    else
        fail "Service ${svc} TIDAK berjalan"
    fi
done
if supervisorctl status fair2-worker 2>/dev/null | grep -q RUNNING; then
    pass "Supervisor fair2-worker RUNNING"
else
    fail "Supervisor fair2-worker tidak RUNNING"
fi

echo "3. Modul Apache 2.4:"
APACHE_MODS="$(apache2ctl -M 2>/dev/null || true)"
for mod in mpm_event rewrite headers deflate expires proxy_fcgi; do
    if echo "${APACHE_MODS}" | grep -q "${mod}_module"; then
        pass "Modul Apache ${mod} aktif"
    else
        fail "Modul Apache ${mod} TIDAK aktif"
    fi
done

echo "4. Izin Berkas & Keamanan Storage:"
if [[ -f "${APP_DIR}/.env" ]]; then
    ENV_PERM="$(stat -c '%a' "${APP_DIR}/.env")"
    [[ "${ENV_PERM}" == "640" || "${ENV_PERM}" == "600" ]] \
        && pass ".env permission ${ENV_PERM}" \
        || fail ".env permission terlalu longgar (${ENV_PERM}, wajib 640/600)"
else
    fail "${APP_DIR}/.env tidak ditemukan"
fi
if [[ -f "${APP_DIR}/storage/.htaccess" && -f "${APP_DIR}/storage/private/.htaccess" ]]; then
    pass "storage/.htaccess dan storage/private/.htaccess tersedia"
else
    fail "File .htaccess pengaman storage hilang (jalankan: php bin/console storage:secure)"
fi

echo "5. Uji Endpoint HTTP & Header Keamanan:"
LOGIN_HEADERS="$(curl -skSI -H 'Accept-Encoding: gzip' "${BASE_URL}/login" || true)"
LOGIN_CODE="$(echo "${LOGIN_HEADERS}" | awk 'NR==1{print $2}')"
[[ "${LOGIN_CODE}" == "200" ]] \
    && pass "GET /login -> HTTP ${LOGIN_CODE}" \
    || fail "GET /login -> HTTP ${LOGIN_CODE:-GAGAL}"

for hdr in "Content-Security-Policy" "X-Frame-Options" "X-Content-Type-Options"; do
    if echo "${LOGIN_HEADERS}" | grep -iq "^${hdr}:"; then
        pass "Header ${hdr} ada"
    else
        fail "Header ${hdr} TIDAK ada"
    fi
done

if echo "${LOGIN_HEADERS}" | grep -iq "^Content-Encoding:.*gzip"; then
    pass "Kompresi Gzip aktif"
else
    echo "  [INFO] Content-Encoding: gzip tidak terlihat di HEAD /login (cek pada respons GET aset CSS/JS)"
fi

CAPTCHA_CODE="$(curl -skSo /dev/null -w '%{http_code}' "${BASE_URL}/captcha" || echo 000)"
[[ "${CAPTCHA_CODE}" == "200" ]] \
    && pass "GET /captcha (GD lokal) -> HTTP 200" \
    || fail "GET /captcha -> HTTP ${CAPTCHA_CODE}"

echo "6. Uji Blokir Berkas Sensitif (wajib 403 atau 404):"
for secret_path in "/.env" "/composer.json" "/storage/.htaccess" "/src/bootstrap.php"; do
    CODE="$(curl -skSo /dev/null -w '%{http_code}' "${BASE_URL}${secret_path}" || echo 000)"
    if [[ "${CODE}" == "403" || "${CODE}" == "404" ]]; then
        pass "GET ${secret_path} diblokir (HTTP ${CODE})"
    else
        fail "BAHAYA! GET ${secret_path} mengembalikan HTTP ${CODE}"
    fi
done

echo "======================================================================"
if [[ "${FAIL}" -eq 0 ]]; then
    echo " HASIL: SEMUA PEMERIKSAAN LULUS (0 kegagalan)"
    exit 0
else
    echo " HASIL: DITEMUKAN ${FAIL} KEGAGALAN — periksa baris [FAIL] di atas"
    exit 1
fi
