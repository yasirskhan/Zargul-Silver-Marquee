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

## Follow-on read views and regression repairs

Source `7dfacbda1c12e7d4ba2f077527d09aaf3a464cb8`, run `47033780721`,
passed the actual connected fresh-install journey (2.4 minutes), Central
backend/browser, licensing, editor, prototype and WEB-012 integration.
Laravel exposed two inherited GUI regressions: direct template callers lacked
pageIntro, and the homepage route test incorrectly escaped its raw attribute
matcher. The current batch supplies the safe view fallback and corrects the
attribute assertion while retaining all checks.

Separate Central GET screens: customer-scoped /renewals, /invoices,
/payment-evidence and license-scoped /designer-credit. Reuse existing live
session authorization and protected POSTs. The report now pairs those distinct
screens, plus login, rather than mapping consolidated modules as equivalents.
Tests cover real independent roles, foreign-customer denials and GET no-write.

Earlier authenticated run `47032889303` failed at the witnessed external owned
return (phase12-external-out.spec.mjs:115). Its missing success message had no
logged validation diagnosis. Add response/visible-validation diagnostics while
preserving the same actual operation, MFA identities and stock assertions.
Read current exact-SHA results; do not infer that this earlier failure is fixed.

## Complete capture coverage and Central integration corrections

Follow-on source `afb67ea631dc8af7e54df85f6f13dde7714e685c`,
run `47035029011`: Central integration detected the missing public-vhost GET
allowance for the new finite designer route and the removed CSRF proof in the
legacy protected queue form. The current batch fixes the exact allowlist and
retains the protected POST form alongside a link to the new designer workspace.
No generic license GET allowance or mutation-by-GET is introduced.

Fresh-install screenshots now cover first bootstrap, anonymous VenueDesk login
and every setup step at 1280/768/360 using the actual connected installation.
Capture checks reject horizontal overflow and preserve the original viewport.
The visual report consumes those actual fresh-install captures. It does not
infer human visual acceptance from their presence. Screenshot download remains
blocked as recorded above. All application jobs require exact current-SHA CI.

## Acceptance fixture correction

Run `47035480589` reached the actual designer GET and correctly denied an
invoice UUID incorrectly used as a license UUID by the new browser test.
The test now follows the actual authorized queue link. Permissions remain
unchanged. The report also excludes redirected mock routes from its comparable
count, and the public footer uses venue branding instead of a development label.
Full exact-SHA verification and visual review remain required.

## Public page publication binding

The complete authenticated suite for source 7dfacbda ran 19 browser tests
successfully, then the live GUI sweep found seven public pages returning 404 at
all three widths. The setup command selected a different active website created
by the installation wizard and reused company-wide slugs. This batch explicitly
passes the served Phase 10 fixture website ID and scopes page lookup by website.
A real two-website publication regression preserves the first site's published
page while publishing all eight standard pages to the selected second site.

Subsequent fresh-install and Central browser jobs passed. The external-return
diagnostic now follows the actual installation-specific Livewire endpoint;
the original conservation and persistence assertions are retained. All nine
application jobs still require complete verification on this batch's exact SHA.
Full visual acceptance remains open because artifact transfer was denied as
recorded above. Do not equate HTTP/style/overflow checks with exact mock parity.

## Accurate mock installation reference state

The reference harness now sets the approved prototype's own first-run state,
without editing the approved mock. Previously venue/login and venue/setup were
redirected to the signed-in dashboard. Installer/start replaces the prototype-
only scenario chooser as the real installation reference. All ten venue setup
steps now have matching reference and fresh-install captures at three widths.
The report retains resolved-route validation and VISUAL APPROVAL PENDING.

## December 3 payment-settings GUI increment (verification pending)
- Manual bank/cash/QR/Easypaisa/JazzCash/Raast methods now appear as accessible responsive provider cards with clear enabled state, masked-account guidance, and no live provider activation. Owner Livewire regression saves wallet selections and checks revision, audit and providerApiEnabled=false.
- This is a functional layout increment, not full visual parity or production payment acceptance. All other open mock comparisons remain open; complete exact-SHA ten-job CI required.
