<?php

namespace Tests\Feature\Pra;

use App\Jobs\Pra\GeneratePraDraftJob;
use App\Models\Pra\PraRequest;
use App\Services\Pra\Ai\PraAiDrafter;
use Database\Seeders\PraDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\CreatesDomainFixtures;
use Tests\TestCase;
use ThirdLine\Platform\Tenancy\TenantContext;

class PraHardeningTest extends TestCase
{
    use CreatesDomainFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'features.pra' => true,
            'services.llm.enabled' => true,
            'pra.ai.enabled' => true,
            'pra.ai.capabilities.draft_assessment' => true,
        ]);
        $this->bootDomainFixtures('NIBSS Hardening Test');
        TenantContext::set($this->organization->id);
    }

    protected function tearDown(): void
    {
        TenantContext::clear();
        parent::tearDown();
    }

    #[Test]
    public function concurrent_ai_draft_jobs_dispatch_to_pra_ai_queue_and_handle_outage_gracefully(): void
    {
        Queue::fake();

        for ($i = 1; $i <= 5; $i++) {
            $req = PraRequest::create([
                'organization_id' => $this->organization->id,
                'reference_code' => "PRA-LOAD-000{$i}",
                'title' => "Load Test {$i}",
                'request_type' => 'new_product',
                'requester_id' => $this->actor->id,
                'status' => 'ai_drafting',
                'urgency' => 'medium',
            ]);
            GeneratePraDraftJob::dispatch($this->organization->id, $req->id, $this->actor->id);
        }

        Queue::assertPushedOn('pra-ai', GeneratePraDraftJob::class);
        Queue::assertPushed(GeneratePraDraftJob::class, 5);

        // Simulate Ollama outage (HTTP 503) -> must NOT throw, must log pra_ai_runs
        Http::fake([
            '*/api/tags' => Http::response([], 503),
            '*/api/generate' => Http::response([], 503),
        ]);

        $target = PraRequest::firstOrFail();
        $res = app(PraAiDrafter::class)->draft($target, $this->actor);

        $this->assertFalse($res['ok']);
        $this->assertDatabaseHas('pra_ai_runs', [
            'pra_request_id' => $target->id,
        ]);
    }

    #[Test]
    public function pra_demo_seeder_is_idempotent_and_populates_all_lifecycle_stages(): void
    {
        $this->seed(PraDemoSeeder::class);
        $this->seed(PraDemoSeeder::class); // idempotent second run

        $this->assertDatabaseCount('pra_requests', 8);
        $this->assertDatabaseHas('pra_requests', ['reference_code' => 'PRA-DEMO-0001', 'status' => 'draft']);
        $this->assertDatabaseHas('pra_requests', ['reference_code' => 'PRA-DEMO-0006', 'status' => 'approved_with_conditions']);
        $this->assertDatabaseHas('pra_requests', ['reference_code' => 'PRA-DEMO-0008', 'status' => 'closed']);
    }
}
