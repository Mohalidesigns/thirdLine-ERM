# POC run — Risk Management criteria (first pass), 2026-12-09

Source: `docs/GRC-POC-Criteria-4-Risk-Management.md` (357 scenarios, ERM-01 → ERM-13).
Run against the local stack (`riskerm` preview, port 8123, DB `risk`), signed in as `admin@risk.test` (super-admin).

**How each row was judged.** **H** = run end-to-end in the browser. **S** = the screen and the data
behind it were inspected (Inertia props), but the scenario was not run with POC test data.
**C** = code or database only. Grades from S/C evidence are first-pass. Confirm them hands-on
before scoring day.

Legend: ✅ supported · 🟡 partial / needs configuration or a demo path · ❌ not in the product · ❔ not tested

## Scorecard

| Section | Rows | ✅ | 🟡 | ❌ | ❔ |
|---|---|---|---|---|---|
| 5.1 Enterprise Risk Register (ERM-01) | 24 | 2 | 15 | 6 | 1 |
| 5.2 Identification & Scoring (ERM-02) | 23 | 7 | 12 | 4 | 0 |
| 5.3 KRI Management (ERM-03) | 24 | 4 | 12 | 7 | 1 |
| 5.4 Treatment & Mitigation (ERM-04) | 23 | 4 | 12 | 6 | 1 |
| 5.5 Appetite & Tolerance (ERM-05) | 22 | 3 | 13 | 5 | 1 |
| 5.6 Reporting & Dashboards (ERM-06) | 24 | 6 | 9 | 7 | 2 |
| 5.7 Acceptance & Escalation (ERM-07) | 22 | 3 | 9 | 10 | 0 |
| 5.8 RCSA (ERM-08) | 26 | 14 | 8 | 3 | 1 |
| 5.9 BIA (ERM-09) | 20 | 13 | 7 | 0 | 0 |
| A. Incident & Loss (ERM-10) | 42 | 11 | 16 | 15 | 0 |
| B. Scenario Modelling (ERM-11) | 23 | 10 | 9 | 4 | 0 |
| C. User Access (ERM-12) | 24 | 3 | 8 | 12 | 1 |
| **D. Product/Project Risk Assessment (ERM-13)** | **60** | 0 | 0 | **60** | 0 |
| **Total** | **357** | **80** | **130** | **139** | **8** |

Without section D: 80 ✅ / 130 🟡 / 79 ❌ / 8 ❔ across 297 rows.

## Hands-on results (H)

| Ref | What was done | Result |
|---|---|---|
| ERM-01.01 | Created a risk → **RK-2026-0027** | ✅ ID generated automatically, risk appears in the register, the register filters by category, status, rating, unit and residual L/I |
| ERM-01.16 / 13.08-style | Submitted the form with only a title | ✅ Blocked, with one message per missing mandatory field (description, category, unit, owner, likelihood, four impacts) |
| ERM-01.07 | New risk lifecycle | 🟡 A configurable Risk lifecycle exists (`draft>active>dormant>closed` in Admin → Builder → Lifecycles), but the create form saves straight to **Active** and Edit allowed Active → **Closed** directly, with no role check or review state |
| ERM-02.23 | Changed likelihood 3 → 4 with no comment | ❌ Saved. There is no justification field |
| ERM-01.23 | Set the status to Closed with no reason | ❌ Saved. No closure justification, and no approval to re-open |
| ERM-01.04 / 01.08 | Reassigned owner (Adebayo → Emeka) and checked History | 🟡 `risk_audit_trail` stores full old/new JSON, the user and a hash chain, but the History tab shows only "Updated — multiple". No who, no old/new values, no version compare |

The test risk RK-2026-0027 (now Closed) remains in the local DB.

## Row grades

### 5.1 Register (ERM-01.xx)
- ✅ 01 (H), 22 (C: scoped API tokens + `/api/{resource}`)
- 🟡 02 taxonomy tree + Basel/COSO/ISO/CBN frameworks exist, but the risk form picks from a flat category list · 03 metadata builder feeds the risk form `schema` (no fields configured yet; lists/filters/reports not verified) · 04 owner + **Risk Steward** (delegate); no reassignment notification seen · 05 entity/scoping hierarchy + Business HQ · 06 links to controls/KRIs/process/loss events; IT asset + obligation links not on the risk · 07 (H) · 08 (H) · 09 import wizard exists (risks, controls, loss events, issues, KRIs), not run with TD-10 · 10 search/filters/saved views/export; no PDF of the filtered grid verified · 12 Emerging-risk module + `parent_risk_id` · 13 library duplicate check; no register merge · 15 `review_frequency` / `next_review_date` fields; no attestation cycle · 16 (H) entry validation; no completeness report · 18 framework tags on the risk (CBN ORMS, Basel III, NDPA, NFIU, BOFIA, SEC) · 21 entities exist; consolidated vs single-entity view not verified
- ❌ 11 no attachments, comments or @mentions on a risk · 14 no confidential/restricted risk · 17 ID format fixed (`RK-YYYY-NNNN`), no per-department prefix · 19 no register snapshot · 20 no watchers · 23 (H)
- ❔ 24 mobile

### 5.2 Scoring (ERM-02.xx)
- ✅ 07 campaigns · 08 control library, many-to-many + control tests · 09 risk-assessment approval workflow (WP-06) · 10 Analysis → Trends · 12 risk library + 327-KRI bank library · 17 bow-tie screen · 18 TPRM module
- 🟡 01 no simple business-user submission → triage queue · 02 scoring profiles exist, but the risk form hard-codes 1–5 labels and 4 impact dimensions (no *customer*) · 03 profile matrix size configurable; recalculation rule not verified · 04 inherent/control %/residual shown; formula and override not shown · 05 NGN exposure + quantification module; no probability % on the risk · 06 · 11 · 13 profile `impact_aggregation` = max; per-category weights not found · 14 velocity captured (H); effect on ranking not verified · 15 `target_rating` column; no gap view on the risk · 19 delegation exists in TPRM only · 21 AI radar/predictive exist but are **feature-flagged off** (`FEATURE_AI_INTELLIGENCE`, 404)
- ❌ 16 assessor calibration · 20 consensus scoring · 22 rating-driven review frequency · 23 (H)

### 5.3 KRIs (ERM-03.xx)
- ✅ 01 · 03 KRI returns cycle (maker/checker, reminders) · 06 breaches screen · 11 frequencies + overdue returns
- 🟡 02 both directions; per-department thresholds not verified · 04 file import + connectors; schedule not verified · 05 `metric_formula` + FormulaEvaluator · 07 KRI contacts/notices · 08 · 09 · 10 · 12 · 13 forecast service covers residual risk, not KRIs, and is flagged off · 18 threshold re-baselining with approval · 19 · 22
- ❌ 14 anomaly detection · 15 KRI correlation (Analysis → Correlation is shared controls) · 16 AI breach narrative · 17 KRI suggestion · 20 benchmarks · 21 KRI → loss-event drill · 23 AI threshold recommendation
- ❔ 24 mobile

### 5.4 Treatment (ERM-04.xx)
- ✅ 02 treatment plans · 04 treatments dashboard · 09 issues tracker/ageing/export · 11 issue import with source
- 🟡 01 · 03 · 05 issue escalation rules · 06 · 07 issue closure approval with evidence · 10 · 12 AI draft hook (`canDraftWithAi`, currently false) · 16 budget only · 19 My Responsibilities / My Tasks · 20 lessons only on incidents/RCA · 21 ControlEffectivenessService · 23
- ❌ 08 action → control conversion · 14 task dependencies · 15 plan templates · 17 ROI ranking · 18 predictive effectiveness · 22 Jira/Planner sync
- ❔ 13 one plan ↔ many risks

### 5.5 Appetite (ERM-05.xx)
- ✅ 01 statements per category, 8 levels · 11 board report + appetite export · 19 role-bound dashboards
- 🟡 02 · 03 · 04 · 05 · 06 · 07 `aboveAppetite`, `categoriesWithoutStatement` · 09 appetite approval workflow; no versions · 10 scoping cascade · 14 stress testing is capital-based, not appetite · 15 board executive summary is computed, not AI · 17 FX rates exist · 20 · 21
- ❌ 08 waivers (TPRM only) · 12 · 13 · 16 · 18
- ❔ 22 mobile

### 5.6 Reporting (ERM-06.xx)
- ✅ 02 drill-down (heat map, Business HQ) · 03 role-bound dashboards · 05 inherent/residual heat map with movement · 13 dashboard editor + per-user prefs · 21 BCMS dependency/SPOF register · 24 tenant branding
- 🟡 01 four ERM report types plus many module reports; count to 20 not done · 04 custom report generator (sections/filters), not a free field builder with charts · 06 schedules exist in TPRM only · 07 pdf/xlsx/csv, **no PPT** · 08 board-pack sections · 09 · 12 REST API, no BI connector · 16 daily digest · 18
- ❌ 11 snapshots · 14 AI narrative · 15 natural-language query · 17 metric alerts · 19 annotations · 20 data-quality dashboard · 22 report versioning
- ❔ 10 load test, 23 mobile

### 5.7 Acceptance (ERM-07.xx)
- ✅ 03 workflow designer (gateways, versions, publish) · 09 approvals history · 11 return for rework
- 🟡 01 acceptance fields on the risk + "Risk acceptance approval" workflow; no acceptance register screen in ERM (TPRM has one) · 02 · 04 · 05 `acceptance_expires_at` · 07 · 10 · 15 · 21 · 22
- ❌ 06 delegation/out-of-office · 08 committee tagging · 12 · 13 conditional acceptance · 14 · 16 bulk approval · 17 email/mobile one-click · 18 cycle-time analytics · 19 sandbox mode · 20 e-signature

### 5.8 RCSA (ERM-08.xx), the strongest area
- ✅ 01 02 03 04 05 06 07 08 10 11 16 17 21 22
- 🟡 09 · 12 · 13 · 14 questionnaire builder; conditional logic not verified · 15 import template exists; NIBSS form not yet supplied · 18 · 23 shared-control analysis · 26
- ❌ 19 **Word export** · 20 AI suggestions · 25 e-signature
- ❔ 24 mobile

### 5.9 BIA (ERM-09.xx), via BCMS
- ✅ 03 04 05 06 07 08 09 10 13 14 17 18 20
- 🟡 01 02 (template builder / NIBSS reproduction) · 11 · 12 · 15 · 16 · 19

### A. Incident & Loss (ERM-10.xx)
- ✅ 02 09 14 15 17 18 19 21 22 35 40
- 🟡 01 web form only · 03 · 04 · **06 loss-event approval: Reject at `compliance_review` counts as approval (known open defect, owner decision pending)** · 07 · 08 · 11 · 12 · 16 · 20 · 23 · 25 GL code captured, no reconciliation report · 26 · 27 lessons field only · 36 · 41
- ❌ 05 anonymous reporting · 10 · 13 · 24 · 28–34 lessons repository · 37 38 39 · 42

### B. Scenario Modelling (ERM-11.xx)
- ✅ 01 02 03 (Monte Carlo) 08 09 11 15 17 20 22
- 🟡 04 05 06 07 10 16 19 21 23
- ❌ 12 AI scenario generation · 13 reverse stress test · 14 tornado · 18 loss-event → scenario review trigger

### C. User Access (ERM-12.xx)
- ✅ 07 SAML/OIDC SSO + TOTP MFA + SCIM · 10 append-only, hash-chained audit · 17 scoped, revocable API tokens
- 🟡 01 permission catalogue, but **no role editor screen** (no `admin/roles` route) · 02 03 04 graph-scope segregation · 08 · 09 activity log · 12 30-minute idle timeout is hard-coded · 16 time-bound guest access exists for the vendor portal only
- ❌ 05 field masking · 06 SoD role conflicts · 13 access requests · 14 recertification · 15 break-glass · 18 IP allow-list · 19 · 20 · 21 · 22 · 23 · 24
- ❔ 11 hosting/encryption evidence (a document, not a screen)

### D. Product/Project Risk Assessment (ERM-13.01 → 13.60)
❌ **All 60.** There is no PRA module: no routes, models, pages or feature flag. The building blocks it
would reuse do exist (verified): `LlmGateway`, `BiaAiDrafter`, the WP-06 `WorkflowEngine`,
`ReferenceCodeService`, `FileUploadService`, `RiskScoringService` + scoring profiles, the metadata
form builder, `Bcms\Application` and `packages/reporting/DocumentRenderer` (pdf/xlsx only).

## Checking `docs/PRA-MODULE-CLAUDE-CODE-PROMPT.md` against the code

Every file and class the prompt builds on exists, apart from one it already flags:

| Prompt claim | Found |
|---|---|
| LlmGateway, ADR 0015 contract, BiaAiDrafter shape | ✅ |
| WP-06 workflow engine doc, NoFabricatedNumbersTest, ai-number-provenance | ✅ |
| ReferenceCodeService, FileUploadService, RiskScoringService | ✅ |
| Requirement source `plans/pra/source/GRC POC Criteria - 4 Risk Management.md` | ✅ |
| "0030 is the latest ADR" | ✅, so the PRA ADR will be **0031** |
| DocumentRenderer has no docx/pptx; no phpword in composer.json | ✅ correct, the ADR is needed |
| `plans/bcms/BCMS-ORCHESTRATION.md` missing | ✅ still missing; the prompt's §6 stands in for it |
| `features.pra` | not present yet (expected; Phase 1 adds it) |

Gaps the prompt does not cover but should know about:
1. **Word output is shared.** ERM-08.19 (RCSA report in Word) needs the same phpword format as
   ERM-13.47. One ADR, one renderer format, used by both.
2. **E-signature is shared.** ERM-07.20 and ERM-08.25 ask for the same in-app sign-off PRA designs
   for 13.42. Design `pra_signatures` so it can become a module-blind `signatures` table, or
   decide in the ADR that it will not.
3. **AI on this machine.** `LLM_TIMEOUT_SECONDS=20` in `.env` is below the 26–69 s per call the
   prompt cites. The P3 job timeout has to come from its own setting, or every draft times out.
4. **Approval-routing defect.** The loss-event workflow's missing reject edge (ERM-10.06) shows
   what to test in PRA's seeded definition: every approval node needs an explicit reject/return edge.
