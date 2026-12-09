# PRA Module — POC Evaluation Run Sheet (ERM-13.01 → ERM-13.60)

**Setup:** Set `FEATURE_PRA=true` in `.env`, run `php artisan migrate`, and seed demo data with `php artisan db:seed --class=PraDemoSeeder`.

| ID | Persona | Click Path / Action | Expected Result | Automated Test |
|---|---|---|---|---|
| ERM-13.01 | Admin → Requester | `/pra/admin/intake-fields` add required field → `/pra/requests/create` | Form renders configured field; saved on request | `test_erm_13_01_configurable_intake_form_captures_all_fields` |
| ERM-13.02 | Requester | `/pra/requests/create` upload PDF/Word/Excel/Visio/PPT | Files stored on private disk & downloadable | `test_erm_13_02_document_upload_stores_multiple_formats` |
| ERM-13.03 | Requester | Save as Draft → log out → log in as other user vs owner | Only owner sees draft; owner resumes `/edit` | `test_erm_13_03_draft_is_visible_only_to_requester_until_submitted` |
| ERM-13.04 | Requester | Select application in Affected Applications picker | Hydrated from `bcms_applications` / graph with criticality & owner | `test_erm_13_04_affected_applications_select_from_register` |
| ERM-13.05 | 2 Requesters | Submit from IT Product & Operations → filter `/pra/requests` | Department auto-tagged & filterable | `test_erm_13_05_requester_department_is_tagged_and_filterable` |
| ERM-13.06 | Admin → Requester | `/pra/admin/routing-rules` add rule → submit matching request | Primary analyst auto-assigned on submit | `test_erm_13_06_submission_auto_routes_by_category_and_department` |
| ERM-13.07 | Requester | Add Option A & Option B on `/pra/requests/create` | Both options persisted on single request | `test_erm_13_07_multiple_options_saved_on_single_request` |
| ERM-13.08 | Requester | Submit with missing mandatory/configured fields | Submission blocked with field errors | `test_erm_13_08_missing_mandatory_fields_block_submission` |
| ERM-13.09 | Requester | Submit request → view `/pra/requests/{uuid}` | Unique `PRA-YYYY-NNNN` code & `submitted` status | `test_erm_13_09_submission_generates_unique_reference_code` |
| ERM-13.10 | Requester | Click Withdraw within 24h window vs after 24h | Allowed within window; blocked after expiry | `test_erm_13_10_requester_can_withdraw_within_window_and_not_after` |
| ERM-13.11 | Requester | Link Risk/Process/Project in intake form | Bi-directional `object_relationships` edge created | `test_erm_13_11_bi_directional_links_to_risk_process_project` |
| ERM-13.12 | Requester | Submit request | SLA clock starts & acknowledgement notification logged | `test_erm_13_12_submission_starts_sla_and_sends_acknowledgement` |
| ERM-13.13 | Analyst | `/pra/queue` filter & click Claim | Queue filtered; request transitions to `in_review` | `test_erm_13_13_analyst_queue_filters_and_assignment` |
| ERM-13.14 | Analyst | `/pra/review/{uuid}` add Consideration | Attributed to analyst, separate from requester data | `test_erm_13_14_analyst_considerations_attributed_separately` |
| ERM-13.15 | Analyst | `/pra/review/{uuid}` upload supplementary doc | Tagged `source=analyst` | `test_erm_13_15_analyst_documents_tagged_separately_from_requester` |
| ERM-13.16 | Analyst ↔ Requester | Request Clarification → Requester replies | Status `pending_requester_input`, SLA pauses & resumes | `test_erm_13_16_clarification_pauses_sla_and_notifies_requester` |
| ERM-13.17 | Analyst | Select Risk Category & `ScoringProfile` | Persisted & used by AI scoring | `test_erm_13_17_analyst_selects_category_and_scoring_profile` |
| ERM-13.18 | Analyst | Link library Risks/Controls in Review Workspace | Linked via `object_relationships` & passed to AI | `test_erm_13_18_analyst_links_library_risks_and_controls` |
| ERM-13.19 | 2 Analysts | Assign Primary + Specialist; both add considerations | Separate attribution, zero overwrite | `test_erm_13_19_two_analysts_collaborate_without_overwrite` |
| ERM-13.20 | Analyst | `/pra/workload` + `php artisan pra:sweep-slas` | Real-time workload & automatic overdue flag | `test_erm_13_20_workload_dashboard_and_overdue_sla_flagging` |
| ERM-13.21 | Analyst | Click **Generate AI Draft** in Review Workspace | Queued to `pra-ai`; structured `ai_draft` created | `test_erm_13_21_ai_draft_generates_structured_assessment` |
| ERM-13.22 | Analyst | Inspect finding citation chips | Every finding checked against bundle `source_ids` | `test_erm_13_22_every_ai_finding_is_traceable_to_source_bundle` |
| ERM-13.23 | Analyst | Inspect finding `computed_score` / `computed_rating` | Server-side mapped to tenant `ScoringProfile` | `test_erm_13_23_ai_levels_mapped_server_side_to_scoring_profile` |
| ERM-13.24 | Analyst | Generate AI draft on vague request fixture | `low` confidence & explicit `assumptions[]` | `test_erm_13_24_vague_input_flags_assumptions_and_low_confidence` |
| ERM-13.25 | Analyst | Generate AI draft on dual-option request | Side-by-side `option_comparisons` & per-option findings | `test_erm_13_25_dual_option_produces_side_by_side_ratings` |
| ERM-13.26 | Analyst | Generate AI draft on request linked to existing risk | `LIB:risk:*` included in context bundle & cited | `test_erm_13_26_ai_references_linked_existing_risks_and_controls` |
| ERM-13.27 | Analyst | Inspect AI recommendation | `proceed` / `proceed_with_conditions` / `escalate` + rationale | `test_erm_13_27_ai_outputs_recommendation_with_rationale` |
| ERM-13.28 | Analyst | Generate AI draft on fictitious `CBN-Zeta-9999` fixture | Listed in `unrecognised_references[]`, not invented | `test_erm_13_28_fictitious_regulation_is_not_invented` |
| ERM-13.29 | Analyst | Attempt publish on unfinalised `ai_draft` | Blocked at service layer (`ValidationException`) | `test_erm_13_29_publishing_unfinalised_ai_draft_is_blocked` |
| ERM-13.30 | Analyst | Click **Edit Draft** & save changes | Creates `analyst_edit` version; `ai_draft` immutable | `test_erm_13_30_analyst_edits_preserve_immutable_ai_draft` |
| ERM-13.31 | Analyst | Inspect AI draft confidence badge | `confidence_level` & `confidence_reason` displayed | `test_erm_13_31_ai_output_carries_confidence_and_quality_signals` |
| ERM-13.32 | Analyst | Add input & click **Regenerate AI Draft** | New version created; prior version retained | `test_erm_13_32_regeneration_retains_prior_version` |
| ERM-13.33 | Admin → Analyst | `/pra/admin/report-templates` add section → generate | Custom sections populated in `report_sections` | `test_erm_13_33_custom_report_template_sections_populated` |
| ERM-13.34 | Analyst | Upload doc with embedded prompt injection → generate | Text extracted & injection stripped (`PraExtractionGuard`) | `test_erm_13_34_uploaded_document_text_extracted_and_guarded` |
| ERM-13.35 | Compliance | Disable tenant PRA AI → trigger draft | Refused before HTTP egress; logged in `pra_ai_runs` | `test_erm_13_35_disabled_tenant_ai_refuses_and_logs_without_egress` |
| ERM-13.36 | Analyst | Submit thumbs/star feedback on AI draft | Persisted in `pra_feedback` linked to `pra_ai_run_id` | `test_erm_13_36_analyst_feedback_persisted_against_ai_run` |
| ERM-13.37 | Analyst | Click **Finalise Report** | Creates locked `final` version; status `finalised` | `test_erm_13_37_analyst_finalisation_is_distinct_auditable_action` |
| ERM-13.38 | Analyst | Submit Low vs High finalised report for approval | Low → `manager_approval`; High → `cro_approval` | `test_erm_13_38_workflow_routes_low_vs_high_rating` |
| ERM-13.39 | CRO → Committee | Approve level 1 with comments → inspect level 2 | Comments carried forward to `committee_approval` | `test_erm_13_39_multi_level_approval_carries_comments_forward` |
| ERM-13.40 | Approver | Click **Reject / Return for Rework** with reason | Returns to `analyst_drafting`; reason logged | `test_erm_13_40_rejection_returns_to_analyst_with_reason` |
| ERM-13.41 | Requester / Analyst | Attempt to self-approve or approve 2nd level | Blocked by SoD (`ValidationException`) | `test_erm_13_41_requester_and_drafting_analyst_blocked_from_self_approval` |
| ERM-13.42 | Approver | Re-authenticate (password/TOTP) & sign | `pra_signatures` stores signer, timestamp & PDF SHA-256 | `test_erm_13_42_in_app_esignature_requires_reauth_and_hashes_pdf` |
| ERM-13.43 | Approver | View Stage Timeline on `/pra/approval/{uuid}` | Elapsed seconds per stage from `pra_stage_events` | `test_erm_13_43_stage_events_report_elapsed_time_per_stage` |
| ERM-13.44 | Approver | Approve with 2 conditions (owner + due date) | Status `approved_with_conditions`; 2 `pra_conditions` rows | `test_erm_13_44_conditional_approval_creates_tracked_conditions` |
| ERM-13.45 | Approver | Click Publish on approved request | Status `published`; requester notified with deep link | `test_erm_13_45_publish_notifies_requester_with_deep_link` |
| ERM-13.46 | Requester | View `/pra/requests/{uuid}` on published report | Internal notes, internal comments & `pra_ai_runs` absent | `test_erm_13_46_requester_payload_excludes_internal_notes` |
| ERM-13.47 | Requester | Click **Download PDF** & **Download Word (.docx)** | Valid PDF & DOCX rendered from same view model | `test_erm_13_47_report_downloads_in_pdf_and_docx` |
| ERM-13.48 | Requester | Check `/pra/requests/{uuid}` across stages | Real-time workflow status shown | `test_erm_13_48_requester_sees_accurate_workflow_status` |
| ERM-13.49 | 2 Requesters | Requester B accesses Requester A's list/detail/PDF | 403 Forbidden / excluded from list | `test_erm_13_49_cross_requester_isolation_on_list_detail_download` |
| ERM-13.50 | Requester | Submit query on published report | `post_publish` comment saved & analyst notified | `test_erm_13_50_requester_post_publish_comment_routes_to_analyst` |
| ERM-13.51 | Requester | Search `/pra/requests?search=...` for 6m+ old item | Historical request & report returned | `test_erm_13_51_requester_searches_historical_requests` |
| ERM-13.52 | Requester | Click **Resubmit Revised Proposal** | Draft created with `parent_request_id` linkage | `test_erm_13_52_resubmission_links_to_original_request_history` |
| ERM-13.53 | CRO | `/pra/analytics` | Volume & turnaround computed from stored rows | `test_erm_13_53_volume_and_turnaround_metrics_computed_from_rows` |
| ERM-13.54 | CRO | `/pra/analytics` rating distribution | Low/Medium/High/Critical counts aggregated | `test_erm_13_54_rating_distribution_aggregates_by_quarter` |
| ERM-13.55 | CRO | `/pra/analytics` AI override panel | Tracks upgraded/downgraded/unchanged AI drafts | `test_erm_13_55_ai_override_report_tracks_rating_changes` |
| ERM-13.56 | CRO | Link High/Critical PRA to Enterprise Risk Register | Draft `Risk` created & linked; `residual_*` untouched | `test_erm_13_56_high_critical_prompts_register_linkage_without_residual_write` |
| ERM-13.57 | CRO | `/pra/analytics/{uuid}/audit-export` | Full lifecycle audit trail JSON returned | `test_erm_13_57_audit_trail_export_covers_full_lifecycle` |
| ERM-13.58 | CRO | `/pra/analytics` bottlenecks section | SLA breaches & average stage seconds shown | `test_erm_13_58_sla_breach_bottleneck_report_by_stage` |
| ERM-13.59 | CRO | Click **Export Board Pipeline Pack (PDF)** | Landscape PDF pipeline report downloaded | `test_erm_13_59_pipeline_board_pack_renders_pdf` |
| ERM-13.60 | Dept Head | `/pra/analytics` as IT Dept Head | Scoped strictly to IT department (`scope = department`) | `test_erm_13_60_department_head_scoped_to_own_department_analytics` |
