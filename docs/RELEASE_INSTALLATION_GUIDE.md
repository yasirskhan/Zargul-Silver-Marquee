# Zargul Silver Marquee — Server Installation Guide

## Components

- `backend/` — Laravel 13 / Filament 5 VenueDesk application (PHP 8.3, PostgreSQL 16).
- `central/` — isolated HAFZATECH Central PHP/PDO service (separate database).
- `central/signing/` — Ed25519 grant and support-page codecs. Private signing keys are never stored in this repository.

## Requirements

- PHP 8.3 with `pdo_pgsql`, `sodium`, `mbstring`, `intl`, `zip`, `bcmath`, `gd`.
- PostgreSQL 16.
- HTTPS reverse proxy in front of both services.
- Composer 2 and Node.js 22 for build/test tooling.

## VenueDesk installation

```bash
cd backend
cp .env.example .env
php artisan key:generate --force
composer install --no-dev --prefer-dist
php artisan migrate --force
php artisan filament:assets
php artisan storage:link
php artisan optimize
```

Required production values:

```env
APP_ENV=production
APP_DEBUG=false
APP_URL=https://venue.example.com
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=venuedesk
DB_USERNAME=venuedesk
DB_PASSWORD=...
SESSION_SECURE_COOKIE=true
```

Public website, bookings, inventory, finance, Central activation, support delivery and signing remain **default-OFF** until operator release. Keep `VENUE_PUBLIC_*`, `VENUE_CENTRAL_*`, `VENUE_INVENTORY_*` and supplier endpoints off unless the corresponding acceptance has been signed off.

### First install

1. Open `/install`.
2. Provide the operator installation token from `VENUE_INSTALL_TOKEN` (minimum 32 characters in production).
3. Complete the ten wizard steps: company/venue, halls, programs, pricing, add-ons, branding, payments, staff, licensing, review.
4. Complete installation. The wizard sets `installation_wizard_states.status = completed`.
5. Sign in as the Owner, enrol MFA, and create the first CMS Home page at `/`.
6. Publish a branding revision, then publish the Home page revision.
7. Configure the approved public host and company/website IDs before enabling the public site.

## Central installation

```bash
export CENTRAL_DB_DSN='pgsql:host=127.0.0.1;port=5432;dbname=hafzatech_central'
export CENTRAL_DB_USERNAME=central
export CENTRAL_DB_PASSWORD=...
php central/bin/migrate.php
```

Serve `central/public/index.php` behind HTTPS at the approved trusted host. Keep `CENTRAL_API_ENABLED=false` until operator security signoff. Installation registration/status routes require the trusted host and TLS; test host bypasses are disabled unless explicit test environment variables are set against a `_test` database.

## Scheduled commands

```bash
php artisan schedule:work
```

Relevant default-OFF jobs:

- `venuedesk:check-central-license` — due-only signed license check.
- `venuedesk:send-hafzatech-support` — one queued ticket per run.
- `venuedesk:pull-hafzatech-support-replies` — signed reply pull.

Support is independent of license expiry and remains available to authorized Owner/Admin users.

## Test-only material

Never copy `browser-e2e-license-*.key`, `acceptance-state.json`, `reviewer-state.json`, fixture tables or test environment files into production.
