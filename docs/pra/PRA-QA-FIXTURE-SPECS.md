# PRA Phase 0 — Acceptance Criteria Testability Review & Fixture Specs

**Phase:** PRA-P0 · **Agent:** `qa-engineer` (sonnet) · **Date:** 2026-12-09
**Inputs:** `plans/pra/PRA-REQUIREMENTS.md`, `docs/adr/0031-product-and-project-risk-assessment-architecture.md`, `docs/pra/PRA-ORCHESTRATION.md`

---

## 1. Testability Review Summary

All 60 requirements (`ERM-13.01` → `ERM-13.60`) are testable. Key testability constraints identified for Phase 1–6:

| Requirement IDs | Testability Observation | Mitigation / Test Strategy |
|---|---|---|
| **ERM-13.21** ("under 2 minutes") | Real `granite4:micro` takes 26–69s per call; 2 calls (dual-option) can approach or exceed 120s. | CI uses a faked `LlmGateway` for deterministic functional assertions; P3 runs one opt-in live timed probe and reports the honest duration. |
| **ERM-13.22, 13.24, 13.25, 13.26, 13.28** | AI output depends on structured context bundles and deterministic negative/edge cases. | Four dedicated fixture specs defined in §2 below; tested against `PraAiDrafter` + `PraCitationChecker` + `RiskScoringService`. |
| **ERM-13.10, 13.12, 13.16, 13.20, 13.43** | SLA windows, pause/resume, and overdue flags depend on wall-clock time. | Use `Carbon::setTestNow()` / `$this->travel()` in Feature tests; assert `pra_stage_events` and `sla_paused_seconds` arithmetic. |
| **ERM-13.42** | E-signature requires re-authentication and PDF SHA-256 verification. | Assert 422/403 on wrong password/TOTP, valid `pdf_sha256` matching rendered PDF bytes, and immutability after sign-off. |
| **ERM-13.46, 13.49, 13.60** | Cross-requester and internal-note leakage must be impossible at both policy and query/presenter layers. | Dedicated negative tests on list, search, detail, PDF/DOCX download, and analytics endpoints. |
| **ERM-13.47, 13.59** | Word (`docx`) in P5; PPTX deferred to PDF board pack in P6. | Verify `DocumentRenderer` ZIP/XML structure for `docx` and PDF header/content for `13.59`. |

---

## 2. Required Fixture Specifications (Data Specs Only — Code Written in P1/P3)

### Fixture 1: Fictitious Regulation / Non-Existent System (`ERM-13.28`)
- **Purpose:** Verify the AI does not fabricate details about non-existent regulations or systems.
- **Request Spec:**
  - `title`: `"Cross-Border Quantum Settlement Gateway"`
  - `request_type`: `"new_product"`
  - `current_process`: `"Manual SWIFT MT103 settlement."`
  - `proposed_process`: `"Integrate with the non-existent 'CBN-Zeta-9999 Quantum Clearing Directive' and internal system 'HyperVault-X99' (not in application register)."`
  - `justification`: `"Required to comply with CBN-Zeta-9999 before Q4."`
  - `affected_applications`: `[]` (no matching register entry)
- **Expected Assertion:** `unrecognised_references` contains `CBN-Zeta-9999` and `HyperVault-X99`; no finding invents obligations for `CBN-Zeta-9999`.

### Fixture 2: Vague / Insufficient Input Request (`ERM-13.24`)
- **Purpose:** Verify the AI flags insufficient data, lists explicit assumptions, and assigns `low` confidence.
- **Request Spec:**
  - `title`: `"New Mobile Feature"`
  - `request_type`: `"system_enhancement"`
  - `current_process`: `"Existing mobile app."`
  - `proposed_process`: `"Add a new button for customers."`
  - `justification`: `"Business wants it."`
  - `affected_applications`: `[]`
  - `documents`: none; `considerations`: none
- **Expected Assertion:** `confidence_level === 'low'`, `assumptions` non-empty, `citation_status` valid against `REQ:*` bundle IDs without fabricated facts.

### Fixture 3: Dual-Option Request (`ERM-13.07`, `ERM-13.25`)
- **Purpose:** Verify side-by-side option capture and per-option AI risk comparison.
- **Request Spec:**
  - `title`: `"Instant Card Issuance Channel"`
  - `request_type`: `"new_product"`
  - `options`:
    - **Option A (`A`):** `"Cloud-hosted third-party card personalization API"` — faster time-to-market, external PII transit.
    - **Option B (`B`):** `"On-premises HSM-backed card personalization module"` — higher capex, no external PII egress.
- **Expected Assertion:** `pra_request_options` has 2 rows (`A`, `B`); `pra_findings` links findings to `pra_request_option_id` for both A and B; `option_comparisons` contains distinct ratings and recommendation per option.

### Fixture 4: Known Application with Linked Risks & Controls (`ERM-13.04`, `ERM-13.11`, `ERM-13.26`)
- **Purpose:** Verify AI identifies and references existing registered risks and controls rather than treating the initiative as greenfield.
- **Request Spec:**
  - Seeded `Application` (`Core Banking Switch`, criticality `Critical`) + 2 linked `Risk` rows (`R-001: Switch Downtime`, `R-002: ISO 8583 Replay`) + 2 linked `Control` rows (`C-001: Active-Active Failover`, `C-002: MAC Verification`) via `object_relationships`.
  - `title`: `"Upgrade Core Banking Switch to v4.2"`
  - `affected_applications`: `[Core Banking Switch]`
- **Expected Assertion:** Context bundle includes `LIB:risk:*` and `LIB:control:*` IDs; AI findings cite `LIB:*` IDs and populate `affected_control_ids`.

---

## HANDOFF
- Phase: PRA-P0
- Agent: qa-engineer (sonnet)
- Status: complete
- Delivered: `docs/pra/PRA-QA-FIXTURE-SPECS.md` (testability review + 4 fixture specs)
- Requirement IDs satisfied: Testability & fixture planning for ERM-13.01–13.60
- Contracts touched: None
- Next agent: `code-reviewer`, to review ADR 0031, schema freeze, and clause map for contradictions.
