# Zargul Silver Marquee — Consolidated Acceptance Register

**Verified code SHA:** `54db97a`  
**CI run:** `46211998656` — all eight jobs SUCCESS  
**Branch:** `chatgpt/phase0-foundation`

## Passed — automated in CI

| Area | Result |
|---|---|
| Installation wizard and seeded fixtures | PASS |
| Public website and booking browser suite | PASS |
| Owner/Admin authenticated browser suite | PASS |
| Active Manager session revoked by Owner | PASS — immediate 403 |
| Inventory catalog/stocktake/shortage UI | PASS |
| Inventory two-process concurrency suite (Linux `pcntl`) | PASS |
| Central identity enrollment/replay/wrong-customer | PASS |
| Central staff MFA sessions and scoped permissions | PASS |
| Central paid-license preparation / independent settlement | PASS |
| Signed grant tampering and schema rejection | PASS |
| Support ingress replay/idempotency/tenant isolation | PASS |
| Two-application licensing HTTP delivery and activation | PASS |
| Two-application Support delivery and signed reply | PASS |
| Duplicate support send (idle) and no duplicate inbox row | PASS |
| Isolated VenueDesk + Central backup/restore count comparison | PASS |
| Tenant isolation, forged company/hall and disabled-staff tests | PASS — 12 tests, 64 assertions |
| License 15-day warning / grace / expiry policy | PASS |
| Support available under expired license | PASS — HTTP 200 |
| Public site maintenance during grace/expiry | PASS — HTTP 503 |
| Operational license restoration | PASS — HTTP 200 |

## Passed — local browser evidence

- Public Home at 1280/768/360, no horizontal overflow.
- Owner overview, licensing and Support at 1280/768/360.
- Branding publication and first-page CMS creation.
- Confirmed booking, invoice, receipt, deposit and finance journal.
- Support ticket `HAF-00000005` and signed reply display.
- Central signed revision 1 activation and future-dated revision 2 renewal.
- Warning screen text: “Your signed license is within 15 days of expiration.”

## Not fully completed

| Requirement | State |
|---|---|
| Full pixel/mockup comparison of every approved screen at 1280/768/360 | NOT COMPLETE |
| Authenticated Central Billing/License Officer browser portal at all widths | NOT COMPLETE |
| Fresh empty-database end-to-end install through booking/Finance/Inventory/Licensing/Support at this SHA | NOT COMPLETE — earlier fresh wizard evidence exists |
| Production DNS/TLS, KMS/HSM signing custody, real settlement | EXTERNAL PREREQUISITE |
| Production deployment | NOT AUTHORIZED |

## Security position

- Production signing, real settlement and deployment remain disabled.
- Test Central routes require explicit test environment plus `_test` database.
- Test signing keys and fixture scripts remain isolated and guarded.
- Central exception logging is sanitized.
- No test removes MFA, tenant isolation, financial controls or release gates.

## Release determination

**FAIL: RELEASE ACCEPTANCE INCOMPLETE** because the full GUI/mockup width comparison and a true empty-database end-to-end install at this exact SHA are not completed. All automated integration, licensing, Support, security, concurrency and restore checks listed above are green.
