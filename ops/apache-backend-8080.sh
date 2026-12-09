#!/bin/bash
# ---------------------------------------------------------------------------
# GTFT HSE-COD - Apache backend on :8080 for the separate nginx machine.
#
#   sudo bash /home/naami/hse-cod/ops/apache-backend-8080.sh <NGINX-IP>
#
# Creates /etc/apache2/sites-available/hse-cod-8080.conf, enables it and
# verifies it locally. The SSO block is NOT duplicated here: it lives in
# /etc/apache2/conf-available/hse-cod-sso.conf and applies to every vhost.
#
# The current :443 vhost keeps running until the nginx cutover: this script
# adds a second door, it does not close the first one.
# ---------------------------------------------------------------------------
set -uo pipefail

if [ "$(id -u)" -ne 0 ]; then
    echo "ERROR: must run as root:  sudo bash $0 <NGINX-IP>"
    exit 1
fi

NGINX_IP="${1:-}"
if ! printf '%s' "$NGINX_IP" | grep -Eq '^([0-9]{1,3}\.){3}[0-9]{1,3}$'; then
    echo "usage: sudo bash $0 <NGINX-IP>      e.g. 10.100.0.40"
    exit 1
fi

SITE=/etc/apache2/sites-available/hse-cod-8080.conf
STAMP=$(date +%Y%m%d%H%M%S)
step() { echo; echo "=== $* ==="; }

step "1. mod_remoteip (real client IP from nginx)"
a2enmod remoteip >/dev/null 2>&1 && echo "remoteip      : enabled" || echo "remoteip      : FAILED to enable"

step "2. write the backend vhost"
[ -f "$SITE" ] && cp -a "$SITE" "$SITE.bak.$STAMP" && echo "backup        : $SITE.bak.$STAMP"

cat > "$SITE" <<EOF
# GTFT HSE-COD - HTTP backend for the nginx TLS terminator.
# Managed by ops/apache-backend-8080.sh - nginx peer: $NGINX_IP
Listen 8080

<VirtualHost *:8080>
    ServerName hse-cod.gtft.dz
    DocumentRoot /home/naami/hse-cod/public

    # nginx overwrites X-Real-IP with the client address, so it cannot be
    # spoofed. Apache then sees the real client in REMOTE_ADDR, which is what
    # Laravel logs and throttles on - no trustProxies change needed.
    RemoteIPHeader X-Real-IP
    RemoteIPTrustedProxy $NGINX_IP

    <Directory /home/naami/hse-cod/public>
        Options -Indexes +FollowSymLinks
        AllowOverride All
        DirectoryIndex index.php
        # Only the TLS terminator may reach this plain-HTTP port.
        Require ip 127.0.0.1 $NGINX_IP
    </Directory>

    <Directory /home/naami/hse-cod>
        Require all denied
    </Directory>

    ErrorLog \${APACHE_LOG_DIR}/hse-cod-8080-error.log
    CustomLog \${APACHE_LOG_DIR}/hse-cod-8080-access.log combined
</VirtualHost>
EOF
echo "vhost         : $SITE"

step "3. enable, test, reload"
a2ensite hse-cod-8080 >/dev/null 2>&1
if apache2ctl -t; then
    systemctl reload apache2 || { echo "reload FAILED"; exit 1; }
else
    echo "config test FAILED - disabling the new site"
    a2dissite hse-cod-8080 >/dev/null 2>&1
    [ -f "$SITE.bak.$STAMP" ] && mv "$SITE.bak.$STAMP" "$SITE" || rm -f "$SITE"
    exit 1
fi
sleep 1

step "4. evidence"
echo "apache        : $(systemctl is-active apache2)"
echo "127.0.0.1:8080/login  -> $(curl -sS -o /dev/null -w '%{http_code}' -H 'Host: hse-cod.gtft.dz' http://127.0.0.1:8080/login)"
echo "127.0.0.1:8080/       -> $(curl -sS -o /dev/null -w '%{http_code}' -H 'Host: hse-cod.gtft.dz' http://127.0.0.1:8080/)"
echo "127.0.0.1:8080/auth/sso -> $(curl -sS -o /dev/null -w '%{http_code}' -H 'Host: hse-cod.gtft.dz' http://127.0.0.1:8080/auth/sso)  (401 expected)"
echo "https 443 (unchanged)  -> $(curl -k -sS -o /dev/null -w '%{http_code}' https://hse-cod.gtft.dz/login)"

echo
echo "REMINDER: the :8080 port must be reachable ONLY from $NGINX_IP."
echo "          If ufw is active:  ufw allow from $NGINX_IP to any port 8080 proto tcp"
echo
echo "RESULT: Apache now serves hse-cod.gtft.dz on :8080 for $NGINX_IP."
