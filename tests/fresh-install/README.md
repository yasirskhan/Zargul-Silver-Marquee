# Fresh installation acceptance

Run `bash tests/integration/fresh_install_acceptance.sh` with PostgreSQL 16,
PHP 8.3 + the backend Composer dependencies, Node 22 and Playwright Chromium.

The dedicated CI job creates `venue_fresh_acceptance_test` and
`central_fresh_acceptance_test`. Existing databases or evidence cause failure.
Both must have zero public tables before migrations. The journey never calls
the browser seeder, migrate:fresh, database reset endpoints, or old test suites.

One ordered Playwright test:
1. Creates the first Owner through /install, sets a password and enrolls MFA.
2. Exercises Central's registry challenge/registration and client signature codec
   using the same newly created installation identity. Registry registration
   runs in process; the production HTTPS enrollment origin is unchanged.
3. Uses the explicit synthetic Central billing/signer fixture, then delivers
   and verifies its signed license and nonce-bound receipt over local HTTP.
4. Completes and reloads every installation stage through the Owner UI.
5. Publishes branding and all nine pages through authorized CMS services and
   verifies each page through HTTP/browser rendering.
6. Books a wizard-created hall through the customer UI, verifies a synthetic
   deposit, confirms the booking, and invokes the real Owner Finance action.
7. Reconciles the original booking, invoice, deposit, numbered receipt and
   balanced journal; retries conversion without duplicating records.
8. Invites an independent admin through Staff UI, accepts the invitation,
   verifies email, enrolls MFA, and authenticates a new browser session.
9. Invites a hall-limited Manager as the independent receiver and authenticates
   their password/MFA. Real HTTP requests reject Staff management, customer PII,
   Support, and unauthenticated access; only the assigned hall is authorized.
10. Receives twenty chairs through the authenticated Inventory UI: Owner purchase
    request and original supplier file, Manager physical receipt and private
    photograph, third-actor Admin review and stock posting. A physical count of
    nineteen usable and one damaged chair rejects the counter's self-review;
    independent Admin review and condition correction conserve twenty owned
    units. Database proof checks the entire movement chain and audit records.
11. Issues a second paid synthetic Central invoice and signed renewal on the
    same license/installation. HTTP delivery retains the active predecessor,
    schedules revision two, activates it at its paid boundary and deduplicates
    subsequent verification. No cache or installed database is reset.
12. Composes Support in the Owner UI, sends it over HTTP to the same registered Central customer and
    installation, pulls its signed reply, and verifies duplicate prevention. The Owner opens the inbox, reads the
    returned reply and persists an audited read receipt across reload.

CMS publication uses the actual authorized services from a test-only CLI
driver. Installation, customer booking, Finance conversion, Staff invitation,
password/MFA authentication, Inventory receiving/correction and the Owner
Support inbox use authenticated browser sessions. No test route is
needed for this journey. Support uses the actual delivery and pull commands.

The artifact `fresh-install-acceptance-<sha>` contains `journey.json`, operation
logs, browser diagnostics and screenshots. The JSON records database OIDs,
source SHA, company/installation/hall identities, every business record ID and
monetary reconciliation. A final assertion requires every stage and the original
databases and records to remain present. A successful wizard or old integration
suite cannot create that completion marker.

All data, signing keys and settlement evidence are synthetic and confined to the
disposable testing processes. No production deployment or real settlement occurs.
