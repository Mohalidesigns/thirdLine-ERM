<?php

namespace Tests\Feature;

use App\Events\LossEventCreated;
use App\Listeners\FlagRiskForReview;
use App\Models\BusinessProcess;
use App\Models\Issue;
use App\Models\Organization;
use App\Models\RiskAssessment;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Support\CreatesDomainFixtures;
use Tests\TestCase;

class ProcessDrivenErmPhase0Test extends TestCase
{
    use CreatesDomainFixtures, RefreshDatabase;

    #[Test]
    public function flag_risk_for_review_listener_reads_risk_register_id(): void
    {
        $this->bootDomainFixtures();
        $risk = $this->makeRisk(['next_review_date' => null]);

        $events = [];
        for ($i = 1; $i <= 3; $i++) {
            $events[] = $this->makeLossEvent([
                'risk_register_id' => $risk->id,
                'event_reference' => "LE-PHASE0-00{$i}",
            ]);
        }

        (new FlagRiskForReview)->handle(new LossEventCreated($events[2]));

        $risk->refresh();
        $this->assertNotNull($risk->next_review_date);
        $this->assertSame(now()->addDays(7)->toDateString(), $risk->next_review_date->toDateString());
    }

    #[Test]
    public function issue_policy_blocks_closure_requester_from_approving_own_closure(): void
    {
        $this->bootDomainFixtures();
        Permission::findOrCreate('issue.close', 'web');

        $requester = User::factory()->create(['organization_id' => $this->organization->id]);
        $requester->givePermissionTo('issue.close');

        $validator = User::factory()->create(['organization_id' => $this->organization->id]);
        $validator->givePermissionTo('issue.close');

        $issue = Issue::create([
            'organization_id' => $this->organization->id,
            'issue_reference' => 'ISS-SOD-001',
            'title' => 'Control deficiency',
            'description' => 'Needs remediation',
            'issue_source' => 'risk_assessment',
            'issue_category' => 'control_deficiency',
            'priority' => 'high',
            'issue_status' => 'PENDING_CLOSURE',
            'closure_requested_by' => $requester->id,
            'created_by' => $requester->id,
        ]);

        $this->assertFalse($requester->can('close', $issue));
        $this->assertTrue($validator->can('close', $issue));
    }

    #[Test]
    public function risk_assessment_policy_blocks_assessor_from_self_approving(): void
    {
        $this->bootDomainFixtures();
        $role = Role::findOrCreate('risk-manager', 'web');

        $assessor = User::factory()->create(['organization_id' => $this->organization->id]);
        $assessor->assignRole($role);

        $reviewer = User::factory()->create(['organization_id' => $this->organization->id]);
        $reviewer->assignRole($role);

        $risk = $this->makeRisk();

        $assessment = RiskAssessment::create([
            'organization_id' => $this->organization->id,
            'risk_id' => $risk->id,
            'assessor_id' => $assessor->id,
            'reviewer_id' => $assessor->id,
            'assessment_type' => 'periodic',
            'assessment_date' => now()->toDateString(),
            'status' => 'in_review',
        ]);

        $this->assertFalse($assessor->can('approve', $assessment));
        $this->assertFalse($assessor->can('reject', $assessment));
        $this->assertTrue($reviewer->can('approve', $assessment));
    }

    #[Test]
    public function business_process_code_is_unique_per_organization_at_db_level(): void
    {
        $this->bootDomainFixtures();
        $orgB = Organization::create([
            'name' => 'Second Bank PLC',
            'short_name' => 'SCND',
            'institution_type' => 'commercial_bank',
            'sector' => 'banking',
            'is_active' => true,
        ]);

        BusinessProcess::create([
            'organization_id' => $this->organization->id,
            'code' => 'PRC-UNIQ-0001',
            'name' => 'Patch Management',
            'criticality' => 'high',
            'is_active' => true,
        ]);

        // Same code in another org is allowed.
        $otherOrgProcess = BusinessProcess::create([
            'organization_id' => $orgB->id,
            'code' => 'PRC-UNIQ-0001',
            'name' => 'Patch Management B',
            'criticality' => 'high',
            'is_active' => true,
        ]);
        $this->assertNotNull($otherOrgProcess->id);

        // Duplicate code in same org must fail at DB level.
        $this->expectException(QueryException::class);

        BusinessProcess::create([
            'organization_id' => $this->organization->id,
            'code' => 'PRC-UNIQ-0001',
            'name' => 'Duplicate Patch Management',
            'criticality' => 'medium',
            'is_active' => true,
        ]);
    }
}
