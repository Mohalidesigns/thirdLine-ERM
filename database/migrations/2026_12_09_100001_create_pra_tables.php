<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PRA schema freeze — ADR 0031, amended in place by ADR 0032.
 *
 * Amended in place, not by a second migration, because this file had never
 * been committed, deployed or run on a shared database when ADR 0032 was
 * written: no database anywhere holds the earlier shape. From the commit that
 * first ships it, ADR 0031 §4 binds — any change is a new migration and a new ADR.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pra_requests', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->unsignedBigInteger('organization_id')->index();
            $table->string('reference_code', 40);
            $table->string('title', 255);
            $table->string('request_type', 40)->default('new_product');
            $table->unsignedBigInteger('business_unit_id')->nullable()->index();
            $table->string('department_name', 150)->nullable();
            $table->unsignedBigInteger('requester_id')->index();
            $table->string('status', 40)->default('draft')->index();
            $table->string('urgency', 20)->default('medium');
            $table->unsignedBigInteger('risk_category_id')->nullable();
            $table->unsignedBigInteger('scoring_profile_id')->nullable();
            $table->text('current_process')->nullable();
            $table->text('proposed_process')->nullable();
            $table->text('justification')->nullable();
            $table->json('impact_summary')->nullable();
            $table->text('comments')->nullable();
            $table->json('custom_attributes')->nullable();
            $table->json('affected_applications')->nullable();
            $table->unsignedBigInteger('parent_request_id')->nullable()->index();
            $table->dateTime('submitted_at')->nullable();
            $table->dateTime('withdrawn_at')->nullable();
            $table->dateTime('sla_started_at')->nullable();
            $table->dateTime('sla_due_at')->nullable();
            $table->dateTime('sla_paused_at')->nullable();
            $table->unsignedInteger('sla_paused_seconds')->default(0);
            $table->dateTime('sla_breached_at')->nullable();
            $table->dateTime('finalised_at')->nullable();
            $table->dateTime('published_at')->nullable();
            $table->date('post_launch_review_due_at')->nullable();
            $table->dateTime('post_launch_reviewed_at')->nullable();
            $table->string('post_launch_review_outcome', 40)->nullable();
            $table->text('post_launch_review_notes')->nullable();
            $table->dateTime('closed_at')->nullable();
            $table->string('overall_rating', 30)->nullable();
            $table->string('recommendation', 40)->nullable();
            $table->nullableTimestamps();
            $table->softDeletes();

            $table->unique(['organization_id', 'reference_code']);
        });

        Schema::create('pra_request_options', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id')->index();
            $table->unsignedBigInteger('pra_request_id')->index();
            $table->string('option_code', 20);
            $table->string('title', 255);
            $table->text('description')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->nullableTimestamps();

            $table->unique(['pra_request_id', 'option_code']);
        });

        Schema::create('pra_documents', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id')->index();
            $table->unsignedBigInteger('pra_request_id')->index();
            $table->unsignedBigInteger('uploaded_by')->index();
            $table->string('source', 20)->default('requester');
            $table->string('original_filename', 255);
            $table->string('storage_path', 500);
            $table->string('mime_type', 150)->nullable();
            $table->unsignedBigInteger('file_size_bytes')->default(0);
            $table->longText('extracted_text')->nullable();
            $table->string('extraction_status', 30)->default('pending');
            $table->nullableTimestamps();
        });

        Schema::create('pra_considerations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id')->index();
            $table->unsignedBigInteger('pra_request_id')->index();
            $table->unsignedBigInteger('analyst_id')->index();
            $table->string('consideration_type', 40)->default('regulatory');
            $table->string('title', 255);
            $table->text('notes');
            $table->boolean('visible_to_requester')->default(false);
            $table->nullableTimestamps();
        });

        Schema::create('pra_request_analysts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id')->index();
            $table->unsignedBigInteger('pra_request_id')->index();
            $table->unsignedBigInteger('analyst_id')->index();
            $table->string('role', 20)->default('primary');
            $table->unsignedBigInteger('assigned_by')->nullable();
            $table->dateTime('assigned_at')->nullable();
            $table->nullableTimestamps();

            $table->unique(['pra_request_id', 'analyst_id']);
        });

        Schema::create('pra_comments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id')->index();
            $table->unsignedBigInteger('pra_request_id')->index();
            $table->unsignedBigInteger('author_id')->index();
            $table->unsignedBigInteger('parent_comment_id')->nullable()->index();
            $table->string('thread_type', 30)->default('internal');
            $table->text('body');
            $table->boolean('visible_to_requester')->default(false);
            $table->nullableTimestamps();
        });

        Schema::create('pra_assessments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id')->index();
            $table->unsignedBigInteger('pra_request_id')->index();
            $table->unsignedInteger('version_number')->default(1);
            $table->string('version_type', 30)->default('ai_draft');
            $table->unsignedBigInteger('parent_version_id')->nullable()->index();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('pra_ai_run_id')->nullable()->index();
            $table->string('overall_rating', 30)->nullable();
            $table->string('recommendation', 40)->nullable();
            $table->text('recommendation_rationale')->nullable();
            $table->string('confidence_level', 20)->nullable();
            $table->text('confidence_reason')->nullable();
            $table->json('assumptions')->nullable();
            $table->json('report_sections')->nullable();
            $table->json('option_comparisons')->nullable();
            $table->boolean('is_locked')->default(false);
            $table->dateTime('finalised_at')->nullable();
            $table->nullableTimestamps();

            $table->unique(['pra_request_id', 'version_number']);
        });

        Schema::create('pra_findings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id')->index();
            $table->unsignedBigInteger('pra_assessment_id')->index();
            $table->unsignedBigInteger('pra_request_option_id')->nullable()->index();
            $table->string('title', 255);
            $table->text('description');
            $table->string('risk_category', 100)->nullable();
            $table->unsignedTinyInteger('proposed_likelihood')->nullable();
            $table->unsignedTinyInteger('proposed_impact')->nullable();
            $table->unsignedBigInteger('scoring_profile_id')->nullable();
            $table->decimal('computed_score', 8, 2)->nullable();
            $table->string('computed_rating', 30)->nullable();
            $table->json('affected_control_ids')->nullable();
            $table->json('mitigations')->nullable();
            $table->json('source_ids')->nullable();
            $table->string('citation_status', 30)->default('supported');
            $table->string('confidence_level', 20)->nullable();
            $table->text('confidence_reason')->nullable();
            $table->boolean('ai_generated')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->nullableTimestamps();
        });

        Schema::create('pra_ai_runs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id')->index();
            $table->unsignedBigInteger('pra_request_id')->index();
            $table->unsignedBigInteger('triggered_by')->nullable();
            $table->string('prompt_key', 60);
            $table->string('prompt_version', 40);
            $table->string('model', 100);
            $table->string('endpoint_profile', 60)->nullable();
            $table->unsignedInteger('prompt_tokens')->nullable();
            $table->unsignedInteger('completion_tokens')->nullable();
            $table->unsignedInteger('total_tokens')->nullable();
            $table->unsignedInteger('duration_ms')->default(0);
            $table->string('input_digest', 64);
            // ADR 0032 D4: ids only (included / truncated / omitted / learning /
            // budget), never text, never hashed — MySQL 8 normalises json.
            $table->json('context_manifest')->nullable();
            $table->string('outcome', 40);
            $table->text('refusal_reason')->nullable();
            $table->longText('raw_response_json')->nullable();
            $table->nullableTimestamps();
        });

        Schema::create('pra_feedback', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id')->index();
            $table->unsignedBigInteger('pra_request_id')->index();
            $table->unsignedBigInteger('pra_assessment_id')->index();
            $table->unsignedBigInteger('pra_ai_run_id')->nullable();
            $table->unsignedBigInteger('user_id')->index();
            $table->unsignedTinyInteger('rating')->nullable();
            $table->string('thumbs', 10)->nullable();
            $table->text('comment')->nullable();
            $table->nullableTimestamps();
        });

        Schema::create('pra_conditions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id')->index();
            $table->unsignedBigInteger('pra_request_id')->index();
            $table->string('title', 255);
            $table->text('description')->nullable();
            $table->unsignedBigInteger('owner_id')->nullable()->index();
            $table->date('due_date')->nullable();
            $table->string('status', 30)->default('open');
            $table->unsignedBigInteger('raised_by')->nullable();
            // ADR 0032 defect 26: satisfied | waived both close a condition.
            $table->dateTime('closed_at')->nullable();
            $table->unsignedBigInteger('closed_by')->nullable();
            $table->text('closure_note')->nullable();
            $table->nullableTimestamps();
        });

        // ADR 0032 D3: a checkbox attestation, one row per approving decision.
        // Immutable (guarded in the model), so there is no updated_at. No FK to
        // users: deleting a user must not delete what they signed (G6).
        Schema::create('pra_signatures', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id')->index();
            $table->unsignedBigInteger('pra_request_id')->index();
            $table->unsignedBigInteger('pra_assessment_id')->index();
            $table->unsignedInteger('assessment_version_number');
            $table->unsignedBigInteger('workflow_task_id')->unique();
            $table->string('approval_level', 60);
            $table->string('approval_level_name', 150);
            $table->string('decision', 30);
            $table->unsignedBigInteger('signer_id')->index();
            $table->string('signer_name_snapshot', 150);
            $table->string('signer_role_snapshot', 150);
            $table->text('statement');
            $table->dateTime('signed_at');
            $table->dateTime('created_at')->nullable();
        });

        Schema::create('pra_stage_events', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id')->index();
            $table->unsignedBigInteger('pra_request_id')->index();
            $table->string('stage', 40)->index();
            $table->dateTime('entered_at');
            $table->dateTime('left_at')->nullable();
            $table->unsignedInteger('elapsed_seconds')->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();
            // ADR 0032 D5: required on return, clarification and withdrawal.
            $table->string('reason_code', 40)->nullable()->index();
            $table->text('notes')->nullable();
            $table->nullableTimestamps();
        });

        Schema::create('pra_routing_rules', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id')->index();
            $table->string('name', 150);
            $table->string('request_type', 40)->nullable();
            $table->unsignedBigInteger('business_unit_id')->nullable();
            $table->unsignedBigInteger('assignee_user_id')->nullable();
            $table->string('assignee_role', 100)->nullable();
            $table->unsignedInteger('priority')->default(100);
            $table->boolean('is_active')->default(true);
            $table->nullableTimestamps();
        });

        Schema::create('pra_report_templates', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id')->index();
            $table->string('name', 150);
            $table->json('sections');
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->nullableTimestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pra_report_templates');
        Schema::dropIfExists('pra_routing_rules');
        Schema::dropIfExists('pra_stage_events');
        Schema::dropIfExists('pra_signatures');
        Schema::dropIfExists('pra_conditions');
        Schema::dropIfExists('pra_feedback');
        Schema::dropIfExists('pra_ai_runs');
        Schema::dropIfExists('pra_findings');
        Schema::dropIfExists('pra_assessments');
        Schema::dropIfExists('pra_comments');
        Schema::dropIfExists('pra_request_analysts');
        Schema::dropIfExists('pra_considerations');
        Schema::dropIfExists('pra_documents');
        Schema::dropIfExists('pra_request_options');
        Schema::dropIfExists('pra_requests');
    }
};
