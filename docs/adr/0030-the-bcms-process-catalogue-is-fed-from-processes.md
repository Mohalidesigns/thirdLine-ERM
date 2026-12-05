# ADR 0030 — The BCMS process catalogue is fed from Processes

**Status:** Accepted · **Date:** 2026-12-05 · **Phase:** BCMS × ERM Processes (ADR 0028 follow-up)
**Requested by:** the user, 2026-12-05: "The Process catalogue in the Business Continuity should feed from the Processes where all processes are created and grouped."
**Amends:** ADR 0028 ("does NOT touch any `bcms_*` table") and ADR 0001 Decision 4 (the overlay), narrowly — see Decision 2.
**Consumers:** backend-engineer · frontend-engineer · qa-engineer · code-reviewer · BCMS track · RCSA v2 track (regression boundary)

## Context

`business_processes` (the Processes module, ADR 0028: groups → processes → sub-processes)
and `bcms_processes` (the BCMS catalogue) were two lists. The overlay column
`bcms_processes.business_process_id` existed (ADR 0001) but nothing filled it: the BCMS
catalogue was populated only by its spreadsheet import, so the same process was typed
twice and drifted. The BIA, strategies, plans, RACI and exercises all bind to
`bcms_processes.id`, so that table cannot be replaced by `business_processes`.

The user settled two questions on 2026-12-05:

1. **Every process, automatically** — every active process and sub-process in Processes
   appears in the BCMS catalogue; processes are created only in Processes.
2. **BCMS-only rows are given a home in Processes** — existing catalogue rows that match
   nothing in Processes are created there and linked, so nothing that binds to them is lost.

## Decisions

1. **No schema change.** `bcms_processes` stays the overlay; `business_process_id` is now
   always filled. The process group is read through `businessProcess.processGroup`.
2. **Ownership of columns.** Mirrored from Processes, written only by
   `App\Services\Bcms\ProcessFeedService`: `code`, `name`, `description`,
   `business_unit_id`, `owner_id`, `parent_process_id`, and `status` (only to and from
   `retired`). Owned by BCMS, never written by the feed: `category`, `criticality_tier`,
   `is_critical_service`, `critical_service_justification`, `regulatory_flags`, RACI.
   ADR 0028's rule survives in its intent: Processes never writes a BCM judgement.
3. **The feed is an Eloquent observer** on `BusinessProcess` (`saved`, `deleted`,
   `restored`), because Processes is written from several places (Process module, RCSA
   universe, Entity Scoping, the legacy-entity migration). It implements
   `ShouldHandleEventsAfterCommit`: a database error caught inside the caller's
   transaction would roll it back on the server (MariaDB/MySQL deadlock) or abort it
   (Postgres), so the mirror runs only once the Processes write has committed. A failed
   mirror is reported and never fails the Processes write; `bcms:sync-processes`
   reconciles.
4. **Retire, never delete.** A process deactivated or deleted in Processes sets the overlay
   to `retired`; the row and everything bound to it stay. Reactivation sets it back to
   `active`. A retired process that never had an overlay is not added.
5. **Adoption by code.** A source process with no overlay adopts an unlinked catalogue row
   carrying its code instead of creating a second one. If another overlay already holds the
   code (unique per organisation, soft-deleted rows included), the new overlay's code is
   suffixed `-BP<id>`.
6. **Backfill.** `bcms:sync-processes` (dry run by default, `--apply` to write) links each
   unlinked row to the live Processes record with its code, otherwise creates one (parent
   first; BCMS grandchildren hang off the top-level ancestor because Processes is two levels
   deep; a code longer than the 20-character `business_processes.code` column, or held by a
   deleted process, is replaced by the next generated `PRC-`/`SUB-` code on both sides), and
   then mirrors the whole organisation. Each created Processes record writes a
   `process_created` row to `risk_audit_trails`; every catalogue change writes
   `bcms_audit_logs`. A generated code is checked against both tables, so the rename
   cannot hit `unique(organization_id, code)`. It is idempotent and runs on every deploy
   (`scripts/deploy.sh`); one organisation's failure is reported and the others still run,
   and a failure of the step never stops the deploy.
7. **BCMS cannot create a process.** `bcms.processes.store` is removed;
   `bcms.processes.update` and the spreadsheet import accept only the BCMS-owned columns.
   The import refuses a code that is not in the catalogue and points the user to Processes.
   The export keeps all twelve columns so a file still reads on its own; the identity
   columns are ignored on the way back in.

## Consequences

- **Rows linked before the feed are rewritten on the first `--apply`.** The old form and
  import let a BCMS row link to a Processes record with a different code, unit or owner.
  The first sync replaces those with the Processes values, and `business_unit_id` decides
  who can see the row (`visibleTo`). The dry run (`bcms:sync-processes` without `--apply`)
  lists every such change, calls out unit changes, links onto a retired Processes record,
  and Processes records linked from more than one catalogue row (only the first is kept in
  step; there is no unique index on `business_process_id`). **The owner reads the dry run
  against production before the first deploy that carries this change.**
- The observer writes `bcms_processes` rows whatever `features.bcms` says. This is
  intended: the catalogue is ready the moment BCMS is switched on, and nothing outside BCMS
  reads it. `bcms:sync-processes`, like every `bcms:` command, does nothing while the module
  is off (`BcmsCommandsRespectFeatureFlagTest`); run it once after switching BCMS on, or let
  the next deploy run it.

- The catalogue screen gains a Process group column and filter, a "Manage in Processes"
  action and a link from each row to its Processes record.
- Tests and seeders that create a `BusinessProcess` now also create a `bcms_processes` row.
- MariaDB 10.4 ∩ MySQL 8: query builder only, no raw SQL, no JSON functions.
