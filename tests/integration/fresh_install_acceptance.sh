#!/usr/bin/env bash
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
cd "$ROOT"
# Disposable PostgreSQL names only. Refuse reuse; never drop or reset a database.
export DB_CONNECTION=pgsql DB_HOST=127.0.0.1 DB_PORT=5432 DB_USERNAME=venue DB_PASSWORD=venue
export DB_DATABASE=venue_fresh_acceptance_test APP_ENV=testing APP_DEBUG=false
export APP_URL=http://127.0.0.1:8000 LOG_CHANNEL=single MAIL_MAILER=log
export VENUE_DB_DSN='pgsql:host=127.0.0.1;port=5432;dbname=venue_fresh_acceptance_test'
export VENUE_DB_USERNAME=venue VENUE_DB_PASSWORD=venue
export CENTRAL_DB_DSN='pgsql:host=127.0.0.1;port=5432;dbname=central_fresh_acceptance_test'
export CENTRAL_DB_USERNAME=venue CENTRAL_DB_PASSWORD=venue
export PGPASSWORD=venue
export FRESH_ACCEPTANCE=1
export FRESH_ACCEPTANCE_SHA="$(git rev-parse HEAD)"
export VENUE_INSTALL_TOKEN=synthetic-fresh-install-operator-token
export VENUE_CENTRAL_ACTIVATION_ENABLED=true VENUE_CENTRAL_MANUAL_CHECKS_ENABLED=true
export VENUE_CENTRAL_BASE_URL=http://127.0.0.1:9002
export VENUE_CENTRAL_SUPPORT_BASE_URL=http://127.0.0.1:9002
export VENUE_CENTRAL_SUPPORT_ENABLED=true VENUE_CENTRAL_SUPPORT_DELIVERY_ENABLED=true
export VENUE_CENTRAL_SUPPORT_REPLY_PULL_ENABLED=true
export CENTRAL_API_ENABLED=true CENTRAL_FIXTURE_ALLOWED=true
export CENTRAL_SUPPORT_INGRESS_ENABLED=true CENTRAL_SUPPORT_PULL_ENABLED=true
export CENTRAL_SUPPORT_HTTP_TEST_ENABLED=true CENTRAL_SIGNED_STATUS_ENABLED=true
export CENTRAL_SIGNED_STATUS_TEST_ENABLED=true CENTRAL_GRANT_DELIVERY_ENABLED=true
export CENTRAL_SUPPORT_TEST_KEY='MDEyMzQ1Njc4OWFiY2RlZjAxMjM0NTY3ODlhYmNkZWY='
export VENUE_PUBLIC_SITE_ENABLED=true VENUE_PUBLIC_SITE_HOST=wizard.localhost
export VENUE_PUBLIC_SITE_TEST_FALLBACK=false
export VENUE_PUBLIC_BOOKING_ENABLED=true VENUE_PUBLIC_BOOKING_HOLDS_ENABLED=true
export VENUE_BOOKING_TEST_VERIFICATION_CODE=123456
export VENUE_SYNTHETIC_PAYMENT_TEST_BOUNDARY=true
export VENUE_SYNTHETIC_PAYMENT_VERIFIER_SECRET=synthetic-fresh-verifier-secret-32
# These gates apply only to the disposable process and synthetic records.
export VENUE_BOOKING_CONFIRMATION_ENABLED=true VENUE_QUOTE_ISSUANCE_ENABLED=true
export VENUE_INVOICE_ISSUANCE_ENABLED=true VENUE_INVOICE_APPROVED_TAX_BPS=0
export VENUE_CUSTOMER_PAYMENT_ENABLED=true VENUE_FINANCE_POSTING_ENABLED=true
export VENUE_INVENTORY_CATALOG_ENABLED=true VENUE_INVENTORY_POSITION_REPORTS_ENABLED=true
export VENUE_INVENTORY_STOCKTAKES_ENABLED=true VENUE_INVENTORY_OPENING_POSTING_ENABLED=true
export VENUE_INVENTORY_PURCHASE_RECEIPTS_ENABLED=true VENUE_INVENTORY_PURCHASE_EVIDENCE_UPLOAD_ENABLED=true
export VENUE_INVENTORY_PURCHASE_STOCK_POSTING_ENABLED=true VENUE_INVENTORY_STOCKTAKE_VARIANCE_ENABLED=true
export VENUE_INVENTORY_VARIANCE_RECLASSIFICATION_ENABLED=true
mkdir -p test-results/fresh-install
exec > >(tee test-results/fresh-install/runner.log) 2>&1
operation=provision
trap 'rc=$?; if ((rc)); then echo "FAIL operation=$operation exit=$rc"; cp backend/storage/logs/laravel.log test-results/fresh-install/application.log 2>/dev/null || true; tail -n 180 backend/storage/logs/laravel.log 2>/dev/null || true; fi; kill "${VENUE_PID:-}" "${CENTRAL_PID:-}" 2>/dev/null || true' EXIT
createdb -h 127.0.0.1 -U venue "$DB_DATABASE"
createdb -h 127.0.0.1 -U venue central_fresh_acceptance_test
php tests/fresh-install/journey.php empty
operation=migrations
cp backend/.env.example backend/.env
(cd backend && php artisan key:generate --force --no-interaction && php artisan migrate --force --no-interaction && php artisan filament:assets --no-interaction)
php central/bin/migrate.php
php tests/fresh-install/journey.php migrated
php tests/fresh-install/journey.php keys
operation=start-servers
php -S 127.0.0.1:9002 central/public/index.php > test-results/fresh-install/central.log 2>&1 &
CENTRAL_PID=$!
(cd backend && exec php artisan serve --host=127.0.0.1 --port=8000 --no-reload) > test-results/fresh-install/venue.log 2>&1 &
VENUE_PID=$!
ready=false
for attempt in {1..40}; do
  if curl -fsS -o /dev/null http://127.0.0.1:8000/install; then ready=true; break; fi
  sleep 1
done
test "$ready" = true
operation=browser-journey
npx playwright test --config=tests/fresh-install/playwright.config.mjs
operation=final-durable-evidence
php tests/fresh-install/journey.php final
echo 'PASS: empty databases -> owner/MFA -> Central license -> completed installation -> publication -> booking -> Finance -> Staff/MFA -> Inventory -> Support'
