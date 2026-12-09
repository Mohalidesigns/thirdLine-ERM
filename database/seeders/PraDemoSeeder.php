<?php

namespace Database\Seeders;

use App\Models\BusinessUnit;
use App\Models\Organization;
use App\Models\Pra\PraAssessment;
use App\Models\Pra\PraCondition;
use App\Models\Pra\PraConsideration;
use App\Models\Pra\PraFinding;
use App\Models\Pra\PraReportTemplate;
use App\Models\Pra\PraRequest;
use App\Models\Pra\PraRequestAnalyst;
use App\Models\Pra\PraRequestOption;
use App\Models\Pra\PraRoutingRule;
use App\Models\Pra\PraStageEvent;
use App\Models\User;
use Illuminate\Database\Seeder;
use ThirdLine\Platform\Tenancy\TenantContext;

class PraDemoSeeder extends Seeder
{
    public function run(): void
    {
        $org = Organization::query()->first();
        if (! $org) {
            return;
        }

        TenantContext::actingAs($org->id, function () use ($org): void {
            $buIt = BusinessUnit::firstOrCreate(
                ['organization_id' => $org->id, 'code' => 'ITP'],
                ['name' => 'IT Product']
            );
            $buOps = BusinessUnit::firstOrCreate(
                ['organization_id' => $org->id, 'code' => 'OPS'],
                ['name' => 'Operations']
            );

            $requester = User::query()->where('organization_id', $org->id)->first();
            if (! $requester) {
                return;
            }

            PraReportTemplate::firstOrCreate(
                ['organization_id' => $org->id, 'name' => 'Standard PRA Report'],
                [
                    'sections' => ['Executive Summary', 'Key Risks', 'Third-Party Impact', 'Mitigations & Conditions'],
                    'is_default' => true,
                    'is_active' => true,
                ]
            );

            PraRoutingRule::firstOrCreate(
                ['organization_id' => $org->id, 'name' => 'IT Product New Product Auto-Route'],
                [
                    'request_type' => 'new_product',
                    'business_unit_id' => $buIt->id,
                    'assignee_user_id' => $requester->id,
                    'priority' => 10,
                    'is_active' => true,
                ]
            );

            $samples = [
                ['PRA-DEMO-0001', 'Instant Card Issuance Channel', 'new_product', $buIt->id, 'draft', 'medium', null],
                ['PRA-DEMO-0002', 'Open Banking Consent API v2', 'new_product', $buIt->id, 'submitted', 'high', null],
                ['PRA-DEMO-0003', 'Batch Settlement Cutover', 'process_change', $buOps->id, 'in_review', 'medium', null],
                ['PRA-DEMO-0004', 'Mobile Biometric Onboarding', 'system_enhancement', $buIt->id, 'pending_requester_input', 'high', null],
                ['PRA-DEMO-0005', 'Core Switch HSM Upgrade', 'system_enhancement', $buIt->id, 'analyst_drafting', 'high', 'High'],
                ['PRA-DEMO-0006', 'Cross-Border Settlement Rail', 'new_product', $buOps->id, 'approved_with_conditions', 'Critical', 'Critical'],
                ['PRA-DEMO-0007', 'Branch Queue Management App', 'system_enhancement', $buOps->id, 'published', 'Low', 'Low'],
                ['PRA-DEMO-0008', 'Merchant QR Instant Pay', 'new_product', $buIt->id, 'closed', 'Medium', 'Medium'],
            ];

            foreach ($samples as [$code, $title, $type, $buId, $status, $urgency, $rating]) {
                $req = PraRequest::firstOrCreate(
                    ['organization_id' => $org->id, 'reference_code' => $code],
                    [
                        'title' => $title,
                        'request_type' => $type,
                        'business_unit_id' => $buId,
                        'requester_id' => $requester->id,
                        'status' => $status,
                        'urgency' => strtolower($urgency),
                        'overall_rating' => $rating,
                        'current_process' => 'Existing manual/legacy workflow.',
                        'proposed_process' => "Proposed target workflow for {$title}.",
                        'justification' => 'Strategic product & regulatory alignment.',
                        'submitted_at' => $status === 'draft' ? null : now()->subDays(5),
                        'sla_started_at' => $status === 'draft' ? null : now()->subDays(5),
                        'sla_due_at' => $status === 'draft' ? null : now()->addDays(2),
                        'published_at' => in_array($status, ['published', 'closed'], true) ? now()->subDay() : null,
                        'closed_at' => $status === 'closed' ? now() : null,
                        'post_launch_review_outcome' => $status === 'closed' ? 'conditions_met' : null,
                    ]
                );

                if ($code === 'PRA-DEMO-0001') {
                    PraRequestOption::firstOrCreate(
                        ['pra_request_id' => $req->id, 'option_code' => 'A'],
                        ['organization_id' => $org->id, 'title' => 'Cloud SaaS Personalization', 'description' => 'Third-party hosted API', 'sort_order' => 0]
                    );
                    PraRequestOption::firstOrCreate(
                        ['pra_request_id' => $req->id, 'option_code' => 'B'],
                        ['organization_id' => $org->id, 'title' => 'On-Prem HSM Module', 'description' => 'Internal hardware module', 'sort_order' => 1]
                    );
                }

                if ($status !== 'draft') {
                    PraRequestAnalyst::firstOrCreate(
                        ['pra_request_id' => $req->id, 'analyst_id' => $requester->id],
                        ['organization_id' => $org->id, 'role' => 'primary', 'assigned_at' => now()->subDays(4)]
                    );

                    PraStageEvent::firstOrCreate(
                        ['pra_request_id' => $req->id, 'stage' => 'submitted'],
                        ['organization_id' => $org->id, 'entered_at' => now()->subDays(5), 'left_at' => now()->subDays(4), 'elapsed_seconds' => 86400]
                    );
                }

                if (in_array($status, ['analyst_drafting', 'approved_with_conditions', 'published', 'closed'], true)) {
                    PraConsideration::firstOrCreate(
                        ['pra_request_id' => $req->id, 'title' => 'CBN Operational Resilience Check'],
                        ['organization_id' => $org->id, 'analyst_id' => $requester->id, 'consideration_type' => 'regulatory', 'notes' => 'Verify RTO/RPO targets.', 'visible_to_requester' => false]
                    );

                    $assessment = PraAssessment::firstOrCreate(
                        ['pra_request_id' => $req->id, 'version_number' => 1],
                        [
                            'organization_id' => $org->id,
                            'version_type' => $status === 'analyst_drafting' ? 'ai_draft' : 'final',
                            'created_by' => $requester->id,
                            'overall_rating' => $rating,
                            'recommendation' => 'proceed_with_conditions',
                            'recommendation_rationale' => 'Mitigable with documented controls.',
                            'confidence_level' => 'high',
                            'is_locked' => $status !== 'analyst_drafting',
                        ]
                    );

                    PraFinding::firstOrCreate(
                        ['pra_assessment_id' => $assessment->id, 'title' => 'Channel Authentication & Replay Risk'],
                        [
                            'organization_id' => $org->id,
                            'description' => 'Enforce mTLS and idempotency keys.',
                            'risk_category' => 'Cybersecurity',
                            'proposed_likelihood' => 3,
                            'proposed_impact' => 4,
                            'computed_score' => 12,
                            'computed_rating' => $rating ?? 'Medium',
                            'source_ids' => ['REQ:proposed_process'],
                            'citation_status' => 'supported',
                            'ai_generated' => true,
                        ]
                    );
                }

                if ($status === 'approved_with_conditions') {
                    PraCondition::firstOrCreate(
                        ['pra_request_id' => $req->id, 'title' => 'Complete External Penetration Test'],
                        ['organization_id' => $org->id, 'owner_id' => $requester->id, 'due_date' => now()->addDays(14)->toDateString(), 'status' => 'open']
                    );
                }
            }
        });
    }
}
