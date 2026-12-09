# Claude Code Task — Vantage ERM: One Process Library feeding RCSA and BCM

**Repo:** `riskerm` (Laravel 12 + Livewire 3 + Alpine). App: risk.atherislimited.com, local 127.0.0.1:8000.
**Rules for this task**
- Work locally. Do **not** commit or push. I review and approve before any commit.
- One phase at a time. After each phase, stop and report: what you found, what you changed, the test results, and any open questions.
- Check every assumption in this brief against the code before you act on it. Where the code disagrees with this brief, the code wins. Say so in your report.
- Do not break the existing test suite. Add characterisation tests before you change any service that RCSA or BCM depend on.

---

## 1. What I saw in the live test (6 Dec 2026)

Test: I created a new top-level process in **Processes → Process Catalogue → New Process** (`/risk/processes/create`), then looked for it in RCSA and in Business Continuity.

| Field | Value entered |
|---|---|
| Name | Cheque Clearing & Settlement (Flow Test) |
| Code | left blank, so the system generated **PRC-0001** |
| Process Group | PG-003 — Payments, Treasury & Finance |
| Department / BU | Operations (id 17, code BU-OP) |
| Owner | System Administrator (user id 1) |
| ERM Criticality | High |
| Saved record id | **59** (the value in the RCSA process picker) |

### Finding 1: RCSA picks the process up ✅
- **RCSA → Universe → Add Risk → Placement**: with Business Unit = `BU-OP — Operations`, the Process dropdown lists `59 | Cheque Clearing & Settlement (Flow Test)` next to `44 | ATM & POS Channel Operations`.
- The Process dropdown is filtered by business unit. The RCSA Universe grid lists **risks**, so a process with no risks never appears in it. That is acceptable, but see Finding 6.
- I cancelled the drawer, so no risk was saved.

### Finding 2: Business Continuity → Process Catalogue does NOT pick it up ❌ (main defect)
- Page: `/risk/bcms/processes`. Searching "Cheque" returns only the old `BCP-CLEAR — Cheque clearing and collections`. Searching "PRC" returns "No processes match".
- The BCM catalogue shows **50 active processes**. The ERM catalogue shows **57 processes, 1 sub-process**.
- BCM records use a separate code series (`BCP-*`), carry their own fields (Tier 1–4, Owner, Accountable, critical-service flag), and the page has its own **Import** button.
- The page text says *"Everything downstream — the BIA, the calendar, the plans — binds to this list."* So any process created in the ERM library never reaches the BIA, strategies or plans.
- **Conclusion (verify in code):** BCM has its own process table and does not reference the ERM process table. That makes two sources of truth.

### Finding 3: The same process exists twice under different names and owners
Examples to check: ERM `BP-CH-ATM — ATM & POS Channel Operations` against BCM `BCP-ATM — ATM network operation and cash replenishment`; the new ERM cheque process against BCM `BCP-CLEAR`. Business units also differ for the same activity. For example, BCM has ATM under *Information Technology*, while ERM has it under *Operations*.

### Finding 4: The auto-generated process code restarts at PRC-0001
57 processes already exist, but the new one received **PRC-0001**. The generator seems to count only `PRC-`-prefixed codes and ignores the existing `BP-CH-*` codes. Check that:
- there is a unique constraint on `(tenant, code)`;
- the generator is concurrency-safe (there is a known flaky `ReferenceCodeConcurrencyTest`; check whether it is related);
- the series and prefix are a tenant setting, not hard-coded.

### Finding 5: Saving is slow
After clicking **Create Process**, the button showed "Saving…" for about **8 seconds**. Profile the request: look for synchronous listeners, notifications, object-graph rebuilds, audit writes and N+1 queries. Move anything that does not need to be synchronous onto a queue.

### Finding 6: RCSA risk placement gaps to check
- The Process dropdown filters by business unit. Find out what happens to a process saved as **"Enterprise / Cross-Departmental"** (the default department). It may be impossible to select under any BU. If so, either show it under every BU or add an "Enterprise" option.
- The Add Risk drawer shows **"Systems: No systems registered yet."** Systems and dependencies should come from the process library (see §2). Find out where this list is read from.
- Check whether the process names in the seeded RCSA risks ("Loan Origination & Disbursement", "Payment Processing", "Customer Onboarding & KYC", …) are foreign keys to the ERM process table or free text. If free text, they are a third copy.

---

## 2. Target design: one process library, used by every module

This is the agreed principle: **a process is created once, in the Process Library, and every module references it.** No module keeps its own copy of process identity.

### 2.1 Process Library (`/risk/processes`): the master record
The library owns these fields: id, code, name, hierarchy (top-level process → sub-process, APQC PCF code), process group, department/BU, process owner, description, status (active/deactivated), ERM criticality, and **dependencies**: IT systems/applications, third parties/vendors (link to TPRM vendors), key roles/personnel, facilities/locations, and upstream/downstream processes.

Other modules **read** these fields. They never copy them. If the owner, name or BU changes in the library, the change shows up in RCSA and BCM at once.

### 2.2 RCSA: extension by reference
- Risks reference `process_id` (and optionally `sub_process_id`). They never hold a free-text process name.
- RCSA adds its own data: risks mapped to process steps, linked controls, inherent rating, control effectiveness, residual rating, and action plans.
- Owner sync: the risk owner **defaults** to the process owner when the risk is created. Later changes to the process owner must **not** overwrite a risk owner that someone set on purpose. Raise a notification or flag "process owner changed — review risk ownership" instead.
- Deactivating a process with live risks needs a guard: warn, and require the risks to be reassigned or retired first.

### 2.3 BCM: extension by reference, with a triage step
- Replace BCM's standalone process identity with a **BCM profile** linked one-to-one to the library process. A suggested shape is `bcms_process_profiles` with `process_id` as a unique FK. Use whatever naming fits the codebase.
- The BCM profile holds only BCM data: in-BCM-scope flag, triage status, tier (1–4), critical-service designation, accountable person (BCM role, separate from the process owner), BIA results (impact over time: financial, reputational, regulatory, customer), **MTPD, RTO, RPO**, minimum resources, and links to strategies, plans and exercises.
- Name, code, BU, owner and dependencies are **read from the library**. Remove these columns from BCM, or make them read-only mirrors with a clear deprecation note.
- **Flow:**
  1. A new library process automatically gets a BCM profile with status **"Pending triage"**. Do this through a model observer or domain event, idempotently. It appears in the BCM catalogue at once.
  2. BCM triage / BIA screening decides whether the process is in scope.
  3. A process whose BIA shows a long tolerable outage (for example, RTO beyond 2 weeks) can be **deprioritised or archived in BCM only**. It stays in the library and in RCSA. Archiving never deletes the library record.
  4. Only processes with a critical-service designation or a qualifying tier go on to full Business Continuity Plans.
- **Keep two criticalities separate.** ERM criticality (qualitative, in the library) and BCM critical-service status / tier (set by the BIA) are different things. The UI already says this; keep it that way. If you want, the BIA can *suggest* an ERM criticality update, but it never overwrites it silently.
- The BCM catalogue **Import** must stop creating standalone processes. Either import into the library (and therefore create profiles), or import only BCM attributes against existing library codes.

### 2.4 Other consumers to check
Look for anything else that keeps its own process list or free-text process names: Risk Register, KRIs, Loss Events (CBN ORMS taxonomy), Issues/Actions, Audit, TPRM, Scoping, the object graph, and dashboards/Business HQ widgets. List them. Fix only what this task needs, and propose the rest.

---

## 3. Phased work plan

### Phase 0: Investigate and report (no code changes)
1. Map the schema: ERM process table(s), sub-process handling, the BCM process table, and every table holding `process_id` or a process name/text column.
2. For each module (RCSA, Risk Register, BCM catalogue, BIA, strategies, plans, exercises, calendar, KRI, Loss Events, TPRM, dashboards, object graph), record whether it reads the library by FK, keeps its own copy, or uses free text.
3. Confirm or correct Findings 1–6, with file paths and line references.
4. Produce a **reconciliation report** of the 57 ERM processes against the 50 BCM processes: likely matches (by name similarity, BU and keywords), BCM-only records, and ERM-only records. **Do not merge anything.** The report is for my review.
5. Propose the migration approach and list the decisions you need from me.
**Stop and report.**

### Phase 1: Quick fixes (low risk)
- Process code generator (Finding 4): next number across all existing codes, a unique constraint, concurrency safety, prefix from tenant settings. Add tests.
- Save performance (Finding 5): profile, fix, and report the before/after timings.
- The cross-departmental process visibility gap in the RCSA picker (Finding 6), if confirmed.
**Stop and report.**

### Phase 2: BCM linked to the library
- Migration creating the BCM profile table with an FK to the library process. Keep the existing BCM table read-only until Phase 3.
- Observer/event: process created → BCM profile "Pending triage". Process deactivated → BCM profile flagged. Process changed → nothing copied, because BCM reads the library live.
- The BCM catalogue (`/risk/bcms/processes`) reads library processes joined to BCM profiles. Add filters: triage status, tier, critical service, in scope/archived, "nobody accountable".
- Add a BCM-only archive/deprioritise action, with a reason and an audit trail.
- Repoint the BIA, strategies, plans, exercises and calendar to the profile/library id.
- Change the BCM Import as described in §2.3.
**Stop and report.**

### Phase 3: Data migration (only after I approve the reconciliation report)
- Use my approved mapping: matched BCM records attach their BCM attributes to the library process; BCM-only records become new library processes (with a profile); ERM-only records get a "Pending triage" profile.
- Every BIA, plan, exercise and other downstream record must keep its links. Make the migration reversible, with a dry-run mode that writes a CSV of the changes it would make.
- Retire the old BCM process table (or mark it deprecated) once nothing reads from it.
**Stop and report.**

### Phase 4: RCSA hardening
- Risks reference the process by FK only; migrate any free-text process names using an approved mapping.
- Owner default and change-notification behaviour (§2.2).
- The deactivation guard for processes with live risks or BCM plans.
- The Systems/dependencies list in the Add Risk drawer is read from the library dependencies.

---

## 4. Acceptance tests (automated and manual)
1. Create a process in the library. Without any further step, it appears **in the BCM catalogue as "Pending triage"** and **in the RCSA Add Risk process picker** under its BU.
2. Change the process name and owner in the library. The BCM catalogue and the RCSA risk views show the new values; a manually set RCSA risk owner is unchanged, and a review notification is raised.
3. Archive the process in BCM. It stays active in the library and selectable in RCSA.
4. Deactivating a process with live risks or BCM plans is blocked or warned, as specified.
5. Two processes created at the same moment get unique, sequential codes that do not clash with existing codes.
6. Creating a process takes under 1 second on the demo tenant. Report the actual time.
7. The process counts in the ERM catalogue and the BCM catalogue (in-scope + pending + archived) are equal.
8. The full existing test suite stays green, and the protected services (RegulatoryThresholdService, LossEvent, MonteCarloService, ControlEffectivenessService) are untouched or covered by characterisation tests.

## 5. Clean-up
The test record **PRC-0001 "Cheque Clearing & Settlement (Flow Test)" (id 59)** is still in the live tenant. You may use it locally for the tests. Do not delete production data. I will deactivate it myself.
