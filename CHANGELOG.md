# Changelog

All notable changes to the HSE-COD portable Docker image are documented here.
Format: [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) ·
Versioning: [Semantic Versioning](https://semver.org/).

## [1.0.5] - 2026-12-18

Post-v1.0.4 changes only. (v1.0.3 guest-locale respin and v1.0.4 internal
attachments + SEC-24..27 hardening are documented with those releases.)

### Added

- **Internal attachment refinements (UI).** On the COD detail page each
  internal file now shows `Filename -> date - Uploader` inline, and the
  filename is a theme-aware download link (same route as the Download
  button, underline on hover/focus). The former on-page audit history block
  was removed; the audit trail in the database is unchanged.
- **Syslog security forwarding (disabled by default).** Auth-only catalogue
  (`auth.login.failed`, `auth.login.succeeded`, `profile.password.changed`)
  dual-written to the local syslog socket (facility `local0`, ident
  `hse-cod`) and forwarded by the host `rsyslog` to Graylog over TCP 5140
  (RFC 5424). Requires both gates: `HSE_SECURITY_SYSLOG_ENABLED=true` in the
  environment **and** Administration → Settings → Syslog forwarding
  (switch + collector host/IP). No secrets are emitted; forwarder failures
  never affect the request or `audit_logs`.

### Changed

- **COD numbering safeguards.** `CodFactory` now refuses to write outside a
  `*_test` database (factories are excluded from the runtime image; this is
  a defence-in-depth guard). Deleting a COD raises the numbering floor, so
  a deleted number is never reused. Default pattern remains configurable in
  Administration → Settings (`{YYYY}-{SEQ:4}` on production).

### Security

- **SEC-31:** profile password change verifies the current password,
  requires `min:12` (with on-form hint), rotates `remember_token`,
  regenerates the session, is throttled (5/min) and audited
  (`profile.password.changed`). Directory (AD) accounts get 403 and the
  menu entry is hidden for them.
- **SEC-32:** dependency patch window - Laravel 12.75 → 12.77.0, Guzzle
  7.19.1, FPDI 2.6.12, Symfony 7.4.27 batch; `composer audit` = 0
  advisories. Backup/rollback via the pre-patch `composer.lock` copy.
- **SEC-24 / SEC-33:** attachment download/delete controllers authorise
  before resolving ids - unauthorised callers receive a uniform 403,
  authorised callers a scoped 404 (no existence oracle).
- Guest pages (anonymous COD, department links) honour the selected UI
  language (already shipped in the v1.0.3 respin; unchanged here).

## [1.0.4] - 2026-12-15

### Added

- **Internal COD file attachments (admin/inspector only).** Privileged users
  (administrators and HSE inspectors) can attach internal files to any COD on
  its detail page: upload, download and delete, with an audit trail
  (`cod.internal_attachment.added` / `cod.internal_attachment.deleted`).
  Files are stored on the private disk outside `public/`; guests, plain users
  and department-link previews never see the section or the files. Uploads
  are validated against a type allowlist (including a structural OOXML check
  for Office documents); there is no application-level size or count cap.

### Security

- **Upload hardening (SEC-24 to SEC-27).** Existence oracle removed:
  plain users always receive 403 and authorized cross-COD/missing ids a
  uniform 404 (SEC-24). Office documents are validated structurally
  (`[Content_Types].xml` Override + main-part content type), not by substring
  search (SEC-25). The uncompressed `[Content_Types].xml` entry is size-bound
  before inflation (SEC-26). Per-user throttles on the store/delete and
  download routes (SEC-27).

### Fixed

- Guest locale fixes carried over from the v1.0.3 respin: the anonymous COD
  form and the account-less department-link page honour the selected language.

## [1.0.3] - 2026-12-13

### Fixed

- **Vendored frontend assets missing from the published image.** The v1.0.2
  image was built from an incomplete source transfer that dropped
  `public/vendor/` (Bootstrap, Bootstrap Icons, Chart.js and the Cairo fonts),
  so every page rendered unstyled (asset requests returned 404). v1.0.3 is
  built from the complete GitHub sources (a `git archive` of this tag) and
  includes all vendored assets. This v1.0.3 respin (same tag, new digest) also adds guest locale fixes:
  the anonymous COD form and the account-less department-link page now
  honour the selected language (wrapped in the `locale` middleware group,
  like `/login`), with regression tests
  (`test_guest_selected_locale_applies_to_the_anonymous_form`,
  `test_guest_selected_locale_applies_to_the_department_link_page`).

## [1.0.2] - 2026-12-13

### Added

- **COD deletion (creator only).** The creator of a COD can delete it from the
  detail page, and only while the status is `Lance` (code `lance`). Enforced by
  `CodPolicy::delete`; the button is rendered only when the policy allows it.
  - Route: `DELETE /cods/{cod}` (`cods.destroy` → `CodController@destroy`).
  - Audit-first: the `cod.deleted` audit row is written before deletion and
    survives it (`audit_logs` has no foreign key to `cods`).
  - Related rows: laureates are deleted inside the transaction (restrict FK);
    other children cascade; photo files are removed after commit.
  - No privileged override: inspectors and administrators cannot delete a COD
    they did not create, and anonymous CODs are never deletable through this
    route.
  - Tests: `tests/Feature/Cod/DeleteCodTest.php` (5 tests, 26 assertions).

### Changed

- **Packaging fix.** The shipped image is now built from the `runtime` stage
  (`docker build --target runtime`). Earlier releases were built from the
  default (last) stage, which was `test`, so the published image embedded
  PHPUnit and the dev dependencies. v1.0.2 drops them: 962 MB instead of
  1.02 GB, and no test tooling in production.
- Image references bumped to `v1.0.2` in `docker-compose.yml` (default
  `APP_IMAGE_TAG`) and `README.md`.

## [1.0.1] - 2026-12-12

### Fixed

- Arabic label for the "Anomalie" COD type (`خلل أو خطأ`) in the language files
  and the seeder.
- First-run banner now shows the real public base URL
  (`PUBLIC_BASE_URL` / `APP_URL` / FQDN) instead of `localhost`.

### Added

- First-run setup wizard no longer asks for the token: it is auto-verified, and
  the token is printed once in the application logs.
- `APP_KEY` and `SETUP_TOKEN` are generated and persisted in
  `storage/app/app_key.txt` when the environment leaves them empty.
- Pull-only default compose file (`docker compose up -d`) with a build override
  for contributors.

## [1.0.0] - 2026-12-10

### Added

- First portable Docker release: Apache/PHP 8.3 image, MariaDB 10.11 service,
  database queue worker, first-run setup wizard, optional HTTPS listener,
  image-based company logo, and FR/EN/AR interface.
