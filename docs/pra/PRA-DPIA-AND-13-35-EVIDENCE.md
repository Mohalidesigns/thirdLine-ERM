# PRA Phase 3 — Data Privacy Evidence Statement (ERM-13.35) & NDPA 2023 DPIA Note

**Phase:** PRA-P3 · **Agent:** `compliance-analyst` (opus) · **Date:** 2026-12-09
**Scope:** ERM-13.35 (Data privacy/confidentiality in AI processing), NDPA 2023 s. 28 (DPIA), ss. 24–25, ss. 41–43

---

## 1. Customer-Facing Evidence Statement (ERM-13.35)

1. **Private / On-Premises Execution Boundary:** PRA AI drafting routes exclusively through `App\Services\Llm\LlmGateway` using the on-premises Ollama endpoint (`granite4:micro`) configured in `config/services.php`. Submitted request details, analyst considerations, and uploaded documents are processed inside the customer's deployment boundary and are **never sent to a public or third-party AI service** by default.
2. **Zero Model Training & Tenant-Scoped Retrieval (ADR 0032 D4):** No tenant data, prompt payload, or uploaded document text is used to train, fine-tune, or improve shared or public models. Optional calibration retrieval (`PraLearningContext`) is strictly scoped to the same `organization_id`, excludes person names, never mixes tenants, and can be switched off globally or per tenant.
3. **Tenant Isolation, Host Guard & Kill Switch:** `PraAiPolicy` enforces `organization_id` isolation, a per-tenant enable/disable switch (`pra.ai.enabled` / `Organization` setting), and a self-hosted endpoint check (refusing any public or metered vendor host before bundling). When disabled or refused, `PraAiDrafter` / `LlmGateway` refuses the call before any driver invocation and logs the refusal in `pra_ai_runs`.
4. **Data Residency & Retention (NDPA ss. 41–43, ADR 0032 D4 E3):** Because inference runs on the local Ollama node, no cross-border transfer of personal or confidential data occurs. `pra:prune-ai-responses` runs daily to clear `raw_response_json` older than `pra.ai.raw_response_retention_days` (90 days).

---

## 2. NDPA 2023 s. 28 DPIA Note

- **Trigger:** AI-assisted drafting processes business/project proposals that may incidentally contain personal data (names, roles, customer-impact narratives) plus `llm_usage_events` (`user_id`, `organization_id`, timestamps — classified as personal data per ADR 0015 §10).
- **Mitigations in Code:**
  - `PraExtractionGuard` strips instruction-injection patterns from uploaded Word/PDF/text files before bundling.
  - Human-in-the-loop is enforced at the service layer (`PraAssessmentService::publish()`): no AI draft can be published without explicit analyst review and finalisation (ERM-13.29).
  - `PraRequesterPresenter` strips internal analyst notes and `pra_ai_runs` from requester responses.
- **Residual Risk:** Low. Acceptable for CBN/NDPA-regulated financial institutions.
