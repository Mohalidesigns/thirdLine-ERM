<?php

namespace App\Jobs\Pra;

use App\Models\Pra\PraAiRun;
use App\Models\Pra\PraRequest;
use App\Models\Pra\PraStageEvent;
use App\Models\User;
use App\Services\Pra\Ai\PraAiDrafter;
use App\Services\Pra\PraStateMachine;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;
use Throwable;
use ThirdLine\Platform\Tenancy\TenantContext;

class GeneratePraDraftJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 240;

    public int $tries = 1;

    public function __construct(
        public readonly int $organizationId,
        public readonly int $praRequestId,
        public readonly ?int $actorId = null,
    ) {
        $this->onQueue((string) config('pra.ai.queue', 'pra-ai'));
    }

    public function handle(PraAiDrafter $drafter): void
    {
        TenantContext::actingAs($this->organizationId, function () use ($drafter): void {
            $request = PraRequest::query()->find($this->praRequestId);
            if (! $request) {
                return;
            }
            $actor = $this->actorId ? User::query()->find($this->actorId) : null;

            try {
                $result = $drafter->draft($request, $actor);
            } catch (Throwable $e) {
                $this->revert($request, $actor, $e->getMessage());

                throw $e;
            }

            // A refusal or an outage is not an exception, but the request must
            // not be left in ai_drafting for ever (ADR 0032 D6.18).
            if (! $result['ok']) {
                $this->revert($request->fresh() ?? $request, $actor, (string) $result['reason']);
            }
        });
    }

    /** The queue gave up (timeout, worker crash). */
    public function failed(Throwable $e): void
    {
        TenantContext::actingAs($this->organizationId, function () use ($e): void {
            $request = PraRequest::query()->find($this->praRequestId);
            if (! $request) {
                return;
            }
            $actor = $this->actorId ? User::query()->find($this->actorId) : null;

            $since = PraStageEvent::query()
                ->where('pra_request_id', $request->id)->where('stage', 'ai_drafting')
                ->orderByDesc('id')->value('entered_at');

            $wrote = PraAiRun::query()->where('pra_request_id', $request->id)
                ->when($since, fn ($q) => $q->where('created_at', '>=', $since))->exists();

            if (! $wrote) {
                PraAiRun::create([
                    'organization_id' => $request->organization_id,
                    'pra_request_id' => $request->id,
                    'triggered_by' => $actor?->id,
                    'prompt_key' => PraAiDrafter::SERVICE_KEY,
                    'prompt_version' => (string) config('pra_prompts.draft_assessment.version', 'pra.draft.v2'),
                    'model' => (string) config('llm.profiles.'.config('llm.default_profile').'.model', 'granite4:micro'),
                    'duration_ms' => 0,
                    'input_digest' => hash('sha256', 'failed:'.$request->id.':'.$this->job?->getJobId()),
                    'outcome' => 'failed',
                    'refusal_reason' => Str::limit($e->getMessage(), 500),
                ]);
            }

            $this->revert($request, $actor, $e->getMessage());
        });
    }

    private function revert(PraRequest $request, ?User $actor, string $reason): void
    {
        app(PraStateMachine::class)->revertFromAi($request, $actor, 'AI draft did not complete: '.Str::limit($reason, 300));
    }
}
