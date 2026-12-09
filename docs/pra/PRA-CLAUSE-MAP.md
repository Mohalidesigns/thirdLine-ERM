# PRA — Clause map, evidence tests and benchmark

**Module:** Product & Project Risk Assessment (PRA) · **Phase:** PRA-P0 · **Owner:** compliance-analyst
**Requirement set:** `plans/pra/PRA-REQUIREMENTS.md` (ERM-13.01 → ERM-13.60)
**Date:** 2026-12-09 · **Status:** draft for the architect; nothing here is built yet

> **Citation rule.** Each obligation below names the document and the clause, and the source
> table (§1) gives the URL and how far the text was checked. **Primary** means the clause text was
> read in the issuing body's own document. **Secondary** means the clause was taken from legal
> commentary because the primary text could not be retrieved; treat it as needing legal
> confirmation. **Uncited** means no source was found, and the row says
> *"uncited — needs owner/legal confirmation"*. No circular number, section number or URL in this
> file was written from memory.

> **Applicability caveat, before anything else.** The POC client (named in ERM-13.33) is a
> payment-infrastructure operator, not a deposit money bank. The strongest Nigerian text found
> (S1) is addressed to **banks**. Whether it binds the client, or is only best practice for it,
> depends on the client's licence class. That question goes to the owner (Q1). Until it is
> answered, every CBN row is a **benchmark the product supports**, not an obligation the client
> is proven to carry.

---

## 1. Sources

| ID | Document | Clause(s) used | URL | Check |
|---|---|---|---|---|
| S1 | CBN, *Guidance Notes on the Calculation of Capital Requirement for Operational Risk — Basic Indicator Approach and the Standardized Approach* (file "Revised Guidance Notes on Operational Risk", 2015) | §2.2(c), §2.4, §4.2.2(d)–(e) | https://www.cbn.gov.ng/Out/2015/BSD/4.Revised%20Guidance%20Notes%20on%20Operational%20Risk.pdf | **Primary**, read in full |
| S2 | BCBS, *Revisions to the Principles for the Sound Management of Operational Risk* (March 2021) | Principle 6 ¶34–36; Principle 7 ¶38–42 | https://www.bis.org/bcbs/publ/d515.htm (PDF: https://www.bis.org/bcbs/publ/d515.pdf) | **Primary**, pp. 10–13 read |
| S3 | *Nigeria Data Protection Act, 2023* (Act No. 37, Official Gazette No. 119, 1 July 2023) | ss. 24(1)(d), 25(1)–(2), 27(1)(e), 28(1)–(4), 29, 37, 39, 41 | https://ncc.gov.ng/media/801/view | **Primary**, sections read |
| S4 | NDPC, *General Application and Implementation Directive* (GAID) 2025 | Art. 28(3) DPIA list | https://ndpc.gov.ng/wp-content/uploads/2025/07/NDP-ACT-GAID-2025-MARCH-20TH.pdf | Located; Art. 28(3) list taken from S5 (**secondary**) |
| S5 | Legal500/Mondaq, *Navigating the NDPA and the GAID: the requirement for a DPIA* | Reproduces GAID Art. 28(3) | https://www.legal500.com/intelligence/nigeria/privacy/navigating-the-ndpa-and-the-gaid-understanding-the-requirement-for-a-data-privacy-impact-assessment | Secondary, fetched |
| S6 | *Evidence Act 2011*, ss. 84 and 93 | s.84(1),(2),(4); s.93(2),(3) | Commentary: https://www.mondaq.com/nigeria/trials-appeals-compensation/1138936/electronic-and-digital-evidence---admissibility-of-esignatures-in-nigeria-limits-burdens-and-opportunity and https://thenigerialawyer.com/admissibility-of-computer-generated-and-electronic-documents-under-the-nigeria-evidence-act/ | **Secondary.** The primary text could not be fetched (gazette archive 401, WIPO copy 403) |
| S7 | *Cybercrimes (Prohibition, Prevention, etc.) Act 2015*, s.17 | s.17(1)–(2) | https://www.legal500.com/intelligence/nigeria/corporate-commercial-law/electronic-signatures-in-nigeria | Secondary, fetched |
| S8 | *ISO 31000:2018 Risk management — Guidelines* | Clause structure 6.2–6.7 | https://cdn.standards.iteh.ai/samples/65694/7ced163880234659809e5202d306b3a4/ISO-31000-2018.pdf (publisher sample) | Structure and numbering only; the clause body text is paywalled and was not read |
| S9 | CBN circular of 28 March 2023 on licence conversion and re-categorisation (as reported) | no new products or services while an application is pending | https://nairametrics.com/2023/03/29/cbn-bars-banks-seeking-conversion-re-categorization-license-from-expanding | Press report, **secondary** |

**Searched for and not found as primary text** (each marked *uncited* wherever it appears):
- A CBN risk-management or Risk-Based Supervision document with a general new-product-approval
  rule. The 2007 *Guidelines for Individual Risk Elements* circular was found at
  `cbn.gov.ng/OUT/CIRCULARS/BSD/2007/` but returned 404.
- The change-management text in the CBN Risk-Based Cybersecurity Framework 2024 (the PDF returned
  404).
- Any CBN Corporate Governance Guidelines 2023 clause on product approval.
- A BOFIA 2020 section on product approval or record retention.
- A press-reported 2026 CBN fees-and-charges guide that is said to require prior approval for
  products it does not cover. It could not be tied to a primary document.
- The amended text of s.84 and s.93 under the *Evidence (Amendment) Act 2023*. Commentary
  confirms the Act exists and inserts definitions that include "electronic signature" and
  "digital signature". Its effect on s.84 and s.93 is unverified.

---

## 2. What the sources require, in one paragraph each

**CBN (S1 §2.2(c)).** Board and management "shall have the specific responsibility for …
assessing the operational risks associated with the introduction of new products, activities,
processes and systems". §2.4 requires banks to comply with the BCBS *Sound Practices* (2003)
whatever capital approach they use. §4.2.2(d)–(e) requires assessment results to be reported to
the board and management. This is the one **primary Nigerian text** found that names
new-product risk assessment. It sits inside a capital-calculation guidance note, so it is a
governance expectation and not a standalone product-approval regime.

**BCBS PSMOR 2021 (S2), the current version of what S1 §2.4 points to.** S1 cites the 2003
text; the 2021 revision replaced it. Treat the 2021 text as the benchmark. Whether CBN has adopted
it is uncited and needs owner/legal confirmation.
- Principle 6 asks for assessment of risk in "all material products, activities, processes and
  systems".
- Principle 7 ¶39(a): the first line performs the assessment "through the decision-making and
  planning phases to the implementation and post-implementation review".
- ¶39(b): the second line challenges that assessment.
- ¶40(a)–(f): the review and approval must consider inherent risks (legal, ICT and model risk,
  "especially when outsourced"), the change to the risk profile and appetite, controls, residual
  risk, limits, and ongoing metrics.
- ¶41: the change must be monitored during and after implementation.
- ¶42: the bank keeps a central record of products and services.

**NDPA 2023 (S3).**
- s.24(1)(d): data is "retained for not longer than is necessary".
- s.25(1): the lawful bases.
- s.28(1): a DPIA is required where processing "may likely result in high risk … by virtue of its
  nature, scope, context, and purposes". s.28(2) requires prior consultation with the Commission
  if high risk remains. s.28(4)(a)–(d) sets the contents of a DPIA.
- s.37: the right not to be subject to a decision "based solely on automated processing" that has
  legal or similarly significant effects.
- s.39: security measures.
- s.41: cross-border transfer.

GAID Art. 28(3), read through S5, lists DPIA triggers that include "Evaluation or scoring
(profiling)" and "Deployment of innovative processes, new technologies, or organisational
solutions that may pose significant privacy risks".

**ISO 31000:2018 (S8).** The process clauses: 6.2 communication and consultation; 6.3 scope,
context and criteria; 6.4.2 identification; 6.4.3 analysis; 6.4.4 evaluation; 6.5 treatment
(6.5.2 options, 6.5.3 plans); 6.6 monitoring and review; 6.7 recording and reporting. Mapping
below is to clause **headings**; the body text was not read.

**BOFIA 2020.** The only link to PRA is that CBN examiners can call for a bank's records. A
PRA record therefore has to be producible. No section number for this was found, so it is
*uncited — needs owner/legal confirmation*.

---

## 3. Requirement-to-feature map

Screen names are the planned names from the build prompt Part C. `ui-designer` owns the final
inventory in `docs/ui/pra/00-screen-index.md`. "Export" is the shape an examiner receives.

| Clause ref (proposed, §4) | Obligation | ERM-13 IDs | Planned screens | Artefact → store → export | Status at P0 |
|---|---|---|---|---|---|
| `cbn.oprisk_gn_2015.2_2c`, `bcbs.psmor2021.p6`, `iso31000.6.4.2` | Assess operational risk before a new product, activity, process or system is introduced | 13.01, 13.06, 13.07, 13.21, 13.26 | New/Edit request; Request review workspace; Draft review | `pra_requests` + `pra_findings` (one row per risk) → PDF report; register export | Designable; depends on the ADR schema |
| `bcbs.psmor2021.p7_39a` | First line performs the assessment | 13.01, 13.14 | New/Edit request (impact fields are the first line's own view) | requester fields on `pra_requests` | **Partial.** In PRA the second-line analyst authors the assessment. The first-line view is only the intake impact fields. See §8 Q3 |
| `bcbs.psmor2021.p7_39b`, `iso31000.6.4.4` | Second line challenges; evaluation against criteria | 13.14, 13.17, 13.18, 13.30, 13.37 | Request review workspace; Draft review; Finalise action | `pra_considerations`, versioned `pra_assessments` (ai_draft → analyst_edit → final) | Designable |
| `bcbs.psmor2021.p7_40a` | Inherent risks including legal, ICT and model risk, and outsourcing | 13.04, 13.15, 13.33 (e.g. a "Third-Party Impact" section) | Admin: report template sections | `pra_report_templates`; findings by category; link to the TPRM third party through `object_relationships` | **Cross-module.** Outsourced products must link to the TPRM engagement and not restate it |
| `bcbs.psmor2021.p7_40b`, `iso31000.6.3` | Change to risk profile, appetite and tolerance; criteria | 13.17, 13.23 | Request review workspace (methodology) | `ScoringProfile` id stamped on each finding | Designable. A model-proposed level is mapped server-side and never stored as the score |
| `bcbs.psmor2021.p7_40c_d`, `iso31000.6.5.2`, `iso31000.6.5.3` | Controls, mitigations, residual risk | 13.21, 13.27, 13.44 | Draft review; Conditions editor | findings' `mitigations[]`; `pra_conditions` (owner, due date) | Designable |
| `bcbs.psmor2021.p7_41`, `iso31000.6.6` | Monitor during and after implementation; post-implementation review | 13.44, 13.52, 13.56 | Conditions editor; register link | `pra_conditions`; risk-register link | **Gap.** ERM-13 has no post-implementation review step. §8 Q4 |
| `bcbs.psmor2021.p7_42` | Central record of products and services | 13.51, 13.53, 13.59 | Analytics; Pipeline board report | `pra_requests` filtered to category `new_product` | **Partial.** This is a register of *assessments*, not a product inventory. State that to the examiner |
| `cbn.oprisk_gn_2015.4_2_2e`, `iso31000.6.7` | Report results to board and management | 13.53, 13.54, 13.58, 13.59 | Analytics dashboards; Pipeline board report (PDF) | computed widgets; DocumentRenderer PDF | Designable. PPT depends on the ADR |
| `iso31000.6.2` | Communication and consultation | 13.10, 13.12, 13.16, 13.45, 13.50 | Request detail; clarification thread | `pra_comments`, notifications | Designable |
| `iso31000.6.7`, `cbn.oprisk_gn_2015.2_1d` | Recording; the record is verifiable | 13.42, 13.43, 13.57 | Sign-off dialog; Stage timeline; lifecycle audit export | `pra_signatures`, `pra_stage_events`, append-only audit | See §6 for what makes this evidence |
| `ndpa.s28`, `ndpc.gaid.art28_3` | DPIA before high-risk processing | 13.21, 13.34, 13.35, 13.55 | — (documentation) | DPIA note, delivered at P3 | **Open.** See §5.1 |
| `ndpa.s25` | Lawful basis | 13.01–13.05, 13.55 | — | `docs/compliance/` register entry for `pra_*` | **Open** |
| `ndpa.s24_1d`, `ndpa.s27_1e` | Retention, and telling subjects about it | 13.51 | Request list (history) | tenant retention setting; pseudonymise rather than delete | **Open.** See §5.3 |
| `ndpa.s39`, `ndpa.s41` | Security; no transfer without a basis | 13.35, 13.49, 13.60 | — | gateway profile; tenancy and requester scope | See §5 |
| `ndpa.s37` | Solely-automated decisions | 13.29 | — | publishing is blocked without analyst finalisation | **Not engaged.** The AI output concerns a product, not a person, and a human finalises it (13.29). Recorded so nobody claims it later |
| `evidence_act.s84`, `evidence_act.s93`, `cybercrimes.s17` | Admissibility of the electronic record and the signature | 13.42 (also ERM-07.20, ERM-08.25) | Sign-off dialog | `pra_signatures` + stored PDF bytes | See §6. Legal confirmation needed |
| *(uncited)* CBN prior approval or notification for some products | Some products need CBN approval or notice (S9 is one press-reported case) | 13.01, 13.14 | New/Edit request; Request review workspace | a configurable intake field "Regulatory approval/notification required?" with the regulator reference | *Uncited — needs owner/legal confirmation.* Recommended as a **configurable field**, not a shipped rule |

**Cross-module, said once.** A new product that is outsourced (BCBS ¶40(a)) is a TPRM matter. A
new product that touches a critical service is a BIA change in BCMS (ISO 22301 8.2.2). PRA should
**link** to the TPRM engagement and the BCMS process through `object_relationships` (13.11) and not
carry its own copy of either assessment. Two answers to one examiner question is the failure mode.

---

## 4. Clause references published (proposed taxonomy for PRA)

These are the only clause refs PRA artefacts may claim. `App\Enums\Bcms\IsoClauseRef` is
BCMS-owned and must **not** be reused. The architect decides the home: a module-blind enum or a
`pra_` reference table, and records the choice in the ADR. Codes follow the existing
`standard.clause` spelling.

| Code | Title | Source / check |
|---|---|---|
| `cbn.oprisk_gn_2015.2_1d` | Board/management verify functionality and compliance | S1, primary |
| `cbn.oprisk_gn_2015.2_2c` | Assess operational risk of new products, activities, processes, systems | S1, primary |
| `cbn.oprisk_gn_2015.2_4` | Comply with BCBS sound practices | S1, primary |
| `cbn.oprisk_gn_2015.4_2_2e` | Reporting system to board and management | S1, primary |
| `bcbs.psmor2021.p6` | Identify and assess risk in all material products … | S2, primary (benchmark) |
| `bcbs.psmor2021.p7_39a` / `_39b` | First-line assessment, second-line challenge | S2, primary (benchmark) |
| `bcbs.psmor2021.p7_40a` … `_40f` | Review and approval considerations | S2, primary (benchmark) |
| `bcbs.psmor2021.p7_41` / `_42` | Post-implementation monitoring; central product record | S2, primary (benchmark) |
| `iso31000.6.2`, `.6.3`, `.6.4.2`, `.6.4.3`, `.6.4.4`, `.6.5.2`, `.6.5.3`, `.6.6`, `.6.7` | ISO 31000 process | S8, headings only |
| `ndpa.s24_1d`, `ndpa.s25`, `ndpa.s27_1e`, `ndpa.s28`, `ndpa.s37`, `ndpa.s39`, `ndpa.s41` | NDPA 2023 | S3, primary |
| `ndpc.gaid.art28_3` | GAID DPIA trigger list | S4 via S5, secondary |
| `evidence_act.s84`, `evidence_act.s93` | Computer evidence; electronic signature | S6, **secondary — legal to confirm** |
| `cybercrimes.s17` | Electronic signatures | S7, secondary |

No code is published for any row marked *uncited*.

---

## 5. NDPA 2023: what PRA processes and on what footing

**Personal data in PRA:**
- requester identity, department and dates (13.05);
- analyst attribution (13.14, 13.19);
- comment threads (13.16, 13.50);
- free text and uploaded documents, which may contain customer or staff data the product cannot
  see in advance (13.02, 13.15);
- signer identity, time and re-authentication method (13.42);
- per-call AI usage rows in `llm_usage_events` (ADR 0015 §10).

### 5.1 DPIA trigger (s.28; GAID Art. 28(3))

**Finding: a DPIA should be done before PRA's AI drafting is switched on for a tenant.** It is
*likely* rather than certain that one is legally required. Two GAID items apply:
- "Deployment of … new technologies". An LLM reading requester submissions and uploaded documents
  is new technology in the bank's processing.
- **13.55 AI override tracking**, if it reports **per named analyst**. That is "evaluation or
  scoring (profiling)" of staff.

Recommendation for the ADR:
- 13.55 reports by team, category and direction by default.
- A per-analyst view is a separate permission. It is recorded in the register with its purpose
  stated as AI quality governance, not performance management. This is the same line
  `docs/compliance/ndpa-register-platform.md` §1 draws for `llm_usage_events`.

The DPIA is the **controller's** (the bank's) document. The product supplies the s.28(4)(a)–(d)
facts: the data flow, the categories, the on-prem model and the retention. The DPIA note is a P3
deliverable from compliance-analyst. It is not written here.

### 5.2 Lawful basis (s.25)

- **Staff data** (requesters, analysts, approvers, signers): s.25(1)(b)(i) employment contract,
  and (v) legitimate interest in governing change risk. The s.25(2) balance holds because staff
  expect their own workflow actions to be recorded.
- **Consent is not the basis and should not be sought.** This follows the platform register's
  reasoning.
- **Third-party personal data inside uploaded documents:** the basis is the bank's legitimate
  interest. Data minimisation (s.24(1)(c)) is a **requester-guidance** control: the upload screen
  tells requesters not to upload customer data the assessment does not need. The product cannot
  enforce this, and the register must say so.

### 5.3 Retention for 13.51 (s.24(1)(d), s.27(1)(e))

ERM-13.51 says "indefinitely (or per retention policy)". **Indefinite retention of personal data
conflicts with s.24(1)(d).** The assessment itself is a business record, and the bank may need it
for the life of the product and beyond. The ADR should therefore:
1. Make the retention period a **tenant setting with no shipped default number**. Any number we
   ship would be our opinion. The bank's records policy, and any BOFIA/CBN record-keeping duty
   (*uncited — needs owner/legal confirmation*), sets it.
2. When the period expires, **pseudonymise the personal fields** (requester name, comment authors,
   free-text names where they can be found) and keep the assessment, its findings, ratings,
   approvals and signature hashes. Signer identity is the one personal field that has to outlive
   pseudonymisation, so the bank has to rule on it (Q5).
3. Never delete a signed record without a legal-hold check.

### 5.4 Register entry

The `pra_*` tables need an NDPA register entry before P1 merges, as a merge condition. This
follows the precedent ADR 0015 §10 set. Following that ADR's file-boundary rule, it should be a
**new file**, `docs/compliance/ndpa-register-pra.md`. It must not be a section in the BCMS
register. Owner: compliance-analyst, P1.

---

## 6. Evidential tests

### 6.1 ERM-13.35 — data privacy and confidentiality in AI processing

**What 13.35 asks:** evidence "via documentation and configuration review" that NIBSS data does
not train public or shared models, and that residency is met.

**The evidence statement, as it can truthfully be made today:**
> In the default deployment every AI call made by PRA goes through `App\Services\Llm\LlmGateway`
> to the endpoint profile `local-ollama` (`config/llm.php`), which is the **only profile the
> product defines**. That profile is a self-hosted Ollama server running `granite4:micro`. The
> model performs inference only. The product has no fine-tuning, training or upload path, so no
> tenant data trains any model, shared or otherwise. AI usage telemetry (`llm_usage_events`)
> records who made a call and when, but not the prompt, the response or any document text.
> It is personal data, registered in `docs/compliance/ndpa-register-platform.md` §1 and kept for
> 24 months.

**Why it is not yet sufficient on its own, and the test that closes each gap:**

| # | Claim | Weakness | Evidential test (who / when) |
|---|---|---|---|
| E1 | "Nothing leaves the deployment" | The endpoint comes from `env('LLM_ENDPOINT', 'http://localhost:11434')`. It is a **deployment setting, not a code guarantee**. One env edit points it off-box | The AI settings screen shows the **resolved endpoint host** and whether it is loopback/private or public. A go-live checklist item has the deploying party attest the host and its location. *Examiner click:* Settings → AI → effective profile and host. (reliability-engineer + backend, P3) |
| E2 | "Nothing trains a shared model" | True by construction, and under **ADR 0032 D4** PRA learns by **tenant-scoped retrieval** (`PraLearningContext`) | `PraLearningContext` retrieves at most 3 approved/later finals and 5 feedback notes of the *same tenant* within the lookback window, stripped of person names, fitted into `budget_share`, and marked non-citable (`PRIOR:`/`FB:`). Cross-tenant data never enters a prompt, and nothing updates model weights. |
| E3 | "Logs hold no content" | `pra_ai_runs` stores `input_digest`, `context_manifest` (ids only, never text), and `raw_response_json` | Under **ADR 0032 D4 E3**, `pra:prune-ai-responses` (daily) nulls `raw_response_json` older than `pra.ai.raw_response_retention_days` (90 days) while keeping the parsed `ai_draft` version. |
| E4 | "Residency is met" | Where the database is hosted is not established per deployment (platform register §1.4) | Record the region per deployment at go-live. A blank in that field reads as an assessment that happened. (owner, go-live) |
| E5 | Future priced/remote profile | ADR 0015 §4 leaves a hook open for a metered endpoint | Enabling PRA AI on any non-self-hosted profile is **blocked by policy** until the DPIA is updated and the NDPA s.29 processor terms and s.41 transfer basis are recorded. Precondition from `ndpa-register-platform.md` §1.5. (architect: write it into the PRA ModuleAiPolicy) |
| E6 | "All AI in the product" | Three ERM callers still use `LlmService` directly (ADR 0015 §1). Same driver and same env endpoint | An examiner will ask about the product, not the module. The statement holds for them too, because `services.llm.driver` defaults to `ollama` on the same env endpoint. Say so explicitly; do not leave it to be discovered. |

**Verdict: satisfiable at P3, not yet satisfied.** One click for the examiner means the settings
readout (E1) plus a downloadable "AI data-handling statement" PDF. That PDF is generated from the
live configuration, not typed.

### 6.2 ERM-13.42 — the in-app sign-off proposal against Nigerian evidence law

**The proposal (prompt §3e):**
- re-authentication by password, or by TOTP when `features.mfa_totp` is on;
- stored: signer, time and SHA-256 of the rendered final PDF;
- the PDF footer carries the signature block.

**The law, as far as it could be checked (S6 and S7 are secondary — legal must confirm):**
- **Evidence Act s.93(2):** where a rule requires a signature, an electronic signature satisfies
  it.
- **Evidence Act s.93(3):** an electronic signature may be proved in any manner. One way is to
  show that a procedure existed which required the person to execute a symbol or **security
  procedure** in order to proceed. **Re-authentication at the moment of signing is exactly that
  kind of procedure.** It is the strongest point in the proposal's favour.
- **Evidence Act s.84:** the signed PDF and the signature row are computer-produced documents.
  They are admissible if the s.84(2) conditions are shown, by oral evidence or by a **s.84(4)
  certificate**. The conditions, per commentary, cover regular use of the system, proper
  operation, and information supplied in the ordinary course. The certificate is signed by a
  responsible officer of the bank. The product cannot sign it, but it **can supply the facts** for
  it.
- **Cybercrimes Act s.17:** electronic signatures are generally binding in commercial
  transactions. The excluded classes (wills, family-law instruments, court orders and others) do
  not include internal governance approvals.
- **Evidence (Amendment) Act 2023:** adds definitions including "digital signature". Its effect on
  s.84 and s.93 is unverified (§1).

**Verdict.**
- **For ERM-13.42 as written** ("captured, time-stamped, attached to the final published report"),
  the proposal **meets the bar**.
- **As evidence in a dispute**, it **can meet the s.93(3) route**, but only if the design adds the
  items below.
- **It is not a "digital signature"** in the PKI sense. It must not be described as one in
  product, sales or POC material.
- Whether an internal approval needs a signature in law at all is a legal question
  (*uncited — needs owner/legal confirmation*). Most likely it does not: the signature proves *who
  approved what, when*, and that is an evidential purpose, not a formal one.

**What the proposal lacks — requirements for the ADR:**

| # | Gap | Requirement |
|---|---|---|
| G1 | **Withdrawn (ADR 0032 D3).** Content hash circularity | Superseded by checkbox attestation (`PraSignoffService`) over a locked final assessment (`PraAssessment.is_locked`) |
| G2 | **Withdrawn (ADR 0032 D3).** Stored PDF bytes | Replaced by locked final assessment + locked findings (`A2`), so any re-rendered PDF matches what was attested |
| G3 | **Withdrawn (ADR 0032 D3).** Fresh password/TOTP re-auth | Replaced by mandatory `attested` checkbox enforced at the service layer (`PraSignoffService`) |
| G4 | Intent | Store the **exact statement text** the signer agreed to, plus `level_name`, `decision`, `assessment_version`, `signer_name_snapshot`, `signer_role_snapshot`, and `workflow_task_id` |
| G5 | Tamper evidence (append-only) | `pra_signatures` is append-only (`AuditTrailIsAppendOnly` on update/delete) with one row per task. Hash chaining is **withdrawn** (ADR 0032 D3) |
| G6 | User deletion | Use **`restrictOnDelete`** with a name/role snapshot. Deleting a user never deletes their attestations |
| G7 | "Legally timestamped" (ERM-07.20's wording) | A server clock is not an independent timestamp. The UI and report state `"time recorded by the system clock"` |
| G8 | **Withdrawn (ADR 0032 D3).** Signature verification report | Attestation list is rendered directly on the published report and in the lifecycle audit export (`pra_signed` audit rows) |
| G9 | Word copy (13.47) | DOCX is editable and cannot carry an attestation record. It is labelled `"Unsigned editable copy — not a controlled record"` |

### 6.3 One mechanism for ERM-13.42, ERM-07.20 and ERM-08.25

| | 13.42 (PRA) | 07.20 (risk acceptance) | 08.25 (RCSA chain) |
|---|---|---|---|
| Asks | captured, time-stamped, attached to the report | captured, stored on the record, "**legally** timestamped" | each signature time-stamped, **tied to the version signed**, Assessor → Head → Risk chain |
| Met by the G1–G9 design? | Yes | Yes, except "legally timestamped" (G7) | Yes. G1(a) ties the signature to the version; the chain is the workflow |

**Answer: yes, one module-blind mechanism satisfies all three, and it should be one.**
- Three implementations would produce three standards of proof, and an examiner who compares them
  would rightly trust none.
- Shape: a platform table, unprefixed, keyed by morph alias (ADR 0002) with `subject_type`,
  `subject_id`, `subject_version_digest`. The signature is bound to the WP-06 workflow task, not
  to a module controller.
- PRA is the first consumer. This is an architecture decision, so the architect rules on it
  in the ADR. RCSA's adoption must not assume any of the five RCSA §14 answers the build supplied.
- **The one condition:** 07.20's "legally timestamped" is only met if G7 is resolved. Without a
  timestamp authority it is a partial.

---

## 7. Competitor benchmark — change/new-product risk assessment and AI drafting

"Source-cited" means a vendor page or vendor documentation states it. That shows what the vendor
claims, not that it works. "(snippet)" means the claim came from a search-result extract and the
page itself was not fetched.

| Capability | Archer | MetricStream | IBM OpenPages | ServiceNow IRM | Regional |
|---|---|---|---|---|---|
| Project/new-product risk assessment workflow | **Source-cited (snippet):** Risk Assessment Management; "projects can include … an assessment of a new product or service, business process, merger, or acquisition". [A1] | Unverified. No new-product workflow found | Unverified | Unverified as a named workflow. Generic risk assessments exist [N1] | **SentryGRC** (launched by NSE, 2020) is a local GRC product [R1]. Any PRA capability is **unverified**. No Nigerian incumbent with a documented new-product assessment was found |
| AI drafts the assessment | Unverified for product risk. AI Governance assesses AI *use cases* [A2] (snippet) | **Source-cited:** "Purpose-built agents assess risks, test controls, gather evidence…" [M1] (snippet). The AI page names no assessment-drafting feature [M2] | Unverified. watsonx assesses **control descriptions** in RCSA [I1] (snippet) | **Source-cited (snippet):** Now Assist generates a **risk assessment summary** from inherent/residual/target risk and control data [N1]. That is a summary, not a draft assessment | Unverified |
| Source citation / grounding | Unverified | **Source-cited:** "Grounding checks verify retrieval-augmented outputs against the source material" [M2] | Unverified | Unverified. Docs say output is "as is" and may be inaccurate [N1] (snippet) | — |
| Human in the loop | Unverified | **Source-cited:** "configurable human-in-the-loop approval gates" [M2] | Unverified | **Source-cited (snippet):** the assessor reviews and saves the summary [N1] | — |
| Model location / training | Unverified | **Source-cited:** BYO model via customer's keys; "no cross-customer model training" (narrower than "no training") [M2] | **Source-cited (snippet):** connects watsonx.ai "or your preferred AI models" via API [I2] | Unverified | — |
| On-prem LLM by default | Unverified | Not stated: "should be validated with MetricStream" [M2] | Unverified | Unverified | — |

**Where Atheris is differentiated, if the P3 tests hold:** an on-prem model by default (13.35 E1),
per-finding source ids with a citation check (13.22), and server-side mapping onto the tenant's
own matrix (13.23). None of the four vendors was found to document all three. That is an absence of
evidence, **not evidence of absence**, and it must not be written as "competitors cannot".

Benchmark sources:
- [A1] https://community.archerirm.com/hc/en-us/articles/52147384163603-Archer-Risk-Assessment-Management · https://archerirm.com/_files/ugd/7f388c_ce4dd3cb24264c05a96ae0209f9eb137.pdf
- [A2] https://www.archerirm.com/ai-governance
- [M1] https://www.metricstream.com/blog/ai-assistants-risk-compliance-continuity-cyber.html
- [M2] https://www.metricstream.com/metricstream-ai-for-grc.htm (fetched)
- [I1] https://www.ibm.com/think/insights/automate-rcsa-enhance-risk-management-generative-ai
- [I2] https://ibm.com/products/openpages
- [N1] https://www.servicenow.com/docs/r/yokohama/governance-risk-compliance/grc-common-functions/now-assist-for-irm.html
- [R1] https://nairametrics.com/2020/06/10/nse-promotes-digitisation-of-governance-risk-management-compliance-with-launch-of-sentrygrc/

---

## 8. Examiner "show me" walkthrough, and open questions for the owner

| Examiner asks | One-click answer PRA must produce | IDs |
|---|---|---|
| "Every new product introduced this year, and its pre-launch risk assessment" | Filtered register export (category, final rating, approvers, signature times, PDF link) | 13.53, 13.54, 13.59 |
| "Who approved this, when, and was it the version that launched?" | Signature verification report (G8) | 13.42, 13.57 |
| "What did the AI write, and what did your analyst change?" | Version compare, ai_draft vs final, with source chips | 13.30, 13.55 |
| "Where does the AI run, and does it learn from our data?" | AI data-handling statement generated from live config (§6.1) | 13.35 |
| "Were the approval conditions met before go-live?" | Conditions export with owner, due date and closure evidence | 13.44 |
| "How do you monitor the product after launch?" | **Not answerable today.** See Q4 | — |

**Questions for the owner:**
- **Q1.** What is the client's CBN licence class? This decides whether S1 is an obligation or a
  benchmark.
- **Q2.** Does CBN require this client to get prior approval for, or notify CBN of, new products?
  If yes, cite the instrument, and the intake gets the configurable field in §3.
- **Q3.** BCBS ¶39 puts the assessment in the first line and the challenge in the second. Should
  intake carry a structured first-line self-assessment, or is the second-line-authored model
  accepted?
- **Q4.** A post-implementation review (BCBS ¶39(a), ¶41) is not in ERM-13. Add it as a tracked
  step, or record it as out of scope?
- **Q5.** What is the retention period for PRA records, and does signer identity survive
  pseudonymisation?
- **Q6.** Is an RFC 3161 timestamp authority wanted (needed for ERM-07.20 "legally
  timestamped"), or is the system clock accepted?
- **Q7.** Will the bank's legal team confirm §6.2 against the primary Evidence Act text and the
  2023 amendment?

---

## HANDOFF
- Phase: PRA-P0
- Agent: compliance-analyst (opus)
- Status: partial (spec delivered; legal confirmation on the Evidence Act and the CBN applicability question are owner items)
- Delivered: `docs/pra/PRA-CLAUSE-MAP.md` — sources, clause → ERM-13 → screen → artefact map, proposed clause-ref taxonomy, NDPA analysis, 13.35 and 13.42 evidential tests, benchmark, owner questions
- Requirement IDs satisfied: none implemented (P0 is spec). All 60 IDs are considered; 13.35 and 13.42 have evidential tests (§6) for the P3 and P4 test names
- Contracts touched: proposed PRA clause-ref codes (§4), home to be decided by the architect; ADR inputs: G1–G9 signature requirements, E1–E6 AI data-handling requirements, `pra_ai_runs` holds a digest and not prompt text, a module-blind signature table (§6.3), 13.55 per-analyst view behind its own permission
- Assumptions made: 1. The 2021 BCBS PSMOR is the right reading of S1 §2.4's reference to the 2003 text. 2. Secondary sources on Evidence Act ss.84/93 and Cybercrimes s.17 reflect the current law. 3. The client's licence class is unknown, so CBN rows are benchmarks.
- Known gaps: 1. Evidence Act primary text and 2023 amendment unverified (13.42). 2. No primary CBN new-product-approval rule found (13.01, 13.14). 3. Post-implementation review absent from ERM-13 (13.44, 13.56). 4. "Legally timestamped" unmet without a TSA (ERM-07.20). 5. NDPA register for `pra_*` not yet written, a P1 merge condition (13.01–13.05, 13.51). 6. Retention period undecided (13.51). 7. The DPIA note is due at P3 (13.35). 8. ISO 31000 mapped to headings only.
- Next agent: architect — write the PRA ADR covering §3 a–h. Adopt or reject §6.1 E1–E6 and §6.2 G1–G9 explicitly. Decide the home of the §4 clause refs. Rule on a module-blind signature table for 13.42, 07.20 and 08.25. Freeze the schema with `pra_signatures` as append-only, hash-chained over CanonicalJson, and with no cascade-on-user-delete.
- Verification run: no code or tests run (spec only). Sources read: S1 in full (CBN 2015 guidance note, 18 pp.); S2 pp. 10–13 (BCBS 2021 Principles 6–8); S3 ss. 24–30, 37, 39–41 from the gazette copy; S5, S7 and [M2] fetched; the rest are from search results, marked as such. Repo checked: `config/llm.php` (one profile, `local-ollama`, endpoint from env); `config/services.php` (`llm.driver` defaults to ollama); `docs/compliance/ndpa-register-platform.md` §1, §1.4, §1.5; ADR 0015 §3, §4, §10; phase-11a contract §3.1; `bcms_plan_attestations` migration (cascade-on-delete found). Examiner walkthrough: 5 of 6 questions are answerable by the planned design; "post-launch monitoring" is not (Q4).
