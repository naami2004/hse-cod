# HSE-COD

Docker: https://hub.docker.com/r/naami2000/fossnaami

> **Health, Safety & Environment — Observation Cards (COD)**

A Laravel-based platform for managing workplace safety observations, with a
structured workflow, department collaboration, and a laureates recognition
program. This repository ships as a **portable Docker stack** (application +
queue worker + MariaDB): no host PHP installation is required.

## Quick start
cp .env.example .env   # fill DB_PASSWORD / DB_ROOT_PASSWORD
docker compose up -d   # pulls naami2000/fossnaami:v1.0.5 + mariadb automatically
open http://IP-ADDRESS:8080 — the first-run banner in the app logs shows the exact setup URL

## Overview

HSE-COD is a web application designed to:

- Record and track health, safety, and environmental observations (CODs)
- Enforce a structured workflow from creation to closure
- Enable department-level collaboration via secure, time-limited links
- Recognize outstanding contributions through a laureates election system

## Features

- **Trilingual UI**: French, English, and Arabic (RTL support)
- **Role-based access**: Guest (anonymous reporting), plain user, inspector, and administrator roles
- **Workflow management**: Created → Launched → In Progress → Assigned/Closed/Cancelled
- **Anonymous reporting**: CAPTCHA-protected form for anonymous submissions
- **Department links**: Secure, expiring links to let departments submit preventive actions
- **Signature & audit**: Closure signatures with integrity hash; full audit log
- **Dashboard**: Real-time KPIs and advancement metrics per site and department
- **Export**: PDF (Arabic-capable) and Word formats for observation cards
- **Laureates program**: Admin-managed recognition program with ranked winners
- **Career accounts**: local inspectors managed by administrators, plus an
  optional Active Directory (LDAP bind) login configured in the setup wizard
- **Internal attachments** (v1.0.5): inspectors and administrators can attach
  internal files to a COD (details below)
- **Syslog forwarding** (v1.0.5): optional auth-event forwarding to Graylog
  (details below)

## Application notes (v1.0.5)

**Internal attachments.** HSE inspectors and administrators can add, download
and delete internal files on any COD, at any status. Allowed types:
`pdf`, `docx`, `xlsx`, `png`, `jpg`, `jpeg` (extension and detected MIME must
agree; double extensions are rejected). There is no application size cap -
the container/host PHP `upload_max_filesize` / `post_max_size` are the only
ceilings. Files live on the private disk, are never included in search or
exports, and every add/delete is audited. On the COD page each file shows as
`Filename -> date - Uploader`, and the filename itself is a download link.
Plain users and guests never see this section.

**Syslog forwarding (optional, off by default).** Auth security events
(failed/succeeded logins, password changes) can be forwarded to Graylog.
Two gates must both be on: the environment kill-switch
`HSE_SECURITY_SYSLOG_ENABLED=true` (plus `HSE_SECURITY_SYSLOG_FACILITY=local0`,
`HSE_SECURITY_SYSLOG_LEVEL=info`) **and** Administration → Settings →
Syslog forwarding (switch + collector host/IP, no scheme/port/path). The
application only writes to the local syslog socket; delivery to Graylog is
done by `rsyslog` on the host over **TCP 5140** (Syslog TCP input, RFC 5424,
expand structured data). In the Docker stack this means mounting the host
syslog socket / running an rsyslog forwarder sidecar - see the IT
Administration Guide §15 for the exact `omfwd` rule, canary commands and
rollback. `audit_logs` in the database remains the source of truth.

**Password policy.** Profile password changes now verify the current
password, require **12 characters minimum** (hint shown under the field),
rotate the remember token, regenerate the session, are throttled
(5/min) and audited (`profile.password.changed`, username only). Directory
(AD) accounts cannot use the form: the menu entry is hidden and the server
refuses with 403 - AD users change their password in AD.

## Screenshots

| Dashboard | Laureates podium |
|---|---|
| ![Dashboard](docs/screenshots/dashboard.png) | ![Laureates](docs/screenshots/Laureats.png) |

| Login | Anonymous COD form |
|---|---|
| ![Login](docs/screenshots/Login.png) | ![Anonymous COD form](docs/screenshots/cod_anonyme.png) |

## Technology Stack

| Layer | Technology |
|-------|-----------|
| Framework | Laravel 12 |
| Runtime | PHP 8.3 (Apache/mod_php), MariaDB 10.11 |
| Frontend | Bootstrap 5.3, Chart.js, Blade templates (vendored, no Node build) |
| PDF | mPDF (Arabic-capable font) |
| Spreadsheets / Word | PhpSpreadsheet, PhpWord |

---

# Docker Deployment Guide

## 1. Requirements

- Docker Engine with the Compose v2 plugin (`docker compose version`)
- Host ports `8080` and `8443` free (configurable, see §4)
- Guidance: 2 vCPU, 4 GB RAM (8 GB recommended), a few GB of disk plus room
  for the database volume and COD photos (budget growth with usage)
- Outbound/internal reachability from the app container to your mail relay
  and, if AD is enabled, to the domain controllers (see §9)

## 2. Quick start

```bash
cp .env.example .env
# Fill in the secrets (never commit a real .env):
#   DB_PASSWORD, DB_ROOT_PASSWORD  -> openssl rand -hex 24   (two different values)
#   APP_KEY                        -> base64:$(openssl rand -base64 32)
docker compose up -d             # pulls naami2000/fossnaami:v1.0.5 + mariadb automatically
# Contributors: build from source with
#   docker compose -f docker-compose.yml -f docker-compose.build.yml up -d --build
docker compose ps            # wait until app/worker show (healthy)
docker compose logs app      # first boot prints a banner with the setup URL
```

Then open `http://<host>:8080`. Until setup is complete every page funnelled
by the setup gate ends at the wizard (`/` → `/login` → `/setup`); the wizard
opens directly on step 1 — the auto-generated setup token is verified
internally, there is nothing to type — and walk through the wizard (§5).

## 3. How the images are built

`Dockerfile` is multi-stage:

| Stage | Purpose |
|-------|---------|
| `base` | PHP 8.3-Apache base + development libraries (build only) |
| `ext-build` | Compiles the PHP extensions (gd, ldap, intl, zip, …) |
| `vendor` | `composer install --no-dev` |
| `runtime` | Clean `php:8.3-apache-bookworm` + **runtime shared libraries only**, compiled extensions copied from `ext-build`, production code + vendor. This is the shipped image (`hse-cod:latest`). |
| `test` | `runtime` + Composer dev dependencies (incl. phpunit). Acceptance only — never deployed. Build with `docker build --target test -t hse-cod:test .` |

## 4. Configuration (`.env`)

Copy `.env.example` to `.env` and replace every placeholder. **No secret is
hardcoded anywhere; `docker compose up` fails fast if `DB_PASSWORD` /
`DB_ROOT_PASSWORD` are unset.**

### Application

| Variable | Notes |
|----------|-------|
| `APP_NAME`, `COMPANY_NAME` | Display names before the wizard stores its own (wizard values win) |
| `APP_ENV`, `APP_DEBUG` | Keep `production` / `false` in production |
| `APP_URL` | Public URL of the service, e.g. `http://srv-hsecod.example.local:8080` |
| `APP_KEY` | Laravel encryption key: `base64:` + 32 random bytes (`openssl rand -base64 32`). **Required.** Losing it makes encrypted values (AD bind password, SMTP password) unreadable |
| `APP_SECRET_KEY` | Alternative accepted by the entrypoint: 64-char hex, 44-char base64, or `base64:…` — converted to `APP_KEY` at start. Provide **one** of the two forms |
| `APP_TIMEZONE`, `TZ` | Timezone; compose maps `TZ` onto `APP_TIMEZONE` |
| `APP_LOCALE`, `APP_FALLBACK_LOCALE`, `APP_FAKER_LOCALE` | Default UI language (`fr`) |
| `APP_FQDN` | Public hostname; sets Apache `ServerName`, matches the wizard/SPN name |

### Database & Docker

| Variable | Notes |
|----------|-------|
| `DB_DATABASE`, `DB_USERNAME` | Defaults `hse_cod` / `hse_app` |
| `DB_PASSWORD`, `DB_ROOT_PASSWORD` | Two different `openssl rand -hex 24` values |
| `DB_HOST`, `DB_PORT` | Set by compose (`db` service, internal only — no published port) |
| `HOST_HTTP_PORT`, `HOST_HTTPS_PORT` | Host-side mappings to container 80/443 (defaults 8080/8443) |
| `APP_IMAGE_TAG` | Image tag used by compose (default `latest`) |

### Setup wizard

| Variable | Notes |
|----------|-------|
| `SETUP_TOKEN` | Auto-generated at first boot when empty and persisted (with `APP_KEY`) in `storage/app/app_key.txt`; the wizard verifies it internally — nothing to type. Printed once in `docker compose logs app` |
| `SETUP_WIZARD_ENABLED` | `false` disables the gate entirely (tests only) |
| `RESET_SETUP` | `true` re-opens the completed wizard |

### Mail & LDAP defaults

`MAIL_*` and `LDAP_*` in `.env` are defaults/fallbacks. The values entered in
the **setup wizard are stored in the database** and take precedence at
runtime (AD bind and SMTP passwords are stored encrypted). Mail settings:
`MAIL_HOST/PORT/USERNAME/PASSWORD`, `MAIL_ENCRYPTION` (`ssl`/`tls`/empty),
`MAIL_FROM_ADDRESS/NAME`. LDAP: `LDAP_HOST/PORT` (636 = LDAPS),
`LDAP_BASE_DN`, `LDAP_USERNAME` (bind DN, keep it quoted in `.env`),
`LDAP_PASSWORD`, `LDAP_TLS`, `LDAP_STARTTLS`.

Optional photo limits: `COD_IMAGE_MAX_UPLOAD_BYTES`,
`COD_IMAGE_RESIZE_OVER_BYTES`, `COD_IMAGE_TARGET_BYTES`,
`COD_IMAGE_MAX_LONG_SIDE`.

## 5. First-run setup wizard

Open `http://<host>:8080` → you are funnelled to `/setup` and land directly
on step 1 (the auto-generated setup token is verified internally — there
is no token to enter), then complete the six steps:

> **Default local administrator:** the default administrator **username is
> `admin`** (the built-in config/seeder default — you confirm or change it
> at step 1). **There is no default password:** the setup process asks you
> to set the administrator password at step 1 (minimum 12 characters
> including a letter and a digit, entered twice and stored only as a
> hash). This local account always works, even if AD is unavailable.

1. **Admin** — first local administrator (default username `admin`,
   confirm/change it; password ≥ 12 chars with a letter and a digit, set
   by you during setup — no default password; stored only as a hash)
2. **Company** — company name and application name shown in the UI
   (e.g. company `Acme`, app `Acme HSE`)
3. **AD / LDAP** *(optional)* — leave disabled for local accounts only, or
   enable LDAP bind login: DC host(s), port, LDAPS/STARTTLS, base DN, bind
   DN + password (encrypted at rest), optional realm/NetBIOS/FQDN and the
   group names mapped to roles. Use **Test connection** before continuing
4. **Network** — HTTP, or HTTPS with an uploaded certificate, or a
   generated self-signed certificate (FQDN = the site's hostname). With
   HTTPS + “redirect HTTP”, port 80 answers a single 301 to
   `https://<host>:<HOST_HTTPS_PORT>/…`
5. **SMTP** *(optional)* — relay host/port/encryption/sender. Use
   **Send test mail** to verify before saving
6. **Summary** — review and confirm. Setup completes, `/setup` then
   answers **404**, and you are redirected to the login page

The wizard can export an IT checklist (`/setup/checklist` while verifying):
DNS record for the app hostname, automatic restart after reboot, HTTP SPN
on the service account (future SSO), AD groups
(`HSE_App_Users`, `HSE_App_Inspectors`, `HSE_App_Admins`), internal CA
installation for LDAPS/HTTPS validation, firewall ports, GPO certificate
trust if needed, SMTP relay sender acceptance, and clock sync with the
domain time source.

To re-open the wizard after completion set `RESET_SETUP=true` and restart
the app (`docker compose restart app`), or run
`docker compose exec app php artisan setup:reset` (drops the stored AD/SMTP
settings and completion flag; branding is kept).

## 6. Ports model

The host mappings live **only** in `docker-compose.yml`
(`HOST_HTTP_PORT:80`, `HOST_HTTPS_PORT:443`). The container serves HTTP
first; the wizard's HTTPS choice changes the *container-internal* listener
(443 appears, HTTP redirects). Until then, connections to the host HTTPS
port are refused — expected, not a fault. The database publishes no port;
only `app` and `worker` on the internal compose network can reach it.

## 7. Services, volumes, health

| Service | Image | Role |
|---------|-------|------|
| `db` | MariaDB 10.11 (digest-pinned) | Database; internal only |
| `app` | `hse-cod` image | Apache/PHP; runs migrations on start |
| `worker` | `hse-cod` image | `queue:work` (notification mails) |

| Volume | Content |
|--------|---------|
| `db_data` | MariaDB data |
| `app_storage` | Uploads, COD photos, TLS material, setup token, logs |
| `kerberos` | Future SSO keytab (not active in this package) |

```bash
docker compose ps                  # health status
docker compose logs -f app worker  # follow logs
docker compose restart app         # e.g. after .env changes
```

## 8. Backup and restore

Back up **the database, the volumes and `.env` together** (`.env` holds
`APP_KEY`, without which encrypted settings cannot be recovered).

```bash
# Database dump (logical backup):
docker compose exec db sh -c 'mariadb-dump -uroot -p"$MYSQL_ROOT_PASSWORD" --single-transaction hse_cod' > backup-$(date +%F).sql

# Volume archives (full backup incl. photos and TLS):
docker compose down
docker run --rm -v hse-cod_app_storage:/data:ro -v "$PWD":/backup alpine tar czf /backup/app_storage-$(date +%F).tar.gz -C /data .
docker run --rm -v hse-cod_db_data:/data:ro     -v "$PWD":/backup alpine tar czf /backup/db_data-$(date +%F).tar.gz -C /data .
docker compose up -d
```

Restore into a fresh stack: create `.env` (same secrets), `docker compose up -d`,
stop app/worker, untar the volumes over the fresh ones, then either
`mariadb < backup.sql` into `db` or untar `db_data`, and start everything.
**Never** mix a database from one backup with volumes from another.

## 9. OFFICIAL DATA RESET (purge)

To go live from empty while keeping configuration, reference data, users
and the logo, use the purge command — **not** `docker compose down -v`
(which destroys *everything*: database, settings, users, logo).

`cods:purge` deletes every COD, its photos/comments/history, laureates and
laureate periods, and resets the COD numbering counter (the next COD
restarts at sequence 1). Settings, users/reference data and the logo are
preserved. Procedure:

```bash
# 1. BACK UP FIRST (see §8)
# 2. Dry run — shows exactly what would be deleted:
docker compose exec --user www-data app php artisan cods:purge --dry-run
# 3. Stop the worker so no mail job is in flight, then purge:
docker compose stop worker
docker compose exec --user www-data app php artisan cods:purge
# 4. Restart the worker:
docker compose start worker
```

Optional housekeeping after a purge or a settings change (worker restart is
**mandatory** after mail/job-code changes — the worker reads mail settings
at process start):

```bash
docker compose exec app php artisan queue:flush
docker compose exec app php artisan cache:clear
docker compose restart worker
```

## 10. Upgrade & rollback

```bash
docker compose pull             # updated Hub image (or build from source:
                                # docker compose -f docker-compose.yml -f docker-compose.build.yml build app)
docker compose up -d            # migrations run automatically on app start
docker compose restart worker   # ALWAYS after an upgrade touching mail/jobs
```

Rollback = redeploy the previous image: retag/rebuild the previous code, or
load the previous export tarball (§11) and `docker compose up -d`. Database
migrations are forward-only; restore from backup if a migration itself is
the problem.

## 11. Export / registry

```bash
# Export the application image (the database image is public):
docker save naami2000/fossnaami:v1.0.5 | gzip > hse-cod_latest.tar.gz
sha256sum hse-cod_latest.tar.gz > hse-cod_latest.tar.gz.sha256

# Clean-machine install from the tarball (compose file + .env as in §2):
sha256sum -c hse-cod_latest.tar.gz.sha256
gzip -dc hse-cod_latest.tar.gz | docker load
docker compose up -d --no-build

# Optional: publish to a private registry
docker tag naami2000/fossnaami:v1.0.5 registry.example.local/fossnaami:1.0.5
docker push registry.example.local/fossnaami:1.0.5
# then set APP_IMAGE_TAG=1.0.5 and image: registry.example.local/fossnaami:${APP_IMAGE_TAG}
```

## 12. Troubleshooting

| Symptom | Likely cause / fix |
|---------|--------------------|
| Wizard not shown, `/setup` 404 | Setup already completed. Re-open with `RESET_SETUP=true` + restart, or `php artisan setup:reset` (§5) |
| `/` lands on `/login` then `/setup` | Normal before setup completes; the gate funnels every route to the wizard |
| HTTPS port refused (connection refused) | Normal before the wizard switches the container to HTTPS (§6) |
| Browser certificate warning | Self-signed certificate from the wizard. Install the internal CA, or upload a CA-signed certificate at step 4 |
| AD login fails, local admin works | DC unreachable by name from the container: pin DCs with `extra_hosts`/`dns:` in compose (§4 comments), check LDAPS CA trust, base/binding DN, and clock drift **< 5 min** vs the DCs |
| LDAP bind OK but wrong role | Group names in the wizard must match the directory groups (`HSE_App_Users` etc.) |
| Future SSO prerequisites | DNS A/CNAME for the app FQDN (resolvable **inside** containers), HTTP SPN `HTTP/<fqdn>` on the service account, keytab in the `kerberos` volume, intranet-zone GPO on workstations — SSO itself is **not** active in this package |
| Worker unhealthy / mails not sent | `docker compose logs worker`; after any mail/settings change **restart the worker** (§9). Test the relay with the wizard's test-mail button or a throwaway Mailpit container on the compose network |
| App unhealthy after `.env` change | `docker compose logs app`; check `APP_KEY` format and DB passwords (they must match the existing `db_data` volume — changing them later does **not** change the MariaDB passwords inside an existing volume) |

## 13. Security notes

- Secrets live **only** in `.env` (never committed, never baked into the
  image); the setup token is single-purpose and the wizard locks itself
  (404) after completion. Note the wizard no longer asks for the token
  (it verifies the auto-generated one internally), so until setup is
  complete anyone who can reach the app port can run the wizard —
  complete it immediately and do not expose the port publicly beforehand
- The AD bind password and SMTP password are encrypted at rest; that
  encryption depends on `APP_KEY` — back it up with the database (§8)
- The image runs a production vendor set (`--no-dev`); the `test` stage
  with phpunit is an acceptance tool and is not deployed
- Uploaded COD photos are stored privately and only served to authorised
  users; uploads are re-validated and re-encoded server-side

## 14. Development & tests

```bash
docker build --target test -t hse-cod:test .
docker compose up -d db
# create the *_test database once (hse_cod_test, granted to the app user), then:
docker run --rm --env-file .env -e DB_HOST=db -e SETUP_WIZARD_ENABLED=false \
  hse-cod:test php vendor/bin/phpunit
```

Tests refuse to run against anything but a `*_test` database. When the app
`.env` has `SETUP_WIZARD_ENABLED=true`, pass
`-e SETUP_WIZARD_ENABLED=false` explicitly as above (the accept `.env` of a
live stack must not leak into the test run).

## 15. Application security baseline

- HTTPS/TLS 1.2+ with HSTS after the wizard enables HTTPS
- Session cookie `HttpOnly`, `SameSite=Lax`, `Secure` in HTTPS mode
- Input validation on all endpoints; photo uploads image-only, size-capped
  and re-encoded server-side

## License

Copyright © 2026 Hichem Naami. Licensed under the Apache License, Version 2.0
— see the [LICENSE](LICENSE) file for the full terms.

---

# Guide de déploiement (résumé FR)

**Prérequis** : Docker Engine + Compose v2 ; ports hôte 8080/8443 libres
(`HOST_HTTP_PORT`/`HOST_HTTPS_PORT`) ; 2 vCPU / 4 Go RAM minimum conseillés.

> **⚠️ Détails de premier démarrage** : le port hôte **8080 est en HTTP**
> (commencer par `http://<hôte>:8080` ; `https://<hôte>:8080` donne
> `ERR_SSL_PROTOCOL_ERROR`, c'est normal), le **8443 est le HTTPS** après
> activation dans l'assistant. `APP_KEY`/`APP_SECRET_KEY` et `SETUP_TOKEN`
> peuvent rester **vides** : les deux secrets sont générés au premier
> démarrage et persistés ensemble dans `storage/app/app_key.txt`
> (token aussi affiché une fois dans les logs `app`). L'assistant vérifie
> le token en interne : **aucun token à saisir**, il s'ouvre directement
> sur l'étape 1.

**Premier démarrage** :

```bash
cp .env.example .env   # secrets : openssl rand -hex 24 ; APP_KEY : base64:$(openssl rand -base64 32)
docker compose up -d             # pulls naami2000/fossnaami:v1.0.5 + mariadb automatically
# Contributors: build from source with
#   docker compose -f docker-compose.yml -f docker-compose.build.yml up -d --build
docker compose logs app   # bannière colorée avec l'URL du wizard au premier démarrage
```

Ouvrir `http://<hôte>:8080` : l'assistant s'ouvre directement sur l'étape 1
(aucun token à saisir), puis suivre les 6 étapes de
l'assistant (administrateur local — nom d'utilisateur par défaut `admin`,
**mot de passe obligatoirement défini pendant l'assistant**, aucun mot de
passe par défaut — noms société/application, AD/LDAP
optionnel, HTTP→HTTPS, SMTP optionnel avec bouton « mail de test », résumé).
Après confirmation, `/setup` répond **404**. Réouvrir l'assistant :
`RESET_SETUP=true` + redémarrage, ou `php artisan setup:reset`.

**Sauvegarde** : dump MariaDB + tar des volumes `db_data`/`app_storage` +
fichier `.env` (la clé `APP_KEY` protège les mots de passe chiffrés) — voir
§8. Ne jamais mélanger base et volumes de sauvegardes différentes.

**Reset officiel des données (purge)** : `cods:purge` supprime CODs, photos,
lauréats et périodes, et réinitialise le compteur — en conservant réglages,
utilisateurs, référentiels et logo. Toujours : sauvegarde d'abord, dry-run,
arrêt du worker, purge en `--user www-data`, redémarrage du worker (§9).
`docker compose down -v` détruit **tout** : à éviter en production.

**Mise à jour** : rebuild/pull, `up -d` (migrations automatiques au
démarrage), puis **redémarrer le worker** si mails/jobs sont concernés.

**Dépannage minimal** : port HTTPS refusé avant l'assistant = normal ;
avertissement certificat = auto-signé (CA interne) ; AD injoignable =
résolution DNS des DC depuis le conteneur (`extra_hosts`), CA LDAPS et
décalage d'horloge < 5 min ; mails bloqués = logs du worker + redémarrage
du worker après changement de configuration mail.
