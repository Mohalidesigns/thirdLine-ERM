<?php

namespace App\Services\Platform;

use App\Models\BusinessProcess;
use App\Models\Control;
use App\Models\ErmEvidenceItem;
use App\Models\Incident;
use App\Models\Issue;
use App\Models\KeyRiskIndicator;
use App\Models\LossEvent;
use App\Models\Risk;
use App\Models\User;
use App\Services\AuditTrailService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Phase 6 — Shared Polymorphic Evidence Service.
 *
 * Unifies attachment storage, SHA-256 integrity hashing, tenant isolation,
 * and audit trail recording across core ERM entities.
 */
class EvidenceService
{
    /**
     * Allowed morph aliases mapped to their model classes.
     *
     * @var array<string, class-string<Model>>
     */
    public const ALLOWED_TYPES = [
        'risk' => Risk::class,
        'control' => Control::class,
        'key_risk_indicator' => KeyRiskIndicator::class,
        'business_process' => BusinessProcess::class,
        'issue' => Issue::class,
        'loss_event' => LossEvent::class,
        'incident' => Incident::class,
    ];

    /**
     * Resolve a tenant-scoped morph-mapped ERM subject.
     */
    public function resolveSubject(string $type, int $id, int $organizationId): Model
    {
        $key = strtolower(trim($type));
        if (! isset(self::ALLOWED_TYPES[$key])) {
            throw new InvalidArgumentException("Unsupported evidence subject type: {$type}");
        }

        $class = self::ALLOWED_TYPES[$key];

        /** @var Model|null $model */
        $model = $class::query()
            ->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->find($id);

        if (! $model) {
            abort(404, 'Target record not found in your organization.');
        }

        return $model;
    }

    /**
     * Attach an uploaded file as polymorphic evidence with SHA-256 checksum.
     *
     * @param  array{title?: string, category?: ?string, notes?: ?string}  $meta
     */
    public function attach(
        Model $subject,
        UploadedFile $file,
        array $meta,
        User $actor,
        string $disk = 'local'
    ): ErmEvidenceItem {
        $orgId = (int) $subject->getAttribute('organization_id');
        $morphType = $subject->getMorphClass();

        $originalName = $file->getClientOriginalName();
        $safeBase = Str::slug(pathinfo($originalName, PATHINFO_FILENAME)) ?: 'evidence';
        $ext = strtolower($file->getClientOriginalExtension() ?: 'bin');
        $storedName = $safeBase.'-'.Str::random(12).'.'.$ext;
        $directory = "erm-evidence/org-{$orgId}/{$morphType}/{$subject->getKey()}";

        $storedPath = $file->storeAs($directory, $storedName, $disk);
        $checksum = hash_file('sha256', $file->getRealPath()) ?: null;

        $item = ErmEvidenceItem::query()->create([
            'organization_id' => $orgId,
            'evidenceable_type' => $morphType,
            'evidenceable_id' => $subject->getKey(),
            'title' => trim((string) ($meta['title'] ?? '')) ?: $originalName,
            'category' => $meta['category'] ?? null,
            'file_name' => $originalName,
            'file_path' => $storedPath,
            'disk' => $disk,
            'mime_type' => $file->getClientMimeType(),
            'file_size' => (int) ($file->getSize() ?? 0),
            'checksum_sha256' => $checksum,
            'notes' => $meta['notes'] ?? null,
            'uploaded_by' => $actor->id,
        ]);

        AuditTrailService::record(
            $subject,
            'evidence_attached',
            'erm_evidence',
            null,
            [
                'evidence_id' => $item->id,
                'title' => $item->title,
                'file_name' => $item->file_name,
                'checksum_sha256' => $item->checksum_sha256,
            ],
            "Evidence attached: {$item->title}"
        );

        return $item;
    }

    /**
     * List all active evidence items for a given subject.
     *
     * @return Collection<int, ErmEvidenceItem>
     */
    public function listFor(Model $subject): Collection
    {
        return ErmEvidenceItem::query()
            ->withoutGlobalScopes()
            ->where('organization_id', (int) $subject->getAttribute('organization_id'))
            ->where('evidenceable_type', $subject->getMorphClass())
            ->where('evidenceable_id', $subject->getKey())
            ->with('uploader:id,name')
            ->orderByDesc('created_at')
            ->get();
    }

    /**
     * Stream an evidence file after enforcing organization isolation.
     */
    public function download(ErmEvidenceItem $item, int $organizationId): StreamedResponse
    {
        if ((int) $item->organization_id !== $organizationId) {
            abort(403, 'Evidence does not belong to your organization.');
        }

        if (! Storage::disk($item->disk)->exists($item->file_path)) {
            abort(404, 'Evidence file not found in storage.');
        }

        return Storage::disk($item->disk)->download($item->file_path, $item->file_name);
    }

    /**
     * Soft-delete an evidence record and log the removal on the parent subject.
     */
    public function delete(ErmEvidenceItem $item, User $actor, int $organizationId): void
    {
        if ((int) $item->organization_id !== $organizationId) {
            abort(403, 'Evidence does not belong to your organization.');
        }

        $subject = null;
        if (isset(self::ALLOWED_TYPES[$item->evidenceable_type])) {
            $class = self::ALLOWED_TYPES[$item->evidenceable_type];
            $subject = $class::query()
                ->withoutGlobalScopes()
                ->where('organization_id', $organizationId)
                ->find($item->evidenceable_id);
        }

        $item->delete();

        if ($subject) {
            AuditTrailService::record(
                $subject,
                'evidence_removed',
                'erm_evidence',
                ['evidence_id' => $item->id, 'title' => $item->title, 'file_name' => $item->file_name],
                null,
                "Evidence removed by {$actor->name}: {$item->title}"
            );
        }
    }
}
