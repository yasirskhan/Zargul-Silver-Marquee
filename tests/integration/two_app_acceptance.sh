#!/usr/bin/env bash
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
cd "$ROOT"
: "${CENTRAL_DB_DSN:?}"
: "${CENTRAL_DB_USERNAME:?}"
: "${CENTRAL_DB_PASSWORD:?}"
: "${CENTRAL_SUPPORT_TEST_KEY:?}"
: "${VENUE_DB_DSN:?}"
: "${VENUE_DB_USERNAME:?}"
: "${VENUE_DB_PASSWORD:?}"
export CENTRAL_FIXTURE_ALLOWED=true
export VENUE_SYNTHETIC_PAYMENT_TEST_BOUNDARY=true
export VENUE_CENTRAL_ACTIVATION_ENABLED=true
export VENUE_CENTRAL_SUPPORT_ENABLED=true
export VENUE_CENTRAL_SUPPORT_DELIVERY_ENABLED=true
export VENUE_CENTRAL_SUPPORT_REPLY_PULL_ENABLED=true
export VENUE_CENTRAL_BASE_URL=http://127.0.0.1:9002
export VENUE_CENTRAL_SUPPORT_BASE_URL=http://127.0.0.1:9002
export CENTRAL_API_ENABLED=true
export CENTRAL_SUPPORT_INGRESS_ENABLED=true
export CENTRAL_SUPPORT_PULL_ENABLED=true
export CENTRAL_SUPPORT_HTTP_TEST_ENABLED=true
export CENTRAL_SIGNED_STATUS_ENABLED=true
export CENTRAL_SIGNED_STATUS_TEST_ENABLED=true
export CENTRAL_GRANT_DELIVERY_ENABLED=true
php central/bin/migrate.php >/dev/null
php central/tests/installation_identity.php
php central/tests/grant_signature_codec.php
php central/tests/support_ticket_ingress.php
php central/tests/staff_sessions.php
php central/tests/staff_session_authorization.php
php central/tests/staff_paid_license_preparation.php
php central/venue_license_fixture.php > /tmp/license-fixture.json
cat /tmp/license-fixture.json
grep -q '"state":"signed"' /tmp/license-fixture.json
php -S 127.0.0.1:9002 central/public/index.php > /tmp/central-integration.log 2>&1 &
SERVER_PID=$!
trap 'kill $SERVER_PID 2>/dev/null || true' EXIT
sleep 1
export CENTRAL_BASE_URL=http://127.0.0.1:9002
export TEST_LICENSE_PRIVATE_KEY="$ROOT/backend/storage/app/browser-e2e-license-private.key"
(cd "$ROOT/backend" && php artisan tinker --execute='echo \Illuminate\Support\Facades\Crypt::decryptString(\Illuminate\Support\Facades\DB::table("central_installation_identity")->value("encrypted_private_key"));') > /tmp/installation-private
VENUE_INSTALLATION_PRIVATE_B64="$(tail -n1 /tmp/installation-private | tr -d '[:space:]')" php "$ROOT/central/tests/http_status_negative.php"
cd "$ROOT/backend"
php artisan tinker --execute='\Illuminate\Support\Facades\DB::table("central_signed_license_cache")->delete(); \Illuminate\Support\Facades\DB::table("central_license_check_state")->delete(); echo json_encode(app(\App\Services\CentralInstallationStatusTransport::class)->check(now()->toDateTimeImmutable()));' > /tmp/license-delivery.json
cat /tmp/license-delivery.json
grep -q '"licensed":true' /tmp/license-delivery.json
OWNER_EMAIL="${VENUE_ACCEPTANCE_OWNER_EMAIL:-final-owner@example.test}"
OWNER_EMAIL="$OWNER_EMAIL" php artisan tinker --execute='$u=App\Models\User::where("email",getenv("OWNER_EMAIL"))->first(); \Illuminate\Support\Facades\Auth::login($u); $c=\Illuminate\Support\Facades\DB::table("central_installation_activation")->value("company_id"); echo app(\App\Services\CentralSupportOutboxService::class)->queue($u,$c,(string)\Illuminate\Support\Str::uuid(),"Automated acceptance ticket","Automated two-application support acceptance message.")["ticket_id"];' > /tmp/support-ticket-id
TICKET_ID="$(tail -n1 /tmp/support-ticket-id | tr -d '"[:space:]')"
test -n "$TICKET_ID"
echo "ticket=$TICKET_ID"
php artisan venuedesk:send-hafzatech-support | tee /tmp/support-send.log
grep -q 'sent' /tmp/support-send.log
php artisan venuedesk:send-hafzatech-support | tee /tmp/support-send-duplicate.log
grep -q 'idle' /tmp/support-send-duplicate.log
CLIENT_TICKET_ID="$TICKET_ID" php -r '$db=new PDO(getenv("CENTRAL_DB_DSN"),getenv("CENTRAL_DB_USERNAME"),getenv("CENTRAL_DB_PASSWORD"),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]); $q=$db->prepare("SELECT count(*) FROM vendor_support_tickets WHERE client_ticket_id=:c"); $q->execute(["c"=>getenv("CLIENT_TICKET_ID")]); if((int)$q->fetchColumn()!==1){fwrite(STDERR,"central ticket mismatch\n");exit(2);}'
CLIENT_TICKET_ID="$TICKET_ID" php "$ROOT/central/support_reply_fixture.php" > /tmp/support-reply.json
cat /tmp/support-reply.json
php artisan venuedesk:pull-hafzatech-support-replies | tee /tmp/support-pull.log
grep -q 'received' /tmp/support-pull.log
php artisan venuedesk:pull-hafzatech-support-replies | tee /tmp/support-pull-duplicate.log
php artisan tinker --execute='echo \Illuminate\Support\Facades\DB::table("central_support_reply_inbox")->count();' > /tmp/support-inbox-count
grep -q '^1$' /tmp/support-inbox-count
php artisan tinker --execute='$s=app(\App\Services\CentralLicensingOverviewService::class)->snapshot(now()->toDateTimeImmutable()); echo json_encode([$s["public_policy"],$s["dashboard_policy"]]);' | tee /tmp/license-state.json
grep -q 'open' /tmp/license-state.json
echo "PASS: two-application licensing and support HTTP acceptance"
