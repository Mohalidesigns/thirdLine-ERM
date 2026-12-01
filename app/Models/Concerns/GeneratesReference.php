<?php

namespace App\Models\Concerns;

use ThirdLine\Platform\Tenancy\TenantContext;

/**
 * Human-readable business keys per the ThirdLine standard §9.2:
 * PREFIX-[YEAR-]NNN, organization-scoped, rendered in font-mono in the UI.
 */
trait GeneratesReference
{
    public static function nextReference(string $prefix, bool $withYear = true, string $column = 'incident_ref'): string
    {
        $year = now()->year;
        $stem = $withYear ? "{$prefix}-{$year}-" : "{$prefix}-";

        // The user's organisation covers a request with no tenant set. With neither,
        // organizationId() throws: an unscoped number would run across all tenants.
        $orgId = TenantContext::organizationIdOrNull()
            ?? auth()->user()->organization_id
            ?? TenantContext::organizationId();

        $last = static::withoutGlobalScopes()
            ->where($column, 'like', $stem.'%')
            ->where('organization_id', $orgId)
            ->orderByDesc('id')
            ->value($column);

        $next = $last ? ((int) substr($last, strlen($stem))) + 1 : 1;

        return $stem.str_pad((string) $next, 3, '0', STR_PAD_LEFT);
    }
}
