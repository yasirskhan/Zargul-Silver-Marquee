# Zargul Silver Marquee — fresh-install acceptance handoff

Repository: `yasirskhan/Zargul-Silver-Marquee`.
Only authorized branch: `chatgpt/phase0-foundation`.
Snapshot: 2026-12-01 UTC. Prior handoff is preserved verbatim in
`docs/handoffs/AI_HANDOFF_before_fresh_install_2026-12-01.md`.

## Current acceptance extension

The expanded owner directive also requires private-evidence purchase receiving,
three independent actors, audited same-total stock correction, real HTTP Staff
permission denials, paid signed renewal continuity and the Owner Support inbox.
The candidate extends the existing single journey with authenticated UI actions
and durable assertions for those operations. It is NOT VERIFIED until its exact
source SHA and all nine hosted jobs pass. The baseline at `806ca9b` has all nine
jobs green in run `46549468376`; its narrower journey alone does not prove these
new assertions. No phase promotion or production activation is authorized.

## Current assignment and implementation

The owner's bounded assignment is the automated connected fresh-install
acceptance test. Do not repeat older status reports or advance unrelated phases.
Do not deploy production or perform real settlement.

Entry point: `bash tests/integration/fresh_install_acceptance.sh`.
Dedicated CI job: `fresh-install-acceptance`.
New test sources: `tests/fresh-install/`; see its README for boundaries.

The runner creates two unused disposable PostgreSQL databases, proves zero
public tables before migrations, rejects reuse, and never calls the browser
seeder, migrate:fresh, reset routes, or old integration suites.
One browser journey creates Owner/password/MFA, obtains a signed Central
license, completes installation, publishes and serves nine pages, books one of
the two wizard-created halls, invokes the real Finance action, invites and
authenticates fresh Staff with email/MFA, posts independently accepted inventory
opening and completes the signed Support round trip.

CMS publication and Inventory operations call the actual authorized services.
Central challenge/registration uses the actual registry and client signature
codec in process; signed license/status delivery and Support use local HTTP.
Production HTTPS enrollment and provider settlement are not claimed.

## Observed passing evidence

Source `1bce9a80179bf0d2987d0b8444f242bcef3bd03a`:
[run 46545948490](https://github.com/yasirskhan/Zargul-Silver-Marquee/actions/runs/46545948490),
fresh job `142296576519` SUCCESS, one test passed in 1.4 minutes.
[Artifact](https://github.com/yasirskhan/Zargul-Silver-Marquee/actions/runs/46545948490/artifacts/15437959236)
contains operation logs, screenshots and `journey.json` with source SHA,
database OIDs, company/installation/hall/record IDs and final completion proof.
Invoice total 20,000,000 minor units; paid 1,000,000; due 19,000,000;
balanced journal and deduplicated retry. Inventory: 20 usable chairs,
different requester/approver, self-approval denied. Support: HAF-00000001,
one signed reply returned to the original installation.

This finalization also preserves plain signed-email query bytes while handling
quoted-printable delivery. Require all nine jobs, including the new fresh job,
on the exact final source SHA before declaring the final candidate verified.
Read live branch HEAD and its Actions result; do not infer global completion
from this earlier fresh-job result.

## Actual failure repaired

BUG-FRESH-20261130-001: unverified Staff were trapped between email verification
and profile/MFA setup. Narrow onboarding middleware fix at `1bce9a8`;
HTTP regression verifies both prompt access and continued MFA protection.
Details are in `docs/ISSUE_AND_BUG_REGISTER.md`.

## Preserve scope and safeguards

One writer; recheck live HEAD/current file blobs before writes.
Publish with expected_sha and force=false. Never touch main, another branch,
property-platform, production switches, real credentials or real settlement.
Keep tenant/hall isolation, MFA, independent approvals, immutable audit and
financial controls. Existing phase/operator/security/restore/provider gates
are preserved in the specifications, roadmap, registers and archived handoff.
