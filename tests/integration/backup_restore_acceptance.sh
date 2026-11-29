#!/usr/bin/env bash
set -euo pipefail
: "${PGPASSWORD:?}"
HOST="${PGHOST:-127.0.0.1}"
USER="${PGUSER:-venue}"
VENUE_DB="${VENUE_DB:-venue_test}"
CENTRAL_DB="${CENTRAL_DB:-hafzatech_central_test}"
VENUE_RESTORE="${VENUE_RESTORE:-venue_restore_test}"
CENTRAL_RESTORE="${CENTRAL_RESTORE:-central_restore_test}"
dropdb -h "$HOST" -U "$USER" --if-exists "$VENUE_RESTORE"
dropdb -h "$HOST" -U "$USER" --if-exists "$CENTRAL_RESTORE"
createdb -h "$HOST" -U "$USER" "$VENUE_RESTORE"
createdb -h "$HOST" -U "$USER" "$CENTRAL_RESTORE"
pg_dump -h "$HOST" -U "$USER" --format=custom --file=/tmp/venuedesk.dump "$VENUE_DB"
pg_dump -h "$HOST" -U "$USER" --format=custom --file=/tmp/central.dump "$CENTRAL_DB"
pg_restore -h "$HOST" -U "$USER" --no-owner --dbname="$VENUE_RESTORE" /tmp/venuedesk.dump
pg_restore -h "$HOST" -U "$USER" --no-owner --dbname="$CENTRAL_RESTORE" /tmp/central.dump
check() {
  local db="$1" sql="$2" expected="$3" label="$4"
  local actual
  actual="$(psql -h "$HOST" -U "$USER" -d "$db" -tAc "$sql" | tr -d '[:space:]')"
  if [ "$actual" != "$expected" ]; then echo "FAIL $label expected=$expected actual=$actual"; exit 2; fi
  echo "PASS $label=$actual"
}
venue_counts="select (select count(*) from venue_reservations)||':'||(select count(*) from venue_invoices)||':'||(select count(*) from finance_journals)||':'||(select count(*) from hall_inventory_positions)||':'||(select count(*) from audit_events)"
central_counts="select (select count(*) from vendor_support_tickets)||':'||(select count(*) from vendor_support_messages)||':'||(select count(*) from central_paid_license_revisions)"
v_before="$(psql -h "$HOST" -U "$USER" -d "$VENUE_DB" -tAc "$venue_counts" | tr -d '[:space:]')"
c_before="$(psql -h "$HOST" -U "$USER" -d "$CENTRAL_DB" -tAc "$central_counts" | tr -d '[:space:]')"
v_after="$(psql -h "$HOST" -U "$USER" -d "$VENUE_RESTORE" -tAc "$venue_counts" | tr -d '[:space:]')"
c_after="$(psql -h "$HOST" -U "$USER" -d "$CENTRAL_RESTORE" -tAc "$central_counts" | tr -d '[:space:]')"
[ "$v_before" = "$v_after" ] || { echo "FAIL venue restore $v_before != $v_after"; exit 2; }
[ "$c_before" = "$c_after" ] || { echo "FAIL central restore $c_before != $c_after"; exit 2; }
echo "PASS: VenueDesk restore counts $v_before"
echo "PASS: Central restore counts $c_before"
value_hash_venue="select md5(coalesce(string_agg(id::text||':'||status||':'||event_date::text,',' order by id),'')) from venue_reservations; select md5(coalesce(string_agg(id::text||':'||invoice_number||':'||total_minor::text,',' order by id),'')) from venue_invoices; select md5(coalesce(string_agg(id::text||':'||entry_type||':'||amount_minor::text,',' order by id),'')) from finance_journals; select md5(coalesce(string_agg(item_id::text||':'||owned_usable::text||':'||revision::text,',' order by item_id),'')) from hall_inventory_positions;"
value_hash_central="select md5(coalesce(string_agg(id::text||':'||ticket_number::text||':'||client_ticket_id::text,',' order by id),'')) from vendor_support_tickets; select md5(coalesce(string_agg(id::text||':'||revision::text||':'||state,',' order by id),'')) from central_paid_license_revisions;"
vhash_before="$(psql -h "$HOST" -U "$USER" -d "$VENUE_DB" -tAc "$value_hash_venue" | tr -d '[:space:]')"
chash_before="$(psql -h "$HOST" -U "$USER" -d "$CENTRAL_DB" -tAc "$value_hash_central" | tr -d '[:space:]')"
vhash_after="$(psql -h "$HOST" -U "$USER" -d "$VENUE_RESTORE" -tAc "$value_hash_venue" | tr -d '[:space:]')"
chash_after="$(psql -h "$HOST" -U "$USER" -d "$CENTRAL_RESTORE" -tAc "$value_hash_central" | tr -d '[:space:]')"
[ "$vhash_before" = "$vhash_after" ] || { echo "FAIL venue critical values differ"; exit 2; }
[ "$chash_before" = "$chash_after" ] || { echo "FAIL central critical values differ"; exit 2; }
echo "PASS: restored critical VenueDesk and Central values match"
echo "PASS: isolated backup and restore acceptance"
