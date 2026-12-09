<?php

namespace App\Policies;

use App\Models\Pra\PraAssessment;
use App\Models\Pra\PraRequest;
use App\Models\User;

/**
 * Policy for PraRequest (DEVELOPMENT_STANDARD §3: permission → tenancy → domain rule).
 *
 * Every public action in `App\Http\Controllers\Pra` authorizes against one of
 * these abilities (ADR 0032 D6.3). Two rules run through all of them:
 *   - ERM-13.03: a draft is visible to its requester alone, so every risk-team,
 *     approver and analytics ability refuses `draft`;
 *   - lifecycle rules ("only an in-review request can be assigned") stay in
 *     `PraStateMachine` and the services and answer with a flash message, not a
 *     403. The two abilities that carry a status here, `decideApproval` and
 *     `replyClarification`, do so because the workflow engine and the requester's
 *     own screen call them as the whole answer.
 */
class PraRequestPolicy
{
    private const RISK_TEAM_ROLES = ['risk-manager', 'head-of-erm', 'chief-risk-officer', 'risk-analyst', 'super-admin'];

    /** Class-level: may open the PRA admin screens (intake fields, routing rules, templates). */
    public function administer(User $user): bool
    {
        return $user->can('pra.admin');
    }

    /** Class-level: the analyst intake queue. */
    public function viewQueue(User $user): bool
    {
        return $user->can('pra.queue.view');
    }

    /** Class-level: the risk-team workload and SLA dashboard. */
    public function viewWorkload(User $user): bool
    {
        return $user->can('pra.workload.view');
    }

    /** Class-level: the analytics page, board pack and requests grid. */
    public function viewAnalytics(User $user): bool
    {
        return $user->can('pra.analytics.view');
    }

    public function viewAny(User $user): bool
    {
        return $user->can('pra.request.view');
    }

    public function view(User $user, PraRequest $request): bool
    {
        if (! $user->can('pra.request.view') || ! $this->sameOrganization($user, $request)) {
            return false;
        }

        // ERM-13.03: Drafts are strictly visible only to the requester.
        if ($request->status === 'draft') {
            return $this->isRequester($user, $request);
        }

        // ERM-13.49: Requester sees own requests; risk team / admin see org requests.
        if ($this->isRequester($user, $request)) {
            return true;
        }

        return $user->can('pra.admin') || $user->hasAnyRole(self::RISK_TEAM_ROLES);
    }

    public function create(User $user): bool
    {
        return $user->can('pra.request.create');
    }

    public function update(User $user, PraRequest $request): bool
    {
        if (! $user->can('pra.request.update') || ! $this->sameOrganization($user, $request)) {
            return false;
        }

        return $this->isRequester($user, $request) && $request->status === 'draft';
    }

    public function withdraw(User $user, PraRequest $request): bool
    {
        if (! $user->can('pra.request.withdraw') || ! $this->sameOrganization($user, $request)) {
            return false;
        }

        return $this->isRequester($user, $request);
    }

    /** Open the analyst workspace and add to it (considerations, documents, clarification, categorisation, links). */
    public function review(User $user, PraRequest $request): bool
    {
        return $this->riskTeam($user, $request, 'pra.review.manage');
    }

    public function claim(User $user, PraRequest $request): bool
    {
        return $this->riskTeam($user, $request, 'pra.review.manage');
    }

    public function generateAi(User $user, PraRequest $request): bool
    {
        return $this->riskTeam($user, $request, 'pra.ai.generate');
    }

    public function editAssessment(User $user, PraRequest $request): bool
    {
        return $this->riskTeam($user, $request, 'pra.assessment.edit');
    }

    public function finalise(User $user, PraRequest $request): bool
    {
        return $this->riskTeam($user, $request, 'pra.assessment.finalise');
    }

    public function submitForApproval(User $user, PraRequest $request): bool
    {
        return $this->riskTeam($user, $request, 'pra.assessment.finalise');
    }

    /** Give feedback on an AI draft: a risk-team action, never a requester one. */
    public function giveFeedback(User $user, PraRequest $request): bool
    {
        return $this->riskTeam($user, $request, 'pra.review.manage');
    }

    /** Open the approval screen: approvers, and the risk team that submitted. */
    public function viewApproval(User $user, PraRequest $request): bool
    {
        return $this->riskTeam($user, $request, 'pra.approval.act');
    }

    /**
     * May this user decide the open approval task. Called by `WorkflowEngine::canAct()`
     * through `PraRequestBinding::gate()`, so assignment, `required_permission`
     * and this rule are enforced together by the engine (ADR 0032 D1.4).
     *
     * ERM-13.41 segregation of duties: not the requester, and not an analyst who
     * drafted or finalised any version of the assessment.
     */
    public function decideApproval(User $user, PraRequest $request): bool
    {
        if (! $this->riskTeam($user, $request, 'pra.approval.act')) {
            return false;
        }

        if ($request->status !== 'pending_approval' || $this->isRequester($user, $request)) {
            return false;
        }

        return ! PraAssessment::query()
            ->where('pra_request_id', $request->id)
            ->where('created_by', $user->id)
            ->exists();
    }

    public function publish(User $user, PraRequest $request): bool
    {
        return $this->riskTeam($user, $request, 'pra.approval.act');
    }

    public function manageConditions(User $user, PraRequest $request): bool
    {
        return $this->riskTeam($user, $request, 'pra.condition.manage');
    }

    /** ERM-13.16 / D6.6: only the requester answers, and only while it is waiting on them. */
    public function replyClarification(User $user, PraRequest $request): bool
    {
        if (! $user->can('pra.request.view') || ! $this->sameOrganization($user, $request)) {
            return false;
        }

        return $this->isRequester($user, $request) && $request->status === 'pending_requester_input';
    }

    public function recordPostLaunchReview(User $user, PraRequest $request): bool
    {
        return $this->riskTeam($user, $request, 'pra.review.manage');
    }

    public function linkRegister(User $user, PraRequest $request): bool
    {
        return $this->riskTeam($user, $request, 'pra.register.link');
    }

    /**
     * D5: the per-analyst breakdown is withheld from analysts themselves, so
     * the PRA queue is not a peer-surveillance tool.
     */
    public function viewAnalystPerformance(User $user): bool
    {
        return $user->can('pra.analytics.view') && $user->can('pra.analytics.analyst');
    }

    /**
     * ERM-13.47 / D6.5: the report is downloadable once it carries an approval.
     * The requester gets it from `published`; the risk team and approvers from
     * `approved`. Before that there is nothing to download, so the answer is 404.
     */
    public function downloadReport(User $user, PraRequest $request): bool
    {
        if (! $this->view($user, $request)) {
            return false;
        }

        $published = ['published', 'post_launch_review', 'closed'];

        if ($this->isRequester($user, $request)) {
            return in_array($request->status, $published, true);
        }

        return in_array($request->status, ['approved', 'approved_with_conditions', ...$published], true);
    }

    public function exportAudit(User $user, PraRequest $request): bool
    {
        return $this->riskTeam($user, $request, 'pra.analytics.view');
    }

    /**
     * Permission → tenancy → domain rule, with the draft carve-out: the risk
     * team never acts on a requester's private draft.
     */
    private function riskTeam(User $user, PraRequest $request, string $permission): bool
    {
        if (! $user->can($permission)) {
            return false;
        }

        if (! $this->sameOrganization($user, $request)) {
            return false;
        }

        return $request->status !== 'draft';
    }

    private function sameOrganization(User $user, PraRequest $request): bool
    {
        return (int) $user->organization_id === (int) $request->organization_id;
    }

    private function isRequester(User $user, PraRequest $request): bool
    {
        return (int) $request->requester_id === (int) $user->id;
    }
}
