<?php

namespace App\Http\Controllers\Risk;

use App\Http\Controllers\Controller;
use App\Models\ErmEvidenceItem;
use App\Services\Platform\EvidenceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ThirdLine\Platform\Tenancy\TenantContext;

class ErmEvidenceController extends Controller
{
    public function __construct(private readonly EvidenceService $evidence) {}

    public function store(Request $request, string $type, int $id): RedirectResponse
    {
        $validated = $request->validate([
            'file' => ['required', 'file', 'max:20480'],
            'title' => ['nullable', 'string', 'max:255'],
            'category' => ['nullable', 'string', 'max:60'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            $subject = $this->evidence->resolveSubject($type, $id, (int) TenantContext::organizationId());
        } catch (InvalidArgumentException $e) {
            abort(422, $e->getMessage());
        }

        $this->evidence->attach(
            $subject,
            $request->file('file'),
            [
                'title' => $validated['title'] ?? null,
                'category' => $validated['category'] ?? null,
                'notes' => $validated['notes'] ?? null,
            ],
            $request->user()
        );

        return back()->with('success', 'Evidence uploaded and hashed successfully.');
    }

    public function download(ErmEvidenceItem $evidence): StreamedResponse
    {
        return $this->evidence->download($evidence, (int) TenantContext::organizationId());
    }

    public function destroy(Request $request, ErmEvidenceItem $evidence): RedirectResponse
    {
        $this->evidence->delete($evidence, $request->user(), (int) TenantContext::organizationId());

        return back()->with('success', 'Evidence removed.');
    }
}
