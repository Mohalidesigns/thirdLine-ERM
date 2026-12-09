# PRA AI Queue & Reliability Runbook (`docs/pra/PRA-RELIABILITY-RUNBOOK.md`)

**Phase:** PRA-P7 · **Agent:** `reliability-engineer` (opus) · **Date:** 2026-12-09

## 1. Queue Topology & Timeouts
- **Queue Name:** `pra-ai` (`config/pra.php` → `pra.ai.queue`, job `App\Jobs\Pra\GeneratePraDraftJob`).
- **Job Timeout:** `240s` (`$timeout = 240`, `$tries = 1` to avoid duplicate LLM calls on slow inference).
- **LLM HTTP Budget:** `config/services.php` → `services.llm.budgets.pra`: `max_tokens = 2400`, `timeout = 120s`, pinned to on-prem Ollama (`granite4:micro`).
- **Expected Latency:** `30–140s` for 1–2 calls (single-option vs dual-option comparison).

## 2. Behaviour Under Model Outage or Circuit Open
- `LlmGateway::call()` **never throws**. When Ollama is unreachable, times out, or trips `CircuitBreaker`:
  1. `PraAiDrafter::draft()` records a `pra_ai_runs` row with `outcome` = `unreachable` | `timeout` | `circuit_open` and `refusal_reason`.
  2. No partial `PraAssessment` is written; existing versions remain intact.
  3. The Review Workspace displays `aiUnavailableReason` and allows manual analyst drafting or retry once Ollama recovers.

## 3. SLA Sweep Scheduler
- Command `php artisan pra:sweep-slas` runs hourly, idempotently setting `sla_breached_at` on active non-paused requests past `sla_due_at`.
