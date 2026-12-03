# Zargul GUI implementation and acceptance

Repository: `yasirskhan/Zargul-Silver-Marquee`.
Only branch: `chatgpt/phase0-foundation`.
Checkpoint: 2026-12-03 UTC. This session is the single active writer.
Previous handoff preserved verbatim in
`docs/handoffs/AI_HANDOFF_before_gui_repair_2026-12-03.md`.

## Current owner assignment

Check the actual GUI status and finish matching the approved mock across the
Public Website, VenueDesk and HAFZATECH Central, including controls and layouts.
Continue in this same chat. No mode switch, new branch, deployment or settlement.

## Verified observation and repaired source

The inherited HEAD was `c6c55877396dfd507d46a1485b776f33edbc6723`.
Its run `46682700740` finished with FIVE failed jobs, not queued:
licensing-postgres, laravel-postgres, fresh-install-acceptance,
authenticated-panel-e2e and web012-integration.

Source `0a7d426fecaf92d36040e75692cf733ac442aa9e` fixes unescaped
apostrophes in SitePublishedHtmlService and the hidden-sidebar Hall Photography
test selector. It adds real published Privacy/Terms rendering regression.
Its run `47032889303` passed licensing, Central backend/browser, prototype,
editor and WEB-012 integration at the observed checkpoint. Fresh installation
then failed waiting for an automatic MFA submit at journey.spec.mjs:73.
Read the live run for the remaining jobs; do not assume global success.

## Current implementation batch

- Fix all 28 reversed `.fi-page .fi-main` selectors so the mock's actual field,
  table and action treatments reach Filament pages.
- Give 45 existing primary buttons the explicit primary style. Operations,
  permissions, approval boundaries, audit and persistence are unchanged.
- Hall Photography now shows private authenticated thumbnails and selection
  cards, with a permission-checked link to the actual CMS media library.
- Central customer directory uses a search form and an accessible, scrollable
  table of permission-filtered results. Add three-width directory/installation
  captures and map them to the actual matching reference screens.
- Live GUI audit checks resolved routes and computed primary/field styles,
  alongside existing HTTP/overflow assertions.
- Fresh-install MFA login handles both genuine automatic submission and the
  actual verification button, with server-side MFA validation preserved.

Local checks: PHP lint for modified PHP sources and Node syntax checks pass.
This batch needs its OWN exact-SHA complete hosted workflow before verification.
Never report source preparation, screenshot capture or report generation as
complete visual parity or operator acceptance.

## Remaining acceptance and tools

All full mock comparisons are OPEN. Existing report deliberately records missing
or non-equivalent screens, including separate renewal/evidence interfaces and
installer/setup/login evidence. Read docs/GUI_COMPLETION_CHECKLIST.md and the
generated report; do not erase gaps merely by aliasing to another screen.

GitHub connector reads/writes/CI are available. Local git clone failed with
Could not resolve host github.com. GUI evidence artifact retrieval returns
a ZIP file reference, but local transfer DNS fails. Browser download was denied
because download authority/origin context was unavailable. Do not bypass that
security check. Screenshot availability is not visual review.

## Continue

Inspect every job and failed log for the exact current branch SHA. Fix actual
failures, run complete hosted verification, then continue unblocked GUI work.
Keep one writer, recheck live HEAD, expected_sha and force=false. Preserve all
approved requirements, MFA, tenant/hall isolation, immutable finance/inventory
audit and production release gates. No production activation.
