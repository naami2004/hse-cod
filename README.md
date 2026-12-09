# HSE-COD

> **Health, Safety & Environment - Observation Cards (COD)**

A Laravel-based platform for managing workplace safety observations, with built-in workflow, department collaboration, and recognition programs.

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

## Technology Stack

| Layer | Technology |
|-------|-----------|
| Framework | Laravel 12.75.0 |
| PHP | 8.3.6 |
| Database | MariaDB 10.11+ / MySQL |
| Frontend | Bootstrap 5.3, Chart.js, Blade templates |
| PDF | mPDF 8.3.2 (XB Riyaz font for Arabic) |
| Spreadsheets | PhpSpreadsheet |
| Word docs | PhpWord |

## Installation

See the [Operations Manual](docs/operations.md) for deployment steps.

## Documentation

- **User Guide** (French): [docs/user-guide-fr.md](docs/user-guide-fr.md)
- **Routes Reference**: [docs/routes.md](docs/routes.md)
- **Operations Manual**: [docs/operations.md](docs/operations.md)

## Testing

Run the full test suite:

```bash
php artisan test
```

The test suite contains **157 tests with 2,039 assertions** covering:

- Feature workflows (create, edit, close, export)
- Authorization and role-based access
- Security headers, upload validation, session security
- Internationalisation (translation parity, RTL)
- Dashboard metrics and report accuracy

## Security

- HTTPS-only (TLS 1.2/1.3)
- Session cookie: `HttpOnly`, `SameSite=Lax`, `Secure`
- HSTS header enabled (1 year)
- Input validation on all endpoints
- File uploads limited to 4 MB, image-only

See `docs/operations.md` for hardening recommendations.

## License

All rights reserved. This software is provided as-is for internal use by the deploying organisation.
