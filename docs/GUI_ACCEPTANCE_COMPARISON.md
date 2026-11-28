# Zargul — GUI Acceptance Comparison

Reference: `docs/approved-gui-mock/dist`.

## Public website

| Area | State |
|---|---|
| Header, nav, branding, hero | Implemented and browser-verified |
| Published halls and capacity | Implemented |
| Packages/services/gallery/about/contact | Publisher paths implemented |
| Booking quotation and hold | Browser-verified |
| Confirmation and status | Browser-verified |
| License maintenance response | Verified: HTTP 503 in grace/expiry, restored 200 |
| Responsive 1280/360 | Verified on home and booking |
| 768 tablet | CSS breakpoints present; full three-width screenshot sweep NOT completed |

## VenueDesk Owner/Admin

| Module | State |
|---|---|
| Overview | Present |
| Calendar | Present and billing/operations coverage in browser suite |
| Bookings/reservations | Present, used for confirmed booking |
| Customers | Present |
| Finance review, invoices, receipts | Present, data verified |
| Inventory | Present; catalog, opening, variance and shortage exercised |
| Approvals | Present |
| Staff and permissions | Present; invitation/MFA/revocation exercised |
| Website/CMS | Present; first-page and branding publication exercised |
| Licensing | Present; paid state, warning, grace and expiry observed |
| HAFZATECH Support | Present; ticket and signed reply displayed |
| Audit/settings | Present |
| Responsive 360 mobile overlap | Initial defect fixed by reverting global header hiding; full regression sweep NOT completed |

## HAFZATECH Central

| Area | State |
|---|---|
| Customer/installation directory | Implemented |
| Paid-license preparation/finalization | Services and tests pass |
| Signed grant delivery | Isolated HTTP delivery verified |
| Support ingress/reply queue | Services pass; isolated HTTP reply verified |
| Staff MFA/roles | Service-level tests pass; real Billing/License Officer login acceptance NOT completed |
| Browser portal at 1280/768/360 | Central browser suite passes its covered pages; full mockup comparison NOT completed |

## Unresolved design/acceptance gaps

- full three-width screenshot comparison for every module;
- authenticated Central Billing/License Officer browser flow;
- any visual differences not covered by existing browser assertions.

This document is a comparison register, not a claim of pixel-perfect parity.
