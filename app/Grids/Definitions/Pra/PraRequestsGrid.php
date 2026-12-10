<?php

namespace App\Grids\Definitions\Pra;

use App\Grids\Column;
use App\Grids\Filter;
use App\Grids\GridDefinition;
use App\Models\BusinessUnit;
use App\Models\Pra\PraRequest;
use App\Models\Pra\PraSignature;
use App\Models\RiskCategory;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use ThirdLine\Platform\Tenancy\TenantContext;

/**
 * The PRA register (ADR 0031 promised it, ADR 0032 D5 requires it): the
 * pipeline as a grid, so the same filters drive the screen and the export.
 * Columns include the approver and the attestation time, read from the
 * append-only `pra_signatures` rows rather than inferred from status.
 *
 * Scope matches the analytics dashboard: drafts never appear, and a user
 * without enterprise analytics sees only their own department.
 */
class PraRequestsGrid extends GridDefinition
{
    public function name(): string
    {
        return 'pra_requests';
    }

    public function permission(): string
    {
        return 'pra.analytics.view';
    }

    public function query(): Builder
    {
        $user = auth()->user();
        $query = PraRequest::query()
            ->with(['requester:id,name', 'businessUnit:id,name', 'analysts.analyst:id,name', 'signatures'])
            ->where('organization_id', TenantContext::organizationId())
            ->where('status', '!=', 'draft');

        if ($user instanceof User && ! $user->can('pra.analytics.enterprise')) {
            $user->business_unit_id
                ? $query->where('business_unit_id', $user->business_unit_id)
                : $query->where('requester_id', $user->id);
        }

        return $query;
    }

    public function columns(): array
    {
        return [
            Column::make('reference_code', 'Reference')->sortable()->searchable()
                ->linkTo(fn (PraRequest $r) => route('pra.review.show', $r)),
            Column::make('title', 'Title')->sortable()->searchable(),
            Column::make('request_type', 'Type')->sortable(),
            Column::make('status', 'Status')->sortable(),
            Column::make('overall_rating', 'Rating')->sortable()
                ->using(fn (PraRequest $r) => $r->overall_rating ?? '—'),
            Column::make('requester.name', 'Requester')
                ->using(fn (PraRequest $r) => $r->requester->name ?? '—'),
            Column::make('businessUnit.name', 'Department')
                ->using(fn (PraRequest $r) => $r->businessUnit->name ?? '—'),
            Column::make('analyst', 'Analyst')
                ->using(fn (PraRequest $r) => $r->analysts->map(fn ($a) => $a->analyst?->name)->filter()->implode(', ') ?: '—'),
            Column::make('approver', 'Approver')
                ->using(fn (PraRequest $r) => $this->lastDecision($r)->signer_name_snapshot ?? '—'),
            Column::make('attested_at', 'Attested')->date()
                ->using(fn (PraRequest $r) => $this->lastDecision($r)?->signed_at),
            Column::make('published_at', 'Published')->sortable()->date(),
            Column::make('created_at', 'Submitted')->sortable()->date(),
        ];
    }

    public function filters(): array
    {
        $org = fn () => TenantContext::organizationId();

        return [
            Filter::make('period', 'Any time')->options([
                '30' => 'Last 30 days',
                '90' => 'Last 90 days',
                '365' => 'Last 12 months',
            ])->apply(function (Builder $q, string $v): void {
                $q->where('created_at', '>=', now()->subDays((int) $v));
            }),
            Filter::make('status', 'All statuses')->options(fn () => PraRequest::query()
                ->where('organization_id', $org())->where('status', '!=', 'draft')
                ->distinct()->orderBy('status')->pluck('status', 'status')->all()),
            Filter::make('rating', 'All ratings')->column('overall_rating')->options([
                'Low' => 'Low', 'Medium' => 'Medium', 'High' => 'High', 'Critical' => 'Critical',
            ]),
            Filter::make('request_type', 'All types')->options(
                collect((array) config('pra.request_types'))->mapWithKeys(fn ($v, $k) => is_string($k) ? [$k => $v] : [$v => $v])->all()
            ),
            Filter::make('business_unit', 'All departments')->column('business_unit_id')
                ->options(fn () => BusinessUnit::where('organization_id', $org())->orderBy('name')->pluck('name', 'id')->all()),
            Filter::make('category', 'All categories')->column('risk_category_id')
                ->options(fn () => RiskCategory::where('organization_id', $org())->orderBy('name')->pluck('name', 'id')->all()),
            Filter::make('analyst', 'All analysts')->options(fn () => User::where('organization_id', $org())->orderBy('name')->pluck('name', 'id')->all())
                ->apply(function (Builder $q, string $v): void {
                    $q->whereHas('analysts', fn ($a) => $a->where('analyst_id', (int) $v));
                }),
        ];
    }

    public function defaultSort(): array
    {
        return ['created_at', 'desc'];
    }

    public function emptyMessage(): string
    {
        return 'No PRA requests match.';
    }

    private function lastDecision(PraRequest $r): ?PraSignature
    {
        return $r->signatures->sortByDesc('signed_at')->first();
    }
}
