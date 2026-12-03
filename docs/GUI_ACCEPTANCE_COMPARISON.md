# Zargul GUI acceptance comparison

Reference: `docs/approved-gui-mock/dist`, approved 2026-11-15 mock.

## Current evidence

Inherited `c6c5587`, run `46682700740`: five failed application/test jobs.
The visual report job succeeded in generating a report; that did not accept
the application or establish complete mock parity.

Repair `0a7d426`, run `47032889303`: legal-page parser and visible Hall
Photography heading fixed. Published Privacy/Terms regression added.
Fresh installation subsequently exposed an MFA submission timing failure;
the current batch handles both the actual auto-submit and verification button.

## Implementation and required verification

| Area | Current implementation | Acceptance still required |
|---|---|---|
| Public Website | Shared forest/gold styles and route-specific visible sections; real CMS publication and booking | Every page and booking step compared against approved mock at 1280, 768 and 360 |
| VenueDesk controls | Reversed selectors repaired; 45 primary actions explicitly styled; live computed-style audit | Exact new SHA full browser and PostgreSQL jobs |
| Hall Photography | Approved authenticated thumbnails in selectable media cards; existing audited save | Thumbnail byte decode, saved selection and tenant denial in full browser run |
| Central customers | Authorized search and accessible scrollable directory table | Three-width directory and installation captures plus foreign-customer denial |
| Other VenueDesk/Central screens | Existing functional services and interfaces | All screen-specific fields, buttons, dialogs and layouts reconciled |
| Visual report | Correct direct directory and installation screenshot mapping | Missing/non-equivalent screens remain explicit; human visual comparison pending |

## Limits

HTTP 200, no overflow, computed styles and screenshot pairs establish only their
specific checks. They do not establish full visual or interaction parity.
The report must not count a different consolidated module as the approved screen.

Artifact download is currently unavailable in this session: local transfer
cannot resolve the download host; browser download authority was denied.
No security check was bypassed. Full visual acceptance remains OPEN.
No production deployment or real settlement.
