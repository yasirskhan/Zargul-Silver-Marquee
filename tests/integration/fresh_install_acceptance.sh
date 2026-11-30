#!/usr/bin/env bash
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
cd "$ROOT/backend"
export DB_CONNECTION=pgsql DB_HOST=127.0.0.1 DB_PORT=5432 DB_USERNAME=venue DB_PASSWORD=venue
export DB_DATABASE=venue_fresh_test APP_ENV=testing LOG_CHANNEL=single
export BROWSER_E2E_SEED=1
export VENUE_CENTRAL_ACTIVATION_ENABLED=true
export VENUE_PUBLIC_SITE_ENABLED=true
export VENUE_PUBLIC_SITE_HOST=wizard.localhost
export VENUE_PUBLIC_SITE_TEST_FALLBACK=true
export VENUE_PUBLIC_BOOKING_ENABLED=true
export VENUE_PUBLIC_BOOKING_HOLDS_ENABLED=true
export VENUE_BOOKING_TEST_VERIFICATION_CODE=123456
export VENUE_SYNTHETIC_PAYMENT_TEST_BOUNDARY=true
export VENUE_SYNTHETIC_PAYMENT_VERIFIER_SECRET=synthetic-fresh-verifier-secret-32
export VENUE_INVENTORY_CATALOG_ENABLED=true
export VENUE_INVENTORY_POSITION_REPORTS_ENABLED=true
export VENUE_INVENTORY_STOCKTAKES_ENABLED=true
export VENUE_INVENTORY_OPENING_POSTING_ENABLED=true
export VENUE_INVENTORY_PURCHASE_RECEIPTS_ENABLED=true
cp .env.example .env
php artisan key:generate --force --no-interaction
php artisan migrate --force --no-interaction
php artisan filament:assets --no-interaction
php artisan venuedesk:seed-browser-e2e
php artisan venuedesk:test-license-bootstrap
COMPANY_ID="$(php -r '$d=new PDO("pgsql:host=127.0.0.1;port=5432;dbname=venue_fresh_test","venue","venue"); echo $d->query("select company_id from websites where name=\'Phase 10 Browser Fixture\' limit 1")->fetchColumn();')"
WEBSITE_ID="$(php -r '$d=new PDO("pgsql:host=127.0.0.1;port=5432;dbname=venue_fresh_test","venue","venue"); echo $d->query("select id from websites where name=\'Phase 10 Browser Fixture\' limit 1")->fetchColumn();')"
test -n "$COMPANY_ID" && test -n "$WEBSITE_ID"
export VENUE_PUBLIC_SITE_COMPANY_ID="$COMPANY_ID"
export VENUE_PUBLIC_SITE_WEBSITE_ID="$WEBSITE_ID"
php -S 127.0.0.1:8000 -t public public/index.php > /tmp/fresh-install-server.log 2>&1 &
SERVER_PID=$!
trap 'kill $SERVER_PID 2>/dev/null || true' EXIT
for i in {1..30}; do curl -fsS -o /dev/null http://127.0.0.1:8000/admin/login && break; sleep 1; done
curl -fsS -o /dev/null http://127.0.0.1:8000/__test/license-window/valid
cd "$ROOT"
npx playwright test --config=playwright.auth.config.mjs \
  zz-wizard-completion.spec.mjs \
  zzz-fresh-finance.spec.mjs \
  zzz-public-website.spec.mjs \
  zzz-staff-onboarding.spec.mjs \
  phase12-purchase-stocktake.spec.mjs
cd "$ROOT/backend"
php artisan venuedesk:publish-standard-pages --owner=browser-e2e-inventory-owner-c@example.test --website="$WEBSITE_ID"
for path in / /halls /packages /services /gallery /about /contact /privacy /terms; do
  code="$(curl -s -H 'Host: wizard.localhost' -o /dev/null -w '%{http_code}' "http://127.0.0.1:8000$path")"
  test "$code" = "200" || { echo "FAIL $path $code"; exit 2; }
done
cd "$ROOT"
PGPASSWORD=venue createdb -h 127.0.0.1 -U venue hafzatech_central_test 2>/dev/null || true
export CENTRAL_DB_DSN='pgsql:host=127.0.0.1;port=5432;dbname=hafzatech_central_test'
export CENTRAL_DB_USERNAME=venue CENTRAL_DB_PASSWORD=venue
export CENTRAL_SUPPORT_TEST_KEY='MDEyMzQ1Njc4OWFiY2RlZjAxMjM0NTY3ODlhYmNkZWY='
export VENUE_DB_DSN='pgsql:host=127.0.0.1;port=5432;dbname=venue_fresh_test'
export VENUE_DB_USERNAME=venue VENUE_DB_PASSWORD=venue
export VENUE_ACCEPTANCE_OWNER_EMAIL='browser-e2e-inventory-owner-c@example.test'
bash tests/integration/two_app_acceptance.sh
echo "PASS: fresh-install end-to-end acceptance"
