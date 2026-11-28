# Zargul Silver Marquee — Consolidated Acceptance Register

Updated for HEAD `b87e066`. Production deployment remains unauthorized.

## Passed — local isolated acceptance

| Area | Result | Evidence |
|---|---|---|
| Fresh installation wizard | PASS | 10 steps + completion, revision 11 |
| Public Home page | PASS | HTTP 200, published page/branding revisions |
| First-page CMS creation | PASS | regression `owner creates first page…` |
| Owner branding publication | PASS | browser publish, publishing event count 2 |
| Public hall quotation | PASS | Final Hall, 2027-06-12, 50 guests |
| Customer hold and verification | PASS | real public browser flow |
| Synthetic deposit | PASS | HMAC test boundary, exact deposit amount |
| Confirmed booking | PASS | reservation `7ee714ef-…`, confirmation `07032d64-…` |
| Invoice and receipt | PASS | `INV-000000001`, `RCT-000000001` |
| Finance journal | PASS | customer deposit 750,000 minor |
| Inventory catalog and opening stock | PASS | 120 chairs posted, independent approval |
| Stocktake variance | PASS | −10 acknowledged, balance unchanged |
| Shortage write-off | PASS | 5 chairs, independent Admin, revision 3 |
| Support ticket delivery | PASS | HAF-00000005, matching Central UUID |
| Central agent reply | PASS | signed reply pulled, Owner inbox unread |
| Central signed license activation | PASS | revision 1, `licensed=true` |
| Central renewal | PASS | revision 2 stored, existing term preserved |
| License warning boundary | PASS | +16 days false, +15 days true, public open |
| Grace / expiry | PASS | grace maintenance, expired restricted, public 503 |
| Support under expiry | PASS | `/admin/hafzatech-support` HTTP 200 |
| Manager MFA and role denials | PASS | hall inventory 200; staff/finance/approval 403 |
| Manager revocation | PASS | membership inactive, audit event, login denied |

## Passed — automated suites

| Suite | Result |
|---|---|
| Central identity enrollment | PASS |
| Central paid-license preparation | PASS |
| Central signed-grant codec/finalization | PASS |
| Central signed delivery service | PASS — 6 tests, 46 assertions |
| Central Support ingress/reply protocol | PASS |
| Support outbound/reply-pull transport | PASS — 6 tests, 37 assertions |
| Inventory variance preview | PASS — 38 assertions |

## Not accepted / remaining

| Requirement | State |
|---|---|
| Committed two-application licensing and Support integration tests | NOT DONE |
| HTTP tampering/replay/wrong-customer/duplicate integration negatives | NOT DONE |
| Authenticated Central Billing/License Officer sessions | NOT DONE — fixture used trusted workflow flags |
| Authenticated Manager session revoked mid-session | NOT PROVEN |
| Cross-company and unassigned-hall denials | NOT DONE |
| Inventory concurrency/stale-revision negatives | NOT DONE |
| Complete GUI comparison against approved mock | NOT DONE |
| Final eight-job CI on current HEAD | INCOMPLETE |

## CI

- `64978f4` — all eight jobs SUCCESS.
- `ed19c5c` — incomplete when checked.
- `b87e066` — pending/incomplete; do not claim green.

## Release position

The product is **not production-ready** and must not be deployed. Production signing, KMS, settlement provider integration, operator TLS/DNS, and remaining acceptance above are outstanding.
