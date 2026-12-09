<?php

namespace Tests\Feature\Pra;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * ADR 0031 schema freeze for the PRA module, as amended by ADR 0032.
 *
 * Fails in both directions: an unapproved `pra_*` table or column, or a frozen
 * table/column that went missing. ADR 0032 changed pra_signatures (checkbox
 * attestation, D3), pra_ai_runs (context_manifest, D4), pra_stage_events
 * (reason_code, D5) and pra_conditions (closed_at/closed_by/closure_note,
 * defect 26).
 */
class PraSchemaFreezeTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, list<string>> */
    private const FROZEN_COLUMNS = [
        'pra_requests' => [
            'id', 'uuid', 'organization_id', 'reference_code', 'title', 'request_type',
            'business_unit_id', 'department_name', 'requester_id', 'status', 'urgency',
            'risk_category_id', 'scoring_profile_id', 'current_process', 'proposed_process',
            'justification', 'impact_summary', 'comments', 'custom_attributes',
            'affected_applications', 'parent_request_id', 'submitted_at', 'withdrawn_at',
            'sla_started_at', 'sla_due_at', 'sla_paused_at', 'sla_paused_seconds',
            'sla_breached_at', 'finalised_at', 'published_at',
            'post_launch_review_due_at', 'post_launch_reviewed_at',
            'post_launch_review_outcome', 'post_launch_review_notes',
            'closed_at',
            'overall_rating', 'recommendation', 'created_at', 'updated_at', 'deleted_at',
        ],
        'pra_request_options' => [
            'id', 'organization_id', 'pra_request_id', 'option_code', 'title',
            'description', 'sort_order', 'created_at', 'updated_at',
        ],
        'pra_documents' => [
            'id', 'organization_id', 'pra_request_id', 'uploaded_by', 'source',
            'original_filename', 'storage_path', 'mime_type', 'file_size_bytes',
            'extracted_text', 'extraction_status', 'created_at', 'updated_at',
        ],
        'pra_considerations' => [
            'id', 'organization_id', 'pra_request_id', 'analyst_id', 'consideration_type',
            'title', 'notes', 'visible_to_requester', 'created_at', 'updated_at',
        ],
        'pra_request_analysts' => [
            'id', 'organization_id', 'pra_request_id', 'analyst_id', 'role',
            'assigned_by', 'assigned_at', 'created_at', 'updated_at',
        ],
        'pra_comments' => [
            'id', 'organization_id', 'pra_request_id', 'author_id', 'parent_comment_id',
            'thread_type', 'body', 'visible_to_requester', 'created_at', 'updated_at',
        ],
        'pra_assessments' => [
            'id', 'organization_id', 'pra_request_id', 'version_number', 'version_type',
            'parent_version_id', 'created_by', 'pra_ai_run_id', 'overall_rating',
            'recommendation', 'recommendation_rationale', 'confidence_level',
            'confidence_reason', 'assumptions', 'report_sections', 'option_comparisons',
            'is_locked', 'finalised_at', 'created_at', 'updated_at',
        ],
        'pra_findings' => [
            'id', 'organization_id', 'pra_assessment_id', 'pra_request_option_id', 'title',
            'description', 'risk_category', 'proposed_likelihood', 'proposed_impact',
            'scoring_profile_id', 'computed_score', 'computed_rating',
            'affected_control_ids', 'mitigations', 'source_ids', 'citation_status',
            'confidence_level', 'confidence_reason', 'ai_generated', 'sort_order',
            'created_at', 'updated_at',
        ],
        'pra_ai_runs' => [
            'id', 'organization_id', 'pra_request_id', 'triggered_by', 'prompt_key',
            'prompt_version', 'model', 'endpoint_profile', 'prompt_tokens',
            'completion_tokens', 'total_tokens', 'duration_ms', 'input_digest',
            'context_manifest', 'outcome', 'refusal_reason', 'raw_response_json',
            'created_at', 'updated_at',
        ],
        'pra_feedback' => [
            'id', 'organization_id', 'pra_request_id', 'pra_assessment_id',
            'pra_ai_run_id', 'user_id', 'rating', 'thumbs', 'comment',
            'created_at', 'updated_at',
        ],
        'pra_conditions' => [
            'id', 'organization_id', 'pra_request_id', 'title', 'description',
            'owner_id', 'due_date', 'status', 'raised_by', 'closed_at', 'closed_by',
            'closure_note', 'created_at', 'updated_at',
        ],
        'pra_signatures' => [
            'id', 'organization_id', 'pra_request_id', 'pra_assessment_id',
            'assessment_version_number', 'workflow_task_id', 'approval_level',
            'approval_level_name', 'decision', 'signer_id', 'signer_name_snapshot',
            'signer_role_snapshot', 'statement', 'signed_at', 'created_at',
        ],
        'pra_stage_events' => [
            'id', 'organization_id', 'pra_request_id', 'stage', 'entered_at',
            'left_at', 'elapsed_seconds', 'actor_id', 'reason_code', 'notes',
            'created_at', 'updated_at',
        ],
        'pra_routing_rules' => [
            'id', 'organization_id', 'name', 'request_type', 'business_unit_id',
            'assignee_user_id', 'assignee_role', 'priority', 'is_active',
            'created_at', 'updated_at',
        ],
        'pra_report_templates' => [
            'id', 'organization_id', 'name', 'sections', 'is_default',
            'is_active', 'created_at', 'updated_at',
        ],
    ];

    #[Test]
    public function exactly_the_fifteen_frozen_pra_tables_exist(): void
    {
        $expected = array_keys(self::FROZEN_COLUMNS);
        sort($expected);

        $actual = collect(Schema::getTables())
            ->pluck('name')
            ->filter(fn (string $table) => str_starts_with($table, 'pra_'))
            ->unique()
            ->sort()
            ->values()
            ->all();

        $this->assertSame($expected, $actual);
    }

    #[Test]
    public function every_frozen_pra_table_matches_its_exact_column_list(): void
    {
        foreach (self::FROZEN_COLUMNS as $table => $expectedColumns) {
            $actualColumns = Schema::getColumnListing($table);
            $expectedSorted = $expectedColumns;
            sort($expectedSorted);
            sort($actualColumns);

            $this->assertSame(
                $expectedSorted,
                $actualColumns,
                "Column drift detected on frozen table {$table} (ADR 0031/0032)."
            );
        }
    }

    #[Test]
    public function an_attestation_is_unique_per_workflow_task(): void
    {
        $unique = collect(Schema::getIndexes('pra_signatures'))
            ->first(fn (array $index) => $index['unique'] && $index['columns'] === ['workflow_task_id']);

        $this->assertNotNull($unique, 'ADR 0032 D3: one attestation per workflow task, so a double-submit cannot sign twice.');
    }
}
