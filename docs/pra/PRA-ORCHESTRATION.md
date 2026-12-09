# PRA Module — Orchestration & Requirement Traceability

**Module:** Product & Project Risk Assessment (`PRA`) · **Branch:** `feat/pra-module`
**ADR:** `docs/adr/0031-product-and-project-risk-assessment-architecture.md`, amended by `docs/adr/0032-pra-owner-decisions-after-gate-1.md`
**Clause Map:** `docs/pra/PRA-CLAUSE-MAP.md`
**Requirements:** `plans/pra/PRA-REQUIREMENTS.md` (ERM-13.01 → ERM-13.60)

---

## 1. Phase Plan & Agent Sequence

| Phase | Scope | Lead (R) | Agents in Order |
|---|---|---|---|
| **P0 Spec & Freeze** | All 60 IDs; ADR 0031; schema freeze; clause map; screen inventory | `architect` | `compliance-analyst` → `architect` → `ui-designer` → `qa-engineer` → `code-reviewer` |
| **P1 Intake** | ERM-13.01–13.12 | `backend-engineer` | `ui-designer` → `backend-engineer` → `frontend-engineer` → `qa-engineer` → `code-reviewer` |
| **P2 Analyst Review** | ERM-13.13–13.20 | `backend-engineer` | `ui-designer` → `backend-engineer` → `reliability-engineer` → `frontend-engineer` → `qa-engineer` → `code-reviewer` |
| **P3 AI Generation** | ERM-13.21–13.36 | `backend-engineer` | `architect` → `compliance-analyst` → `ui-designer` → `backend-engineer` → `reliability-engineer` → `frontend-engineer` → `qa-engineer` → `code-reviewer` |
| **P4 Approval & Sign-off** | ERM-13.37–13.44 | `backend-engineer` | `ui-designer` → `backend-engineer` → `frontend-engineer` → `qa-engineer` → `code-reviewer` |
| **P5 Requester View & Download** | ERM-13.45–13.52 | `frontend-engineer` | `ui-designer` → `backend-engineer` → `frontend-engineer` → `qa-engineer` → `code-reviewer` |
| **P6 Analytics & Governance** | ERM-13.53–13.60 | `backend-engineer` | `ui-designer` → `backend-engineer` → `frontend-engineer` → `compliance-analyst` → `qa-engineer` → `code-reviewer` |
| **P7 Hardening & POC Readiness** | Full regression, demo seed, run-sheet, guides | `qa-engineer` | `reliability-engineer` → `qa-engineer` → `compliance-analyst` → `code-reviewer` |

---

## 2. Standard PRA HANDOFF Block

```markdown
## HANDOFF
- Phase: PRA-P<n>
- Agent: <name> (<model>)
- Status: complete | partial | blocked
- Delivered: <files, with one line each>
- Requirement IDs satisfied: <ERM-13.xx list, each with its test name>
- Contracts touched: <schema / ADR / API / workflow definition / prompt version>
- Assumptions made: <numbered>
- Known gaps: <numbered, with the ID they affect>
- Next agent: <name>, with the exact task
- Verification run: <commands run and their results, including both DB legs where run>
```

---

## 3. Complete 60-ID Traceability Matrix (ERM-13.01 → ERM-13.60)

| ID | Requirement Summary | Phase | Owning Agent | Planned Automated Test Name | Scope Note |
|---|---|---|---|---|---|
| ERM-13.01 | Configurable request intake form | P1 | `backend-engineer` | `test_erm_13_01_configurable_intake_form_captures_all_fields` | Full |
| ERM-13.02 | Document upload at submission | P1 | `backend-engineer` | `test_erm_13_02_document_upload_stores_multiple_formats` | Full |
| ERM-13.03 | Draft save and resume | P1 | `backend-engineer` | `test_erm_13_03_draft_is_visible_only_to_requester_until_submitted` | Full |
| ERM-13.04 | Structured application selection | P1 | `backend-engineer` | `test_erm_13_04_affected_applications_select_from_register` | Full (BCMS + fallback) |
| ERM-13.05 | Multiple requester roles & departments | P1 | `backend-engineer` | `test_erm_13_05_requester_department_is_tagged_and_filterable` | Full |
| ERM-13.06 | Request categorisation & auto-routing | P1 | `backend-engineer` | `test_erm_13_06_submission_auto_routes_by_category_and_department` | Full |
| ERM-13.07 | Multiple proposed options capture | P1 | `backend-engineer` | `test_erm_13_07_multiple_options_saved_on_single_request` | Full (AI compare in P3) |
| ERM-13.08 | Mandatory field validation | P1 | `backend-engineer` | `test_erm_13_08_missing_mandatory_fields_block_submission` | Full |
| ERM-13.09 | Unique request ID & status tracking | P1 | `backend-engineer` | `test_erm_13_09_submission_generates_unique_reference_code` | Full |
| ERM-13.10 | Request withdrawal within window | P1 | `backend-engineer` | `test_erm_13_10_requester_can_withdraw_within_window_and_not_after` | Full |
| ERM-13.11 | Linkage to risk/BIA/project | P1 | `backend-engineer` | `test_erm_13_11_bi_directional_links_to_risk_process_project` | Full |
| ERM-13.12 | SLA clock start & acknowledgement | P1 | `backend-engineer` | `test_erm_13_12_submission_starts_sla_and_sends_acknowledgement` | Full |
| ERM-13.13 | Analyst intake queue & assignment | P2 | `backend-engineer` | `test_erm_13_13_analyst_queue_filters_and_assignment` | Full |
| ERM-13.14 | Structured analyst considerations | P2 | `backend-engineer` | `test_erm_13_14_analyst_considerations_attributed_separately` | Full |
| ERM-13.15 | Risk team supplementary documents | P2 | `backend-engineer` | `test_erm_13_15_analyst_documents_tagged_separately_from_requester` | Full |
| ERM-13.16 | Clarification request to requester | P2 | `backend-engineer` | `test_erm_13_16_clarification_pauses_sla_and_notifies_requester` | Full |
| ERM-13.17 | Risk categorisation & methodology | P2 | `backend-engineer` | `test_erm_13_17_analyst_selects_category_and_scoring_profile` | Full |
| ERM-13.18 | Reference to risk/control library | P2 | `backend-engineer` | `test_erm_13_18_analyst_links_library_risks_and_controls` | Full |
| ERM-13.19 | Multi-analyst collaboration | P2 | `backend-engineer` | `test_erm_13_19_two_analysts_collaborate_without_overwrite` | Full |
| ERM-13.20 | Workload dashboard & SLA flags | P2 | `reliability-engineer` | `test_erm_13_20_workload_dashboard_and_overdue_sla_flagging` | Full |
| ERM-13.21 | AI automated draft generation | P3 | `backend-engineer` | `test_erm_13_21_ai_draft_generates_structured_assessment` | Full (honest timing) |
| ERM-13.22 | AI source traceability & citation | P3 | `backend-engineer` | `test_erm_13_22_every_ai_finding_is_traceable_to_source_bundle` | Full |
| ERM-13.23 | Scoring consistency with ERM matrix | P3 | `backend-engineer` | `test_erm_13_23_ai_levels_mapped_server_side_to_scoring_profile` | Full |
| ERM-13.24 | Insufficient/ambiguous input handling | P3 | `backend-engineer` | `test_erm_13_24_vague_input_flags_assumptions_and_low_confidence` | Full |
| ERM-13.25 | Comparative assessment for options | P3 | `backend-engineer` | `test_erm_13_25_dual_option_produces_side_by_side_ratings` | Full |
| ERM-13.26 | Identification of existing risks/controls | P3 | `backend-engineer` | `test_erm_13_26_ai_references_linked_existing_risks_and_controls` | Full |
| ERM-13.27 | AI recommendation generation | P3 | `backend-engineer` | `test_erm_13_27_ai_outputs_recommendation_with_rationale` | Full |
| ERM-13.28 | Hallucination safeguard check | P3 | `backend-engineer` | `test_erm_13_28_fictitious_regulation_is_not_invented` | Full |
| ERM-13.29 | Human-in-the-loop mandatory review | P3 | `backend-engineer` | `test_erm_13_29_publishing_unfinalised_ai_draft_is_blocked` | Full |
| ERM-13.30 | Editable AI draft & change tracking | P3 | `backend-engineer` | `test_erm_13_30_analyst_edits_preserve_immutable_ai_draft` | Full |
| ERM-13.31 | AI confidence/quality indicator | P3 | `backend-engineer` | `test_erm_13_31_ai_output_carries_confidence_and_quality_signals` | Full |
| ERM-13.32 | Re-generation after additional input | P3 | `backend-engineer` | `test_erm_13_32_regeneration_retains_prior_version` | Full |
| ERM-13.33 | Configurable AI report template | P3 | `backend-engineer` | `test_erm_13_33_custom_report_template_sections_populated` | Full |
| ERM-13.34 | AI processing of uploaded documents | P3 | `backend-engineer` | `test_erm_13_34_uploaded_document_text_extracted_and_guarded` | Full |
| ERM-13.35 | Data privacy/confidentiality in AI | P3 | `compliance-analyst` | `test_erm_13_35_disabled_tenant_ai_refuses_and_logs_without_egress` | Full |
| ERM-13.36 | AI feedback loop | P3 | `backend-engineer` | `test_erm_13_36_analyst_feedback_persisted_against_ai_run` | Full |
| ERM-13.37 | Analyst finalisation of report | P4 | `backend-engineer` | `test_erm_13_37_analyst_finalisation_is_distinct_auditable_action` | Full |
| ERM-13.38 | Risk-rating-based approval routing | P4 | `backend-engineer` | `test_erm_13_38_workflow_routes_low_vs_high_rating` | Full |
| ERM-13.39 | Multi-level approval with comments | P4 | `backend-engineer` | `test_erm_13_39_multi_level_approval_carries_comments_forward` | Full |
| ERM-13.40 | Rejection and rework loop | P4 | `backend-engineer` | `test_erm_13_40_rejection_returns_to_analyst_with_reason` | Full |
| ERM-13.41 | Segregation of duties in approval | P4 | `backend-engineer` | `test_erm_13_41_requester_and_drafting_analyst_blocked_from_self_approval` | Full |
| ERM-13.42 | E-signature / formal sign-off | P4 | `backend-engineer` | `test_erm_13_42_checkbox_attestation_is_recorded_with_system_time_and_cannot_be_altered` (renamed, ADR 0032 D3) | Full under the owner's checkbox-attestation rule (ADR 0032 D3); no re-auth, hash chain or stored PDF; external providers out of scope |
| ERM-13.43 | SLA tracking across full workflow | P4 | `backend-engineer` | `test_erm_13_43_stage_events_report_elapsed_time_per_stage` | Full |
| ERM-13.44 | Conditional approval with conditions | P4 | `backend-engineer` | `test_erm_13_44_conditional_approval_creates_tracked_conditions` | Full |
| ERM-13.45 | Requester notification on completion | P5 | `backend-engineer` | `test_erm_13_45_publish_notifies_requester_with_deep_link` | Full |
| ERM-13.46 | Requester view of final report | P5 | `frontend-engineer` | `test_erm_13_46_requester_payload_excludes_internal_notes` | Full |
| ERM-13.47 | Download in PDF and Word formats | P5 | `backend-engineer` | `test_erm_13_47_report_downloads_in_pdf_and_docx` | Full (`phpword` in P5) |
| ERM-13.48 | Real-time status visibility | P5 | `frontend-engineer` | `test_erm_13_48_requester_sees_accurate_workflow_status` | Full |
| ERM-13.49 | Requester access restricted to own | P5 | `backend-engineer` | `test_erm_13_49_cross_requester_isolation_on_list_detail_download` | Full |
| ERM-13.50 | Query/comment on published report | P5 | `backend-engineer` | `test_erm_13_50_requester_post_publish_comment_routes_to_analyst` | Full |
| ERM-13.51 | Historical request repository | P5 | `backend-engineer` | `test_erm_13_51_requester_searches_historical_requests` | Full |
| ERM-13.52 | Re-submission linkage | P5 | `backend-engineer` | `test_erm_13_52_resubmission_links_to_original_request_history` | Full |
| ERM-13.53 | Volume & turnaround dashboard | P6 | `backend-engineer` | `test_erm_13_53_volume_and_turnaround_metrics_computed_from_rows` | Full |
| ERM-13.54 | Risk distribution reporting | P6 | `backend-engineer` | `test_erm_13_54_rating_distribution_aggregates_by_quarter` | Full |
| ERM-13.55 | AI usage & override tracking | P6 | `backend-engineer` | `test_erm_13_55_ai_override_report_tracks_rating_changes` | Full |
| ERM-13.56 | High/Critical ERM register linkage | P6 | `backend-engineer` | `test_erm_13_56_high_critical_prompts_register_linkage_without_residual_write` | Full |
| ERM-13.57 | Full lifecycle audit trail export | P6 | `backend-engineer` | `test_erm_13_57_audit_trail_export_covers_full_lifecycle` | Full |
| ERM-13.58 | Bottleneck/exception reporting | P6 | `backend-engineer` | `test_erm_13_58_sla_breach_bottleneck_report_by_stage` | Full |
| ERM-13.59 | Board/management pipeline report | P6 | `backend-engineer` | `test_erm_13_59_pipeline_board_pack_renders_pdf` | Partial (PDF board pack; PPTX out of scope) |
| ERM-13.60 | Role-based access to analytics | P6 | `backend-engineer` | `test_erm_13_60_department_head_scoped_to_own_department_analytics` | Full |

---

## HANDOFF
- Phase: PRA-P0
- Agent: architect (opus)
- Status: complete
- Delivered:
  - `docs/adr/0031-product-and-project-risk-assessment-architecture.md`
  - `database/migrations/2026_12_09_100001_create_pra_tables.php`
  - `tests/Feature/Pra/PraSchemaFreezeTest.php`
  - `docs/pra/PRA-ORCHESTRATION.md`
- Requirement IDs satisfied: Spec & schema freeze for ERM-13.01–13.60
- Contracts touched: ADR 0031, 15 frozen `pra_*` tables, `PraSchemaFreezeTest`
- Next agent: `ui-designer`, to produce `docs/ui/pra/00-screen-index.md`.

---

## 4. Fix cycle 1: after gate 1 failed (ADR 0032)

Gate 1 failed with 32 numbered defects (qa-engineer, 2026-12-09). The owner then gave five binding
decisions, which **ADR 0032** records along with a ruling on every defect. The architect found five
more defects while reading the code; they are numbered **A1–A5**.

**The schema is already amended.** `2026_12_09_100001_create_pra_tables.php` was changed in place.
`PraSchemaFreezeTest` (3 tests) is green on MariaDB and on MySQL 8.0.46. Until B1 lands, the
sign-off path is red against the new `pra_signatures` shape. That is expected.

### 4.1 Sequence

| Step | Agent | Task |
|---|---|---|
| QA-0 | `qa-engineer` | Before B1, or in parallel with it, rewrite the tests that owner decisions withdrew or reversed (§4.5). Nothing else is weakened, and the 27 defect tests stay red until fixed. |
| B1–B6 | `backend-engineer` | §4.3, in order. B1 comes first, because everything binds to it. |
| F1–F9 | `frontend-engineer` | §4.4, against the real B-endpoints, verified in a browser. |
| C | `compliance-analyst` | Clause map §6.1 E2/E3 and §6.2 G1–G9 rows, and `PRA-DPIA-AND-13-35-EVIDENCE.md`. These record the E2 reversal and its NDPA reasoning (ADR 0032 D4) and the withdrawn G items (D3). |
| G1 | `qa-engineer` | Gate 1: PRA filter on both DB legs, plus the shared files listed in §4.6 |
| G2 | `code-reviewer` | Gate 2: read-only veto |

Any defect fix after G1 or G2 restarts the cycle at `qa-engineer`.

### 4.2 Defect → ruling → owner → test

The B and F codes refer to §4.3 and §4.4. "new" means the brief's owner writes the test. "QA-0" means
the qa-engineer rewrites it.

| # | Defect | ADR 0032 | Owner | Test (in `tests/Feature/Pra/` unless named) |
|---|---|---|---|---|
| 1 | Publish bypasses approval | D6.1 | B2 | `publish_is_refused_while_approval_is_still_pending`, `publish_is_refused_after_a_rejection_returned_the_request_to_the_analyst` |
| 2 | `decide` accepts a task from another request | D6.2 | B3 | `decide_rejects_a_task_that_belongs_to_a_different_request` |
| 3 | No policy `authorize` | D6.3 | B2 | `approval_screen_is_not_open_to_approvers_for_another_users_draft`, `queue_does_not_expose_or_claim_a_requesters_draft`, `risk_team_cannot_attach_considerations_to_a_requesters_draft`, `ai_generation_does_not_move_a_requesters_private_draft`; new `every_pra_controller_action_authorizes_against_a_policy` |
| 4 | No state-machine guards | D6.1 + transition table | B2 | `ai_generation_on_a_published_request_does_not_reset_its_status`, `finalise_cannot_reopen_an_already_published_request`; new `every_transition_outside_the_table_is_refused` |
| 5 | Unapproved report downloadable | D6.5 | B2, F3 | `requester_cannot_download_the_report_before_it_is_approved` |
| 6 | Analyst can reply as the requester | D6.6 | B2, F8 | `only_the_requester_can_answer_a_clarification_and_resume_the_sla_clock` |
| 7 | No rating is routed as Medium | D6.7, D1.7 | B3 | `an_assessment_with_no_rating_cannot_be_finalised_and_silently_routed_as_medium` |
| 8 | Register link ignores the rating and is not idempotent | D6.8 | B5 | `high_or_critical_register_link_is_refused_for_a_low_rated_request_and_is_idempotent` |
| 9 | G5 append-only | D3.1 (applies) | B1 | `g5_signature_rows_cannot_be_updated_or_deleted` (QA-0 changes the `sign()` helper only) |
| 10 | G5 hash chain, G8 export | **withdrawn** (D3) | — | QA-0: `g5_a_second_decision_on_the_same_task_writes_no_second_attestation` (B3 makes it pass) |
| 11 | G1a/G3/G4 columns | G4 applies; G1a and G3 **withdrawn** | B1, B3 | QA-0: `g4_the_attestation_holds_the_statement_shown_the_level_the_decision_and_the_version` |
| 12 | G2 stored PDF | **withdrawn** (D3) | B1 (A2), B3 | QA-0: `g3r_an_approve_without_the_attestation_ticked_is_refused_at_the_service_layer_and_persists_nothing`, `g2r_a_locked_final_and_its_findings_cannot_be_altered_so_a_re_rendered_report_matches_what_was_attested`, `the_report_lists_every_attestation_with_level_decision_and_system_clock_wording` |
| 13 | G9 Word not labelled | D2.3 (applies) | B5 | `g9_the_word_copy_is_labelled_unsigned` (unchanged) |
| 14 | TOTP bypass | **withdrawn** (no re-auth) | B3 deletes `reauthenticate()` | — |
| 15 | E5 no endpoint block | D4 E5 | B4 | `e5_ai_is_refused_when_the_resolved_endpoint_is_not_self_hosted` |
| 16 | E1 no resolved-host readout | D4 E1 | B4, F7 | new `e1_the_pra_admin_page_reports_the_resolved_ai_host_and_its_classification` |
| 17 | E3 `raw_response_json` retention | D4 E3 | B4, B6 | new `e3_raw_ai_responses_older_than_the_retention_window_are_purged_and_the_draft_is_kept` |
| 18 | Failed AI job stuck in `ai_drafting` | D6.18 | B4 | `a_failed_ai_job_does_not_leave_the_request_stuck_in_ai_drafting` |
| 19 | Graph link keyed on `reference_code` | D6.19 (+A4) | B4 | `a_link_made_at_intake_survives_the_reference_code_change_and_reaches_the_ai_bundle` |
| 20 | Fixture 4 not traversed | D6.20 | B4 | `fixture_4_risks_linked_to_an_affected_application_reach_the_ai_bundle` |
| 21 | 13.33 back-fill | D6.21 | B4, F6 | `a_template_section_the_model_omitted_is_not_filled_with_the_unrecognised_references_list` |
| 22 | Audit export reads the wrong columns | D6.22 | B5 | `audit_export_carries_actor_and_timestamp_for_every_event` |
| 23 | Approve writes no audit row | D6.22 | B3 | `approve_decision_writes_an_audit_entry` |
| 24 | `pra:sweep-slas` not scheduled | D6.24 | B6 | `pra_sweep_slas_is_registered_in_the_scheduler`; new `pra_prune_ai_responses_is_registered_in_the_scheduler` |
| 25 | No period filter | D5 | B5, F4, F5 | new `analytics_filter_by_quarter_uses_the_tenants_period_and_exports`; strengthened `test_erm_13_53_*`, `test_erm_13_54_*` |
| 26 | No condition-close route | D6.26 | B5, F2 | new `a_condition_can_be_satisfied_or_waived_with_a_note_and_the_closing_review_is_refused_while_one_is_open`; strengthened `test_erm_13_44_*` |
| 27, 28 | Nav: 26 sections, 148 routes | D6.27 | B6 | `tests/Feature/Inertia/NavigationPermissionGateTest.php` (section list + `_26_` rename, route count + comment) |
| 29 | docx refused by the guard test | D2.4 | B5 | `tests/Feature/DocumentOutputTest.php`: `excel_is_accepted_as_an_alias_html_and_pptx_are_refused_and_docx_is_produced` |
| 30 | pint | D6.30 | B6 | `vendor/bin/pint --test` |
| 31 | phpstan (41 errors) | D6.31 | B6 | phpstan on PRA paths: 0 errors, no new baseline entries |
| 32 | `criticality` dead read | D6.32 | B4 | `affected_applications_carry_register_metadata_and_unknown_ids_are_not_stored_as_free_text` (no `criticality` key) |
| A1 | `assignee` key read by nothing | D1.2 | B3 | new `the_shipped_pra_workflow_offers_every_approval_task_to_its_configured_role`; `tests/Feature/Workflow/ApprovalMigrationTest.php:59` changes 10 → 11 |
| A2 | Locked final is mutable | D3.4 | B1 | QA-0 `g2r_*` (above) |
| A3 | Prompt never fitted to `num_ctx` | D4 | B4 | new `an_oversized_bundle_is_fitted_to_the_declared_window_and_the_cuts_are_recorded`, `the_pra_input_budget_is_derived_from_num_ctx_and_max_tokens` |
| A4 | Arbitrary relationship-type fallback | D6.19 | B4 | covered by #19 |
| A5 | docx reachable on every surface | D2.1 | B5 | new `tprm_registers_refuse_word_with_422_not_500`, `erm_executive_and_regulatory_reports_render_word_with_the_editable_copy_header` |

**Tests the owner decisions add** (written by B's owner):
- D1: `the_approver_roles_come_from_the_published_workflow_not_code`. The designer re-publishes L1 to `head-of-erm`, and the next submission is offered to `head-of-erm`.
- D1: `a_definition_with_an_approval_node_without_a_reject_edge_is_refused_at_submit`.
- D1: `a_definition_naming_a_role_without_pra_approval_act_is_refused_at_submit`.
- D1: `critical_goes_through_risk_manager_head_of_erm_and_cro`.
- D1: `head_of_erm_role_exists_with_the_risk_manager_grants_and_the_analyst_view`.
- D4: `learning_examples_are_never_citable_sources`.
- D4: `learning_respects_the_budget_share_lookback_and_limits`.
- D4: `learning_is_off_when_the_tenant_turns_it_off`.
- D5: `the_per_analyst_view_requires_pra_analytics_analyst`.
- D5: `return_clarification_and_withdrawal_require_a_reason_code_and_are_reported_by_level`.
- D5: `pipeline_ageing_uses_the_configured_buckets`.
- D5: `sla_met_is_measured_when_the_request_leaves_the_active_statuses`.
- D5: `pra_custom_report_sections_render_in_pdf_xlsx_csv_and_docx`.
- D5: `the_pra_requests_grid_exports_csv_and_xlsx_scoped_per_department`.

### 4.3 Brief: `backend-engineer` (opus)

Read ADR 0031, then ADR 0032, then `docs/DEVELOPMENT_STANDARD.md`. Do not touch the migration;
the architect owns the freeze. For each package, write its "new" tests from §4.2.

- **B1 — Models against the amended freeze.**
  - `PraSignature`:
    - new `$fillable`;
    - `UPDATED_AT = null`;
    - `updating`/`deleting` throw `AuditTrailIsAppendOnly`.
  - `PraAssessment` refuses `updating` once it is locked. `PraFinding` refuses writes under a locked assessment (A2).
  - `PraCondition`: `closed_at`, `closed_by`, `closure_note`; statuses `open`, `satisfied`, `waived`.
  - `PraAiRun`: `context_manifest` cast to array.
  - `PraStageEvent`: `reason_code`.
- **B2 — State machine and authorisation (1, 3, 4, 5, 6).**
  - `App\Services\Pra\PraStateMachine` uses the ADR 0032 transition table and `lockForUpdate`.
  - It writes the stage event and the audit row.
  - Every status write in `app/Services/Pra/*` and in `PraRequestBinding` goes through it. Delete the duplicated private `transitionStage()` helpers.
  - `PraRequestPolicy` gains the abilities in D6.3. Every PRA controller action authorizes.
  - The queue query excludes `draft`.
  - Download gating follows D6.5. Clarification replies are requester-only.
- **B3 — Approval and attestation (2, 7, 10–14, 23, A1; D1, D3).**
  - Add `WorkflowLibrary::praAssessmentApproval()` with canonical keys and three levels, and a reject edge on every approval node.
  - Delete `ensureDefaultDefinition()`. Submit through `startFor()`.
  - Add `PraApprovalDefinitionGuard`.
  - `PraRequestBinding::gate()` returns `decideApproval`. `decide` resolves the task per D6.2 and calls `canAct()`.
  - Move `ElectronicSignoffService` to `App\Services\Pra\PraSignoffService` and delete `app/Services/Signoff/`.
  - `attested` is required for approve. `config('pra.signoff.statement')` is rendered into the row. `signed_at` is `now()`. One row per task.
  - Reject requires `reason` and `reason_code`.
  - Delete every `?? 'Medium'`.
  - Add the `head-of-erm` role (catalogue, `config/authorization.php`, the `config/sso.php` comment).
  - Add the `pra.analytics.analyst` permission (catalogue description; added to `$riskManager`, so `head-of-erm` and the CRO inherit it).
  - Audit rows `pra_approved_level` and `pra_signed`.
- **B4 — AI (15–21, 32, A3, A4; D4).**
  - E5 host check in `PraAiPolicy`.
  - `PraLearningContext` per D4.
  - Bundle fitting in the D4 order, with `context_manifest`.
  - `PRIOR:`/`FB:` are non-citable in `PraCitationChecker`.
  - Bump the prompt to `pra.draft.v2`.
  - `GeneratePraDraftJob::failed()` plus the `from:` revert.
  - Graph node on `source_model_type`/`source_model_id`; delete the A4 fallback; add the fixture 4 traversal.
  - Missing template sections are set to `null` and listed in `_missing`.
  - `pra:prune-ai-responses` command, with config keys in `config/pra.php` (`ai.learning.*`, `ai.self_hosted_hosts`, `ai.raw_response_retention_days`, `ai.traversal_types`, `graph.relationship_code`).
  - Admin-page props for the E1 panel.
  - Remove the dead `criticality` read.
- **B5 — Reporting and analytics (8, 13, 22, 25, 26, 29, A5; D2, D5).**
  - `DocumentRenderer::normalise($format, $offered)` and the generic Word header.
  - TPRM registers pass `$offered` without docx.
  - Word on ERM executive and regulatory, the queue, and the custom report.
  - PRA Word label.
  - Update `DocumentOutputTest`.
  - Extend `PraAnalyticsService` with the D5 metrics; period filtering goes through `PeriodService`.
  - Custom report sections (`sectionsFor(User)`) through `ReportDataService`.
  - `App\Grids\Definitions\Pra\PraRequestsGrid`.
  - `pra.reason_codes.*` config.
  - Condition PATCH route per D6.26, and refuse `recordPostLaunchReview` while a condition is open.
  - Register link per D6.8.
  - Audit export per D6.22.
- **B6 — Schedule and hygiene (24, 27, 28, 30, 31).**
  - `routes/console.php`: `pra:sweep-slas` hourly and `pra:prune-ai-responses` daily, both no-op while the flag is off.
  - `NavigationPermissionGateTest`: 26 / 148.
  - `ApprovalMigrationTest`: 11.
  - Any role-enumerating test gains `head-of-erm`.
  - pint clean, and phpstan at 0 errors with no new baseline entries.

### 4.4 Brief: `frontend-engineer` (sonnet)

Build against B's real payloads. Verify every screen in a browser, as the requester, an analyst, a
risk manager, the head of ERM and the CRO. Add no nav entries.

- **F1 — Approval screen** (`Pages/Pra/Approval/Show.jsx`).
  - Remove the password and TOTP fields.
  - Add one checkbox with the server-rendered statement beside it.
  - Approve is disabled until the box is ticked; the server enforces it too.
  - Reject needs a reason-code select plus the reason text.
  - List the levels: name, decided by, decision, and "Signed (in-app attestation) … time recorded by the system clock".
  - Never use the words "digital signature".
- **F2 — Conditions panel** on the approval and request pages: owner, due date, status, and close as satisfied or waived with a required note (13.44).
- **F3 — Downloads.** PDF and Word buttons, shown only when D6.5 allows. A note says the Word copy is editable and is not the signed record.
- **F4 — PRA analytics page.**
  - A period selector with tenant quarters, months and years, defaulting to the current quarter.
  - Tabs: Overview, Trends (BU, category, rating), SLA & ageing, Returns & reasons, and Analysts. The Analysts tab only appears with `pra.analytics.analyst`.
  - Export links go to the custom report (with the period pre-filled) and to the PRA requests grid export. There is no client-side CSV.
- **F5 — Custom report page.**
  - Add PRA sections where offered.
  - Add a Word option in the format menu.
  - Add a Word option on the ERM Executive and Regulatory report actions.
- **F6 — AI draft screen.**
  - "What the model read": included, truncated and omitted sources from `context_manifest`.
  - "Learned from": the prior assessments and feedback used, linked for the risk team only.
  - Missing template sections are flagged "Not drafted — analyst to write".
- **F7 — PRA admin landing:** a read-only "AI data handling" panel (E1).
- **F8 — Clarification reply** is rendered for the requester only.
- **F9 — Workflow designer:** open, edit and publish `pra_assessment_approval` in the existing designer, and confirm the guard message (D1.5) surfaces on the next PRA submission. No designer code change is expected.

### 4.5 QA-0: tests withdrawn or reversed by owner decision

| Current test | Becomes |
|---|---|
| `PraQaGateDefectsTest::g5_signature_rows_are_hash_chained` | `g5_a_second_decision_on_the_same_task_writes_no_second_attestation` |
| `PraQaGateDefectsTest::g1_g3_g4_signature_records_statement_content_hash_and_reauth_evidence` | `g4_the_attestation_holds_the_statement_shown_the_level_the_decision_and_the_version` |
| `PraQaGateDefectsTest::g2_the_signed_pdf_bytes_are_stored_and_the_stored_file_matches_the_recorded_hash` | `g3r_an_approve_without_the_attestation_ticked_is_refused_at_the_service_layer_and_persists_nothing` |
| `PraQaGateDefectsTest::g2_the_downloaded_signed_report_is_byte_identical_to_what_was_signed` | `g2r_a_locked_final_and_its_findings_cannot_be_altered_so_a_re_rendered_report_matches_what_was_attested` + `the_report_lists_every_attestation_with_level_decision_and_system_clock_wording` |
| `PraQaGateDefectsTest::sign()` helper | Decides a real task with `attested => true` (keeps `g5_signature_rows_cannot_be_updated_or_deleted` and `g9_*` meaningful) |
| `PraQaGateTest::a_failed_reauth_persists_nothing_conditions_comments_or_signature` | `a_missing_attestation_persists_nothing_conditions_comments_or_signature` |
| `PraQaGateTest::signing_requires_credentials_at_the_service_layer_not_only_in_the_ui` | `approving_requires_the_attestation_at_the_service_layer_not_only_in_the_ui` |
| `PraQaGateTest::high_risk_goes_through_two_levels_and_each_level_signs_with_a_different_signer` | Same name; levels become `risk_manager_approval` → `head_of_erm_approval` |
| `PraQaGateTest::e2_stored_feedback_text_does_not_appear_in_the_next_prompt` | **Reversed:** `e2_prior_feedback_and_approved_assessments_of_this_tenant_reach_the_next_prompt_and_another_tenants_never_do` (marker present for own tenant, absent for a second org) |
| `PraQaGateTest::e2_pra_reaches_a_model_only_through_the_llm_gateway_and_never_reads_feedback_into_a_prompt` | `e2_pra_reaches_a_model_only_through_the_llm_gateway_and_reads_feedback_only_through_the_learning_context` (only `PraLearningContext` may reference `PraFeedback`) |
| `PraApprovalTest::test_erm_13_42_in_app_esignature_requires_reauth_and_hashes_pdf` | `test_erm_13_42_checkbox_attestation_is_recorded_with_system_time_and_cannot_be_altered` |

### 4.6 Verification for gate 1

- `php artisan test --filter=Pra` must pass on MariaDB 10.4 **and** MySQL 8.0.46. Locally, MySQL 8 is the `riskerm-mysql8-pra` container: `DB_HOST=127.0.0.1 DB_PORT=3317 DB_USERNAME=root DB_PASSWORD=root`.
- The shared files below must pass on both legs:
  - `NavigationPermissionGateTest`
  - `DocumentOutputTest`
  - `Workflow/ApprovalMigrationTest`
  - `Workflow/DesignerRoundTripTest`
  - `RouteAuthorizationTest`
  - `PermissionCatalogCoversRoutesTest`
  - `LlmGatewayGuardTest`
  - `NoSelfUpdatingTimestampColumnsTest`
  - the TPRM report controller tests
  - `SsoProvisioningTest`
  - `ScimProvisioningTest`
- `vendor/bin/pint --test` passes, and phpstan on the PRA paths reports 0 errors.
- The full suite is run by the main session, not by a subagent: one run at a time per database.
