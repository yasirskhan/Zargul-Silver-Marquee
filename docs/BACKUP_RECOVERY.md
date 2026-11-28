# Zargul Silver Marquee — Backup and Recovery

## Databases

Back up both PostgreSQL databases independently:

```bash
pg_dump --format=custom --file=/backups/venuedesk-$(date +%F).dump venuedesk
pg_dump --format=custom --file=/backups/central-$(date +%F).dump hafzatech_central
```

Keep Central backups in separate custody from VenueDesk tenant backups. Financial journals, audit events, stock movement ledgers and signed license caches must remain immutable after restore.

## Application files

Back up:

- `backend/.env`
- `backend/storage/app/` (published media and encrypted license cache material)
- approved signing-key custody outside the repository
- reverse-proxy TLS configuration

Never back up private signing keys into the application database or repository.

## Restore

```bash
pg_restore --clean --if-exists --no-owner --dbname=venuedesk /backups/venuedesk.dump
pg_restore --clean --if-exists --no-owner --dbname=hafzatech_central /backups/central.dump
cd backend
php artisan migrate --force
php artisan optimize:clear
php artisan optimize
```

After restore:

1. Verify `installation_wizard_states.status = completed`.
2. Verify `websites`, `site_pages.published_revision_id`, branding publication, reservations, invoices, payments and finance journals.
3. Verify the signed license cache revision and `last_online_verified_at`.
4. Verify Support outbox/inbox and audit continuity.
5. Run the focused acceptance suites before re-enabling public or Central gates.

## Recovery checks

- Do not re-run the installer against a restored completed installation.
- Do not delete financial or inventory audit rows to resolve a mismatch.
- If a signed revision is missing, re-deliver from Central; do not fabricate a local cache row.
- If Support delivery is unavailable, queued local tickets remain visible and are not marked sent.

## Retention

Retain database dumps, signing audit records and Support delivery audit according to the operator retention policy. Encrypted support bodies require the isolated Central support key; losing it makes stored replies unrecoverable by design.
