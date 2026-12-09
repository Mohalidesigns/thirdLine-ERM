<?php

namespace App\Services\Platform;

use App\Models\ActivityLog;
use App\Models\RiskAuditTrail;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Phase 6 — Tenant-Scoped Audit & Activity Log CSV Export Service.
 *
 * Streams CSV exports for RiskAuditTrail and ActivityLog with strict
 * organization scoping and spreadsheet formula-injection neutralization.
 */
class AuditExportService
{
    /**
     * Neutralize leading spreadsheet formula characters (=, +, -, @, tab, CR).
     */
    public function sanitizeCsvCell(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        $str = is_scalar($value) ? (string) $value : (json_encode($value) ?: '');
        if ($str !== '' && preg_match('/^[=+\-@\t\r]/', $str)) {
            return "'".$str;
        }

        return $str;
    }

    /**
     * Stream tenant-scoped RiskAuditTrail rows as CSV.
     *
     * @param  array<string, mixed>  $filters
     */
    public function exportRiskAuditTrailCsv(int $organizationId, array $filters = []): StreamedResponse
    {
        $query = RiskAuditTrail::query()
            ->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->with('changedByUser:id,name,email');

        if (! empty($filters['entity_type'])) {
            $query->where('entity_type', (string) $filters['entity_type']);
        }
        if (! empty($filters['entity_id'])) {
            $query->where('entity_id', (int) $filters['entity_id']);
        }
        if (! empty($filters['action_type'])) {
            $query->where('action_type', (string) $filters['action_type']);
        }
        if (! empty($filters['changed_by'])) {
            $query->where('changed_by', (int) $filters['changed_by']);
        }
        if (! empty($filters['from'])) {
            $query->where('changed_at', '>=', (string) $filters['from']);
        }
        if (! empty($filters['to'])) {
            $query->where('changed_at', '<=', (string) $filters['to'].' 23:59:59');
        }

        $filename = 'risk-audit-trail-'.now()->format('Y-m-d-His').'.csv';

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fputcsv($out, [
                'ID',
                'Timestamp',
                'Entity Type',
                'Entity ID',
                'Action Type',
                'Field Changed',
                'Old Value',
                'New Value',
                'Actor',
                'IP Address',
                'Change Reason',
                'Chain Hash',
            ]);

            $query->orderByDesc('id')->chunk(500, function ($rows) use ($out) {
                foreach ($rows as $row) {
                    fputcsv($out, [
                        $row->id,
                        $row->changed_at?->toIso8601String() ?? '',
                        $this->sanitizeCsvCell($row->entity_type),
                        $row->entity_id,
                        $this->sanitizeCsvCell($row->action_type),
                        $this->sanitizeCsvCell($row->field_changed),
                        $this->sanitizeCsvCell($row->old_value),
                        $this->sanitizeCsvCell($row->new_value),
                        $this->sanitizeCsvCell($row->changedByUser?->name ?? 'System'),
                        $this->sanitizeCsvCell($row->ip_address),
                        $this->sanitizeCsvCell($row->change_reason),
                        $this->sanitizeCsvCell($row->hash),
                    ]);
                }
            });

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Stream tenant-scoped ActivityLog rows as CSV.
     *
     * @param  array<string, mixed>  $filters
     */
    public function exportActivityLogCsv(int $organizationId, array $filters = []): StreamedResponse
    {
        $query = ActivityLog::query()
            ->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->with('user:id,name,email');

        if (! empty($filters['event'])) {
            $query->where('event', (string) $filters['event']);
        }
        if (! empty($filters['user_id'])) {
            $query->where('user_id', (int) $filters['user_id']);
        }
        if (! empty($filters['auditable_type'])) {
            $query->where('auditable_type', (string) $filters['auditable_type']);
        }
        if (! empty($filters['from'])) {
            $query->where('occurred_at', '>=', (string) $filters['from']);
        }
        if (! empty($filters['to'])) {
            $query->where('occurred_at', '<=', (string) $filters['to'].' 23:59:59');
        }
        if (! empty($filters['search'])) {
            $search = (string) $filters['search'];
            $query->where(function ($q) use ($search) {
                $q->where('description', 'like', "%{$search}%")
                    ->orWhere('user_name', 'like', "%{$search}%")
                    ->orWhere('user_email', 'like', "%{$search}%")
                    ->orWhere('subject_label', 'like', "%{$search}%");
            });
        }

        $filename = 'activity-log-'.now()->format('Y-m-d-His').'.csv';

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fputcsv($out, [
                'ID',
                'Occurred At',
                'Event',
                'Actor Name',
                'Actor Email',
                'Subject Type',
                'Subject Label',
                'Description',
                'Method',
                'Route / URL',
                'IP Address',
            ]);

            $query->orderByDesc('occurred_at')->chunk(500, function ($rows) use ($out) {
                foreach ($rows as $row) {
                    fputcsv($out, [
                        $row->id,
                        $row->occurred_at?->toIso8601String() ?? '',
                        $this->sanitizeCsvCell($row->event),
                        $this->sanitizeCsvCell($row->user?->name ?? $row->user_name ?? 'System'),
                        $this->sanitizeCsvCell($row->user?->email ?? $row->user_email ?? ''),
                        $this->sanitizeCsvCell($row->auditable_type ? class_basename($row->auditable_type) : ''),
                        $this->sanitizeCsvCell($row->subject_label),
                        $this->sanitizeCsvCell($row->description),
                        $this->sanitizeCsvCell($row->method),
                        $this->sanitizeCsvCell($row->route_name ?: $row->url),
                        $this->sanitizeCsvCell($row->ip_address),
                    ]);
                }
            });

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
