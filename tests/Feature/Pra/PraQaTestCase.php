<?php

namespace Tests\Feature\Pra;

use App\Models\BusinessUnit;
use App\Models\Organization;
use App\Models\Pra\PraAssessment;
use App\Models\Pra\PraFinding;
use App\Models\Pra\PraRequest;
use App\Models\User;
use App\Models\WorkflowInstance;
use App\Models\WorkflowTask;
use App\Services\Pra\PraApprovalService;
use App\Services\Workflow\WorkflowPublisher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Support\CreatesDomainFixtures;
use Tests\TestCase;
use ThirdLine\Platform\Tenancy\TenantContext;

/**
 * Shared fixture for the PRA QA-gate suites (gate 1 re-verification).
 * Not a test itself: the file name has no `Test` suffix.
 */
abstract class PraQaTestCase extends TestCase
{
    use CreatesDomainFixtures, RefreshDatabase;

    protected const PASSWORD = 'secret-pass';

    protected Organization $org;

    protected Organization $otherOrg;

    protected BusinessUnit $bu;

    protected User $requester;

    protected User $requester2;

    protected User $analyst;

    protected User $manager;

    protected User $cro;

    /** Level-2 approver (ADR 0032 D1.3): the role `head-of-erm`. */
    protected User $headOfErm;

    protected User $outsider;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'features.pra' => true,
            'services.llm.enabled' => true,
            'pra.ai.enabled' => true,
            'pra.ai.capabilities.draft_assessment' => true,
        ]);

        $this->bootDomainFixtures('QA Gate Bank');
        $this->org = $this->organization;

        foreach ([
            'pra.request.view', 'pra.request.create', 'pra.request.update', 'pra.request.withdraw',
            'pra.queue.view', 'pra.review.manage', 'pra.workload.view', 'pra.ai.generate',
            'pra.assessment.edit', 'pra.assessment.finalise', 'pra.approval.act',
            'pra.condition.manage', 'pra.analytics.view', 'pra.analytics.enterprise', 'pra.analytics.analyst',
            'pra.register.link', 'pra.admin', 'report.view',
        ] as $perm) {
            Permission::findOrCreate($perm);
        }
        foreach (['risk-owner', 'risk-analyst', 'risk-manager', 'head-of-erm', 'chief-risk-officer'] as $r) {
            Role::findOrCreate($r);
        }

        $this->otherOrg = Organization::create([
            'name' => 'Other Bank', 'short_name' => 'OBK', 'institution_type' => 'commercial_bank',
            'sector' => 'banking', 'is_active' => true,
        ]);
        $this->bu = BusinessUnit::create(['organization_id' => $this->org->id, 'name' => 'IT Product', 'code' => 'ITP']);

        $requesterPerms = ['pra.request.view', 'pra.request.create', 'pra.request.update', 'pra.request.withdraw'];
        $this->requester = $this->qaUser($this->org, 'risk-owner', $requesterPerms, $this->bu->id);
        $this->requester2 = $this->qaUser($this->org, 'risk-owner', $requesterPerms, $this->bu->id);
        $this->analyst = $this->qaUser($this->org, 'risk-analyst', [
            'pra.request.view', 'pra.queue.view', 'pra.review.manage', 'pra.workload.view',
            'pra.ai.generate', 'pra.assessment.edit', 'pra.assessment.finalise',
        ]);
        $this->manager = $this->qaUser($this->org, 'risk-manager', ['pra.request.view', 'pra.approval.act', 'pra.condition.manage']);
        $this->headOfErm = $this->qaUser($this->org, 'head-of-erm', ['pra.request.view', 'pra.approval.act', 'pra.condition.manage', 'pra.analytics.view']);
        $this->cro = $this->qaUser($this->org, 'chief-risk-officer', ['pra.request.view', 'pra.approval.act', 'pra.analytics.view', 'pra.analytics.enterprise', 'pra.analytics.analyst', 'pra.register.link']);
        $this->outsider = $this->qaUser($this->otherOrg, 'risk-manager', Permission::pluck('name')->all());

        TenantContext::set($this->org->id);

        // ADR 0032 D1.1: the approval graph is a shipped library blueprint, installed
        // by WorkflowPublisher::provision(); PRA never creates a definition inline.
        app(WorkflowPublisher::class)->provision($this->org->id);
    }

    protected function tearDown(): void
    {
        TenantContext::clear();
        parent::tearDown();
    }

    /** @param list<string> $perms */
    protected function qaUser(Organization $org, string $role, array $perms, ?int $buId = null): User
    {
        $u = User::factory()->create([
            'organization_id' => $org->id,
            'business_unit_id' => $buId,
            'password' => Hash::make(self::PASSWORD),
            'is_active' => true,
            'email_verified_at' => now(),
            'must_change_password' => false,
            'password_changed_at' => now(),
        ]);
        $u->assignRole($role);
        $u->givePermissionTo($perms);

        return $u;
    }

    private int $seq = 0;

    /** @param array<string, mixed> $attrs */
    protected function qaRequest(string $status = 'submitted', array $attrs = []): PraRequest
    {
        $this->seq++;

        return PraRequest::create(array_merge([
            'organization_id' => $this->org->id,
            'reference_code' => 'PRA-QA-'.str_pad((string) $this->seq, 4, '0', STR_PAD_LEFT),
            'title' => 'QA Initiative '.$this->seq,
            'request_type' => 'new_product',
            'business_unit_id' => $this->bu->id,
            'requester_id' => $this->requester->id,
            'status' => $status,
            'urgency' => 'medium',
            'current_process' => 'Current manual process.',
            'proposed_process' => 'Proposed automated process.',
            'justification' => 'Business case.',
            'submitted_at' => now(),
            'sla_started_at' => now(),
            'sla_due_at' => now()->addHours(120),
        ], $attrs));
    }

    /** Insert a locked `final` assessment (one finding) for the request. */
    protected function qaFinal(PraRequest $req, string $rating = 'Low', ?User $author = null): PraAssessment
    {
        $final = PraAssessment::create([
            'organization_id' => $this->org->id,
            'pra_request_id' => $req->id,
            'version_number' => ((int) PraAssessment::where('pra_request_id', $req->id)->max('version_number')) + 1,
            'version_type' => 'final',
            'created_by' => ($author ?? $this->analyst)->id,
            'overall_rating' => $rating,
            'recommendation' => 'proceed',
            'recommendation_rationale' => 'QA rationale.',
            'is_locked' => true,
            'finalised_at' => now(),
        ]);
        PraFinding::create([
            'organization_id' => $this->org->id,
            'pra_assessment_id' => $final->id,
            'title' => 'QA Finding Title',
            'description' => 'QA finding description.',
            'computed_score' => 4,
            'computed_rating' => $rating,
            'ai_generated' => false,
        ]);

        return $final;
    }

    /** Submit a finalised request into the approval workflow and return the instance. */
    protected function qaSubmit(PraRequest $req, ?User $actor = null): WorkflowInstance
    {
        return app(PraApprovalService::class)->submitForApproval($req->fresh(), $actor ?? $this->analyst);
    }

    /** A finalised request with a locked final, submitted for approval. */
    protected function qaPendingApproval(string $rating = 'Low'): array
    {
        $req = $this->qaRequest('finalised', ['overall_rating' => $rating]);
        $final = $this->qaFinal($req, $rating);
        $instance = $this->qaSubmit($req);

        return [$req->fresh(), $final, $instance];
    }

    protected function qaOpenTask(WorkflowInstance $instance): WorkflowTask
    {
        return $instance->fresh()->tasks()->open()->firstOrFail();
    }

    /**
     * Decide the instance's open task through the service with the attestation ticked.
     *
     * @param  array<string, mixed>  $extra
     */
    protected function qaApprove(PraRequest $req, WorkflowInstance $instance, User $by, array $extra = [], string $decision = 'approve'): void
    {
        app(PraApprovalService::class)->decide(
            $req->fresh(), $this->qaOpenTask($instance), $by, $decision, array_merge(['attested' => true], $extra)
        );
    }

    /** First configured return reason code (D5); falls back to a literal while config is absent. */
    protected function qaReasonCode(string $kind = 'return'): string
    {
        $codes = (array) config("pra.reason_codes.{$kind}", []);
        if ($codes === []) {
            return 'other';
        }
        $key = array_key_first($codes);

        return is_string($key) ? $key : (string) $codes[$key];
    }

    /** Plain text of a .docx byte string (tags stripped, entities decoded). */
    protected function qaDocxText(string $bytes): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'qa');
        file_put_contents($tmp, $bytes);
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($tmp) === true, 'the Word copy is not a zip container');
        $xml = (string) $zip->getFromName('word/document.xml');
        $zip->close();
        @unlink($tmp);

        return html_entity_decode(strip_tags(str_replace('</w:p>', "\n", $xml)), ENT_QUOTES | ENT_XML1);
    }
}
