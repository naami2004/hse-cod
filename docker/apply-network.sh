#!/bin/bash
# Apply storage/app/setup/network.json to the Apache configuration.
# Idempotent; on any failure the previous configuration is restored.
# network.json: {"mode":"http|https","redirect_http":bool,"app_fqdn":"..."}
set -u

APP_ROOT="${APP_ROOT:-/var/www/html}"
NETWORK_JSON="${APP_ROOT}/storage/app/setup/network.json"
export NETWORK_JSON
TLS_DIR="${APP_ROOT}/storage/app/setup/tls"
PORTS_CONF="/etc/apache2/ports.conf"
VHOST_CONF="/etc/apache2/sites-available/000-default.conf"

MODE="http"
REDIRECT_HTTP="0"
APP_FQDN="localhost"

if [ -s "${NETWORK_JSON}" ]; then
    eval "$(php -r '
        $raw = @file_get_contents(getenv("NETWORK_JSON"));
        $data = json_decode((string) $raw, true);
        if (!is_array($data)) { exit(0); }
        $mode = (($data["mode"] ?? "http") === "https") ? "https" : "http";
        $redirect = !empty($data["redirect_http"]) ? "1" : "0";
        $fqdn = preg_replace("/[^A-Za-z0-9.\-]/", "", (string) ($data["app_fqdn"] ?? ""));
        $fqdn = trim((string) $fqdn, ".-");
        if ($fqdn === "") { $fqdn = "localhost"; }
        printf("MODE=%s\nREDIRECT_HTTP=%s\nAPP_FQDN=%s\n", $mode, $redirect, $fqdn);
    ')"
fi

if [ "${MODE}" = "https" ] && { [ ! -s "${TLS_DIR}/cert.pem" ] || [ ! -s "${TLS_DIR}/key.pem" ]; }; then
    echo "[apply-network] HTTPS requested but TLS material is missing; keeping current configuration." >&2
    exit 1
fi

# Backups so a failed configtest restores the previous state.
BACKUP_DIR="$(mktemp -d)"
cp "${PORTS_CONF}" "${BACKUP_DIR}/ports.conf" 2>/dev/null || true
cp "${VHOST_CONF}" "${BACKUP_DIR}/000-default.conf" 2>/dev/null || true

write_http_vhost() {
    cat > "${VHOST_CONF}" <<EOF
<VirtualHost *:80>
    ServerName ${APP_FQDN}
    DocumentRoot /var/www/html/public

    <Directory /var/www/html/public>
        Options -Indexes
        AllowOverride None
        Require all granted
    </Directory>

    FallbackResource /index.php

    ErrorLog /proc/self/fd/2
    CustomLog /proc/self/fd/1 combined
</VirtualHost>
EOF
}

write_https_vhost() {
    cat > "${VHOST_CONF}" <<EOF
<VirtualHost *:443>
    ServerName ${APP_FQDN}
    DocumentRoot /var/www/html/public

    SSLEngine on
    SSLCertificateFile ${TLS_DIR}/cert.pem
    SSLCertificateKeyFile ${TLS_DIR}/key.pem

    <Directory /var/www/html/public>
        Options -Indexes
        AllowOverride None
        Require all granted
    </Directory>

    FallbackResource /index.php

    ErrorLog /proc/self/fd/2
    CustomLog /proc/self/fd/1 combined
</VirtualHost>
EOF

    if [ "${REDIRECT_HTTP}" = "1" ]; then
        # mod_rewrite (not Redirect): %{HTTP_HOST} must expand, and the
        # original host port (e.g. 8080) must be replaced by the mapped
        # HTTPS host port (HOST_HTTPS_PORT, default 8443 in compose).
        HTTPS_PORT="${HOST_HTTPS_PORT:-8443}"
        case "${HTTPS_PORT}" in
            ''|*[!0-9]*) HTTPS_PORT="8443" ;;
        esac
        if [ "${HTTPS_PORT}" = "443" ]; then
            PORT_SUFFIX=""
        else
            PORT_SUFFIX=":${HTTPS_PORT}"
        fi
        cat >> "${VHOST_CONF}" <<EOF

<VirtualHost *:80>
    ServerName ${APP_FQDN}
    RewriteEngine On
    RewriteCond %{HTTP_HOST} ^([^:]+)(:[0-9]+)?$
    RewriteRule ^/(.*)\$ https://%1${PORT_SUFFIX}/\$1 [R=301,L]
    ErrorLog /proc/self/fd/2
    CustomLog /proc/self/fd/1 combined
</VirtualHost>
EOF
    fi
}

printf 'Listen 80\n' > "${PORTS_CONF}"
if [ "${MODE}" = "https" ]; then
    printf 'Listen 443\n' >> "${PORTS_CONF}"
    write_https_vhost
else
    write_http_vhost
fi

if ! apachectl configtest >/dev/null 2>&1; then
    echo "[apply-network] apachectl configtest failed; restoring previous configuration." >&2
    [ -f "${BACKUP_DIR}/ports.conf" ] && cp "${BACKUP_DIR}/ports.conf" "${PORTS_CONF}"
    [ -f "${BACKUP_DIR}/000-default.conf" ] && cp "${BACKUP_DIR}/000-default.conf" "${VHOST_CONF}"
    rm -rf "${BACKUP_DIR}"
    exit 1
fi

rm -rf "${BACKUP_DIR}"
echo "[apply-network] Applied network mode=${MODE} redirect_http=${REDIRECT_HTTP} app_fqdn=${APP_FQDN}"
