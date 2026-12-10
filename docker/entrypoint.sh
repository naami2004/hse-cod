#!/bin/bash
set -e

# HSE-COD portable image entrypoint (Phase 1).
# - With arguments: skip setup and exec them (validation / worker overrides).
# - Without arguments: prepare storage, resolve SETUP_TOKEN, wait for the
#   database, optionally migrate, then run Apache in the foreground.

# --- Environment defaults + APP_KEY translation (Phase 4) -------------------
# Applied BEFORE the argument passthrough so the worker service and one-off
# CLI commands (artisan, tinker...) benefit too. Explicit values from
# compose `environment:` / `env_file` / `docker run` always win.
: "${DB_CONNECTION:=mysql}";           export DB_CONNECTION
: "${CACHE_STORE:=database}";          export CACHE_STORE
: "${SESSION_DRIVER:=file}";           export SESSION_DRIVER
: "${QUEUE_CONNECTION:=database}";     export QUEUE_CONNECTION

# APP_SECRET_KEY alternative: accepted shapes are `base64:...`, 64-char hex,
# 44-char base64 (raw 32-byte key), or any other raw value passed through.
if [ -z "${APP_KEY:-}" ] && [ -n "${APP_SECRET_KEY:-}" ]; then
    case "${APP_SECRET_KEY}" in
        base64:*)
            APP_KEY="${APP_SECRET_KEY}" ;;
        *)
            if [ "${#APP_SECRET_KEY}" -eq 64 ]; then
                case "${APP_SECRET_KEY}" in
                    *[!0-9a-fA-F]*) APP_KEY="${APP_SECRET_KEY}" ;;
                    *) APP_KEY="base64:$(php -r 'echo base64_encode(hex2bin($argv[1]));' "${APP_SECRET_KEY}")" ;;
                esac
            elif [ "${#APP_SECRET_KEY}" -eq 44 ]; then
                APP_KEY="base64:${APP_SECRET_KEY}"
            else
                APP_KEY="${APP_SECRET_KEY}"
            fi ;;
    esac
    export APP_KEY
    echo "[entrypoint] APP_KEY derived from APP_SECRET_KEY."
fi

# APP_KEY auto-generation: a fresh deployment whose .env left both APP_KEY
# and APP_SECRET_KEY empty would otherwise fail every request with
# "No application encryption key has been specified". Generate once and
# persist in the app_storage volume so sessions/encrypted settings survive
# container recreation.
#
# First-run secrets live in ONE file, storage/app/app_key.txt, as
# KEY=value lines:
#   APP_KEY=base64:...
#   SETUP_TOKEN=<hex>
# Legacy deployments have setup_token.txt (token only) and/or a raw
# single-value app_key.txt (key only); both are migrated transparently.
APP_KEY_FILE="/var/www/html/storage/app/app_key.txt"
SETUP_TOKEN_FILE="/var/www/html/storage/app/setup_token.txt"

# Serialize first-boot secret generation between the app and worker
# containers starting at the same time (compose starts them in parallel).
mkdir -p "$(dirname "${APP_KEY_FILE}")"
exec 9>"$(dirname "${APP_KEY_FILE}")/.first-run-secrets.lock"
flock 9 2>/dev/null || true

read_persisted_secret() {
    # $1 = KEY. Prints the persisted value or nothing.
    if [ -f "${APP_KEY_FILE}" ]; then
        value="$(grep "^$1=" "${APP_KEY_FILE}" 2>/dev/null | head -1 | cut -d= -f2-)"
        if [ -n "${value}" ]; then printf '%s' "${value}"; return 0; fi
        if [ "$1" = "APP_KEY" ]; then
            first="$(head -1 "${APP_KEY_FILE}" 2>/dev/null)"
            case "${first}" in base64:*) printf '%s' "${first}" ;;
            esac
        fi
    fi
}

persist_first_run_secrets() {
    tmp_file="$(mktemp)"
    [ -n "${APP_KEY:-}" ] && printf 'APP_KEY=%s\n' "${APP_KEY}" >> "${tmp_file}"
    [ -n "${SETUP_TOKEN:-}" ] && printf 'SETUP_TOKEN=%s\n' "${SETUP_TOKEN}" >> "${tmp_file}"
    if [ -s "${tmp_file}" ]; then
        mkdir -p "$(dirname "${APP_KEY_FILE}")"
        chmod 600 "${tmp_file}" || true
        mv "${tmp_file}" "${APP_KEY_FILE}"
        chown www-data:www-data "${APP_KEY_FILE}" || true
    else
        rm -f "${tmp_file}"
    fi
}

SECRETS_PERSIST_NEEDED=0
if [ -z "${APP_KEY:-}" ]; then
    persisted_key="$(read_persisted_secret APP_KEY)"
    if [ -n "${persisted_key}" ]; then
        APP_KEY="${persisted_key}"
        export APP_KEY
        SECRETS_PERSIST_NEEDED=1
        echo "[entrypoint] Reusing persisted APP_KEY from ${APP_KEY_FILE}"
    else
        APP_KEY="base64:$(php -r 'echo base64_encode(random_bytes(32));')"
        export APP_KEY
        SECRETS_PERSIST_NEEDED=1
        echo "[entrypoint] Generated APP_KEY and persisted it to ${APP_KEY_FILE}"
    fi
fi

# SETUP_TOKEN auto-generation (same persistence file): only used to gate
# the first-run wizard; a token supplied via .env always wins.
if [ -z "${SETUP_TOKEN:-}" ]; then
    if [ -s "${SETUP_TOKEN_FILE}" ]; then
        SETUP_TOKEN="$(cat "${SETUP_TOKEN_FILE}")"
        export SETUP_TOKEN
        SECRETS_PERSIST_NEEDED=1
        echo "[entrypoint] Reusing persisted SETUP_TOKEN from ${SETUP_TOKEN_FILE}"
    else
        SETUP_TOKEN="$(read_persisted_secret SETUP_TOKEN)"
        if [ -n "${SETUP_TOKEN}" ]; then
            export SETUP_TOKEN
            SECRETS_PERSIST_NEEDED=1
            echo "[entrypoint] Reusing persisted SETUP_TOKEN from ${APP_KEY_FILE}"
        else
            SETUP_TOKEN="$(openssl rand -hex 16)"
            export SETUP_TOKEN
            SECRETS_PERSIST_NEEDED=1
            echo "SETUP_TOKEN=${SETUP_TOKEN}"
            echo "[entrypoint] Generated SETUP_TOKEN and persisted it to ${APP_KEY_FILE} (value printed once above)"
        fi
    fi
fi

if [ "${SECRETS_PERSIST_NEEDED}" = "1" ]; then
    persist_first_run_secrets
    # Mirror the token to its legacy file so older images/tools still find it.
    if [ -n "${SETUP_TOKEN:-}" ]; then
        mkdir -p "$(dirname "${SETUP_TOKEN_FILE}")"
        printf '%s\n' "${SETUP_TOKEN}" > "${SETUP_TOKEN_FILE}" || true
        chmod 600 "${SETUP_TOKEN_FILE}" || true
        chown www-data:www-data "${SETUP_TOKEN_FILE}" || true
    fi
fi
exec 9>&- 2>/dev/null || true

# Argument passthrough (validation / overrides): any explicit command other
# than the default server command skips setup and is exec'd directly.
if [ $# -gt 0 ] && [ "$1" != "apache2-foreground" ]; then
    exec "$@"
fi

if [ -n "${TZ:-}" ]; then
    echo "[entrypoint] TZ=${TZ} (application timezone comes from APP_TIMEZONE in Laravel config)"
else
    echo "[entrypoint] TZ unset; container default applies (application timezone comes from APP_TIMEZONE)"
fi

# Apache ServerName from APP_FQDN (default localhost already in the vhost).
if [ -n "${APP_FQDN:-}" ]; then
    sed -i "s/^ServerName .*/ServerName ${APP_FQDN}/" /etc/apache2/sites-available/000-default.conf
    echo "[entrypoint] ServerName set from APP_FQDN=${APP_FQDN}"
fi

APP_ROOT=/var/www/html
cd "${APP_ROOT}"

# --- Storage skeleton (the app_storage volume may be empty on first run) ---
# Kerberos keytab volume is mounted OUTSIDE storage (nested volume mounts
# race during copy-up); link it into the conventional storage path.
mkdir -p /var/www/html/kerberos-data storage/app
if [ ! -e storage/app/kerberos ] && [ ! -L storage/app/kerberos ]; then
    ln -s /var/www/html/kerberos-data storage/app/kerberos
fi
chown www-data:www-data /var/www/html/kerberos-data 2>/dev/null || true
mkdir -p \
    storage/app/private/cods \
    storage/app/public \
    storage/app/setup/tls \
    storage/app/ldap \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    bootstrap/cache
touch storage/logs/laravel.log
chown -R www-data:www-data storage bootstrap/cache || true
chmod -R u+rwX,go+rX storage bootstrap/cache || true
# The wizard (www-data) writes TLS material and the network state here.
chown www-data:www-data storage/app/setup storage/app/setup/tls storage/app/ldap 2>/dev/null || true
chmod 750 storage/app/setup storage/app/setup/tls storage/app/ldap 2>/dev/null || true

# --- SETUP_TOKEN (Phase 3 wizard will consume it) ---------------------------
TOKEN_FILE="${APP_ROOT}/storage/app/setup_token.txt"
if [ -z "${SETUP_TOKEN:-}" ]; then
    if [ -s "${TOKEN_FILE}" ]; then
        SETUP_TOKEN="$(cat "${TOKEN_FILE}")"
        export SETUP_TOKEN
        echo "[entrypoint] Reusing persisted SETUP_TOKEN from ${TOKEN_FILE}"
    else
        SETUP_TOKEN="$(openssl rand -hex 16)"
        export SETUP_TOKEN
        printf '%s\n' "${SETUP_TOKEN}" > "${TOKEN_FILE}"
        chmod 600 "${TOKEN_FILE}" || true
        chown www-data:www-data "${TOKEN_FILE}" || true
        echo "SETUP_TOKEN=${SETUP_TOKEN}"
        echo "[entrypoint] Generated SETUP_TOKEN and persisted it to ${TOKEN_FILE} (value printed once above)"
    fi
fi

# --- Database wait + migrations ----------------------------------------------
if [ -z "${DB_HOST:-}" ]; then
    echo "[entrypoint] WARNING: DB_HOST is unset; skipping database wait and migrations. Apache will start without a database connection."
else
    echo "[entrypoint] Waiting for database ${DB_HOST}:${DB_PORT:-3306}/${DB_DATABASE:-} ..."
    DB_READY=0
    for attempt in $(seq 1 30); do
        if php -r '
            $h = getenv("DB_HOST"); $p = getenv("DB_PORT") ?: "3306";
            $d = getenv("DB_DATABASE") ?: ""; $u = getenv("DB_USERNAME") ?: "";
            $pw = getenv("DB_PASSWORD") ?: "";
            try {
                new PDO("mysql:host=$h;port=$p;dbname=$d", $u, $pw, array(PDO::ATTR_TIMEOUT => 3));
                exit(0);
            } catch (Exception $e) { fwrite(STDERR, $e->getMessage()); exit(1); }
        ' 2>/dev/null; then
            DB_READY=1
            echo "[entrypoint] Database reachable (attempt ${attempt})."
            break
        fi
        sleep 2
    done
    if [ "${DB_READY}" != "1" ]; then
        echo "[entrypoint] ERROR: database unreachable after ~60s; exiting." >&2
        exit 1
    fi

    if [ "${RUN_MIGRATIONS:-true}" != "false" ]; then
        echo "[entrypoint] Running migrations (RUN_MIGRATIONS=${RUN_MIGRATIONS:-true}) ..."
        php artisan migrate --force

        # First boot only: seed reference data (statuses, types, sites,
        # departments, locations, default settings, example AD groups).
        # Seeders are updateOrCreate-based, so running them on every boot
        # would overwrite admin/wizard customizations — hence the empty check.
        STATUS_COUNT=$(php -r '
            $h = getenv("DB_HOST"); $p = getenv("DB_PORT") ?: "3306";
            $d = getenv("DB_DATABASE") ?: ""; $u = getenv("DB_USERNAME") ?: "";
            $pw = getenv("DB_PASSWORD") ?: "";
            try {
                $pdo = new PDO("mysql:host=$h;port=$p;dbname=$d", $u, $pw, array(PDO::ATTR_TIMEOUT => 3));
                echo (int) $pdo->query("SELECT COUNT(*) FROM cod_statuses")->fetchColumn();
            } catch (Exception $e) { echo "1"; }
        ' 2>/dev/null || echo "1")
        if [ "${STATUS_COUNT}" = "0" ]; then
            echo "[entrypoint] Empty reference data detected; seeding defaults ..."
            php artisan db:seed --force
        fi
    else
        echo "[entrypoint] RUN_MIGRATIONS=false; skipping migrations."
    fi
fi

# --- First-run setup banner ---------------------------------------------------
# Until setup_completed=1 in app_settings, print a clearly visible pointer
# to the wizard in the startup logs (docker logs / docker compose logs).
SETUP_DONE=$(php -r '
    $h = getenv("DB_HOST"); $p = getenv("DB_PORT") ?: "3306";
    $d = getenv("DB_DATABASE") ?: ""; $u = getenv("DB_USERNAME") ?: "";
    $pw = getenv("DB_PASSWORD") ?: "";
    if ($h === false || $h === "") { exit(0); }
    try {
        $pdo = new PDO("mysql:host=$h;port=$p;dbname=$d", $u, $pw, array(PDO::ATTR_TIMEOUT => 3));
        $stmt = $pdo->prepare("SELECT `value` FROM app_settings WHERE `key` = ? LIMIT 1");
        $stmt->execute(["setup_completed"]);
        echo (string) ($stmt->fetchColumn() ?: "");
    } catch (Exception $e) { echo ""; }
' 2>/dev/null || true)
if [ "${SETUP_DONE}" != "1" ]; then
    # Public base URL as users reach this server: explicit PUBLIC_BASE_URL
    # wins, then a non-localhost APP_URL / APP_FQDN, then localhost fallback
    # (same-machine access). Host-port part comes from HOST_HTTP_PORT.
    SETUP_BASE="${PUBLIC_BASE_URL:-}"
    if [ -z "${SETUP_BASE}" ]; then
        case "${APP_URL:-}" in
            ""|"http://localhost"*|"https://localhost"*|"http://127.0.0.1"*|"https://127.0.0.1"*) ;;
            *) SETUP_BASE="${APP_URL}" ;;
        esac
    fi
    if [ -z "${SETUP_BASE}" ] && [ -n "${APP_FQDN:-}" ] && [ "${APP_FQDN}" != "localhost" ]; then
        SETUP_BASE="http://${APP_FQDN}:${HOST_HTTP_PORT:-8080}"
    fi
    if [ -z "${SETUP_BASE}" ]; then
        SETUP_BASE="http://localhost:${HOST_HTTP_PORT:-8080}"
    fi
    SETUP_URL="${SETUP_BASE%/}/setup"
    printf '\n'
    printf '\033[1;36m================================================================\033[0m\n'
    printf '\033[1;36m==\033[0m  \033[1;33mHSE-COD FIRST-RUN SETUP REQUIRED\033[0m\n'
    printf '\033[1;36m==\033[0m  Open the setup wizard (no token to enter):\n'
    printf '\033[1;36m==\033[0m  \033[1;33m%s\033[0m\n' "${SETUP_URL}"
    printf '\033[1;36m================================================================\033[0m\n'
    printf '\n'
fi

# --- Network state (setup wizard, Phase 3) -----------------------------------
# Apply the wizard's network.json (HTTP/HTTPS) before Apache starts, then
# watch it: every change is re-applied and Apache gracefully restarts.
if [ -s "${APP_ROOT}/storage/app/setup/network.json" ]; then
    /usr/local/bin/hse-apply-network.sh || echo "[entrypoint] WARNING: initial network apply failed; keeping packaged Apache configuration."
fi

(
    last_hash=""
    while true; do
        if [ -s "${APP_ROOT}/storage/app/setup/network.json" ]; then
            current_hash="$(sha256sum "${APP_ROOT}/storage/app/setup/network.json" 2>/dev/null | cut -d' ' -f1)"
            # NOTE: do NOT require last_hash to be non-empty here. The file is
            # created mid-run by the setup wizard (complete step); requiring a
            # prior sighting would silently record-then-ignore that first
            # creation and HTTPS would only activate on the next restart.
            # Applying on first sighting is idempotent (already applied at
            # boot above when the file pre-existed).
            if [ -n "${current_hash}" ] && [ "${current_hash}" != "${last_hash}" ]; then
                echo "[entrypoint] network.json changed; applying and gracefully restarting Apache."
                if /usr/local/bin/hse-apply-network.sh; then
                    apachectl graceful || echo "[entrypoint] WARNING: apachectl graceful failed."
                else
                    echo "[entrypoint] WARNING: network apply failed; keeping current Apache configuration."
                fi
            fi
            [ -n "${current_hash}" ] && last_hash="${current_hash}"
        fi
        sleep 2
    done
) &

exec docker-php-entrypoint apache2-foreground
