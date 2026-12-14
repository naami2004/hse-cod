# Changelog

All notable changes to the HSE-COD portable Docker image are documented here.
Format: [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) ·
Versioning: [Semantic Versioning](https://semver.org/).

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
