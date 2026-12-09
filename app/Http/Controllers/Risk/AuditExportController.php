<?php

namespace App\Http\Controllers\Risk;

use App\Http\Controllers\Controller;
use App\Services\Platform\AuditExportService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ThirdLine\Platform\Tenancy\TenantContext;

class AuditExportController extends Controller
{
    public function __construct(private readonly AuditExportService $exporter) {}

    public function exportRiskAuditTrail(Request $request): StreamedResponse
    {
        return $this->exporter->exportRiskAuditTrailCsv(
            (int) TenantContext::organizationId(),
            $request->only(['entity_type', 'entity_id', 'action_type', 'changed_by', 'from', 'to'])
        );
    }

    public function exportActivityLog(Request $request): StreamedResponse
    {
        return $this->exporter->exportActivityLogCsv(
            (int) TenantContext::organizationId(),
            $request->only(['event', 'user_id', 'auditable_type', 'from', 'to', 'search'])
        );
    }
}
