# Zargul Silver Marquee — Consolidated Acceptance Register

**Verified code SHA:** `1e397437925bd443530c99b1769b959546ef4df5`  
**CI run:** [46440432211](https://github.com/yasirskhan/Zargul-Silver-Marquee/actions/runs/46440432211) — all eight jobs SUCCESS  
**Branch:** `chatgpt/phase0-foundation`  
**Updated by:** documentation commit following the verified code SHA

## Passed — automated in CI

| Area | Result |
|---|---|
| Eight-job CI | PASS — laravel-postgres, authenticated-panel-e2e, central-postgres, central-browser-e2e, licensing-postgres, web012-integration, editor-browser-e2e, prototype-checks |
| Two-application licensing HTTP | PASS — signed grant, receipt, activation, licensed=true |
| Two-application Support HTTP | PASS — delivery, agent reply, signed pull, inbox |
| Duplicate Support send/pull | PASS — idle send, no duplicate inbox row |
| HTTP identity negative tests | PASS — replay, tampered signature, independently signed wrong customer and wrong installation |
| Backup/restore | PASS — row counts and critical VenueDesk/Central values match |
| All eight public CMS pages | PASS — publication regression, 24 assertions |
| Public pages at 1280/768/360 | PASS — 27/27 HTTP 200, no horizontal overflow |
| VenueDesk all modules at 1280/768/360 | PASS — 48/48 HTTP 200, no horizontal overflow |
| Central screens at 1280/768/360 | PASS — responsive assertions restored and green |
| Central Billing Officer / License Officer | PASS — real password + TOTP, scoped access, forged CSRF/customer/installation denial |
| Active Manager session revocation | PASS — immediate 403 after Owner revocation |
| Inventory Linux concurrency suite | PASS — pcntl two-process tests in laravel-postgres |
| Tenant isolation/forged identifiers | PASS — 12 tests, 64 assertions |
| License warning/grace/expiry policy | PASS — exact 15-day boundary |
| Support under expired license | PASS — HTTP 200 |
| Public maintenance under grace/expiry | PASS — HTTP 503, restored to 200 |

## Passed — manual isolated acceptance

- Fresh wizard on `zargul_fresh_acceptance`:
  - status `completed`;
  - revision 11;
  - completed at `2026-11-29 04:48:28-05`.
- Public Home, all secondary pages, booking, finance, inventory, staff, licensing and Support on the accepted installation.
- Central paid revision 1 activation and future-dated revision 2 renewal.
- HAFZATECH ticket HAF-00000005 and signed reply.

## Not complete

| Requirement | State |
|---|---|
| Fresh-install downstream workflows on the new database | NOT COMPLETE — wizard completed, but booking/Finance/Inventory/Staff/licensing/Support were not re-executed there |
| Committed automated fresh-install journey | NOT COMPLETE |
| Grant/receipt tampering and stale revision through every HTTP boundary | PARTIAL — service-level coverage plus identity HTTP negatives |
| Central screenshots committed to repository | NOT COMMITTED — uploaded as CI artifact |
| Production DNS/TLS, KMS/HSM custody, real settlement | EXTERNAL PREREQUISITE |
| Production deployment | NOT AUTHORIZED |

## Security position

- Production signing, real settlement and deployment remain disabled.
- Test-only Central routes require explicit test configuration and `_test` database.
- Test signing keys and fixture scripts remain isolated and guarded.
- No MFA, tenant, financial, inventory or release control was weakened.
- Central tables now fit at 1280/768/360 with real overflow assertions, not page-level clipping.

## Release determination

**FAIL: RELEASE ACCEPTANCE INCOMPLETE** — the only remaining locally actionable product gap is the automated fresh-install downstream journey. All other automated and manual acceptance listed above is green on the verified code SHA.
