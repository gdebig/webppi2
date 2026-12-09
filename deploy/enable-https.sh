#!/usr/bin/env bash
# ==============================================================================
# FAIR2 — Web PPI FT UI | Transisi Staging HTTP -> Production HTTPS (HTTP/2)
#
# Cara pakai setelah DNS domain menunjuk ke IP server:
#   sudo bash deploy/enable-https.sh fair.eng.ui.ac.id admin@eng.ui.ac.id
# ==============================================================================
set -euo pipefail

if [[ "${EUID}" -ne 0 ]]; then
    echo "[ERROR] Jalankan sebagai root (sudo)." >&2
    exit 1
fi

DOMAIN="${1:-}"
EMAIL="${2:-}"
APP_DIR="${3:-/var/www/fair2}"
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

if [[ -z "${DOMAIN}" || -z "${EMAIL}" ]]; then
    echo "Penggunaan: sudo bash $0 <domain-produksi> <email-certbot> [app-dir]" >&2
    echo "Contoh    : sudo bash $0 fair.eng.ui.ac.id admin@eng.ui.ac.id" >&2
    exit 1
fi

if [[ ! -f "${APP_DIR}/.env" ]]; then
    echo "[ERROR] ${APP_DIR}/.env tidak ditemukan. Jalankan setup-server.sh lebih dulu." >&2
    exit 1
fi

PHP_VER="$(php -r 'echo PHP_MAJOR_VERSION . "." . PHP_MINOR_VERSION;')"
echo "[1/5] Memasang Certbot & menerbitkan sertifikat TLS Let's Encrypt untuk ${DOMAIN}..."
export DEBIAN_FRONTEND=noninteractive
apt-get update -y
apt-get install -y --no-install-recommends certbot python3-certbot-apache

certbot certonly --webroot \
    -w "${APP_DIR}/public" \
    -d "${DOMAIN}" \
    --email "${EMAIL}" \
    --agree-tos \
    --non-interactive

echo "[2/5] Memasang VirtualHost Production HTTPS + HTTP/2..."
sed \
    -e "s|__SERVER_NAME__|${DOMAIN}|g" \
    -e "s|__APP_DIR__|${APP_DIR}|g" \
    -e "s|__PHP_VER__|${PHP_VER}|g" \
    "${SCRIPT_DIR}/apache/fair2-production.conf" > /etc/apache2/sites-available/fair2.conf

apache2ctl configtest

echo "[3/5] Memperbarui .env ke mode production + cookie __Host-webppi (Secure)..."
sed -i \
    -e 's|^APP_NAME=.*|APP_NAME="FAIR2 — Web PPI FT UI"|' \
    -e 's|^APP_ENV=.*|APP_ENV=production|' \
    -e 's|^APP_DEBUG=.*|APP_DEBUG=false|' \
    -e "s|^APP_URL=.*|APP_URL=https://${DOMAIN}|" \
    -e 's|^SESSION_COOKIE_NAME=.*|SESSION_COOKIE_NAME=__Host-webppi|' \
    -e 's|^SESSION_SECURE=.*|SESSION_SECURE=true|' \
    -e 's|^HIBP_CHECK_ENABLED=.*|HIBP_CHECK_ENABLED=true|' \
    -e "s|^SSO_SERVICE_URL=.*|SSO_SERVICE_URL=https://${DOMAIN}/sso/callback|" \
    "${APP_DIR}/.env"

echo "[4/5] Memuat ulang Apache, PHP-FPM, & Supervisor worker..."
systemctl reload apache2
systemctl reload "php${PHP_VER}-fpm"
supervisorctl restart fair2-worker

echo "[5/5] Verifikasi HTTPS & auto-renew Certbot..."
certbot renew --dry-run
bash "${SCRIPT_DIR}/verify-deploy.sh" "https://${DOMAIN}"

echo ""
echo "[OK] HTTPS Production aktif di https://${DOMAIN}/login"
echo "     Jangan lupa mengatur SMTP TLS (MAIL_DRIVER=smtp) di ${APP_DIR}/.env!"
