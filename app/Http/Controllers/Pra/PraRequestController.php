<?php

namespace App\Http\Controllers\Pra;

use App\Http\Requests\Pra\StorePraClarificationRequest;
use App\Http\Requests\Pra\StorePraRequestRequest;
use App\Http\Requests\Pra\UpdatePraRequestRequest;
use App\Http\Requests\Pra\WithdrawPraRequestRequest;
use App\Models\Pra\PraComment;
use App\Models\Pra\PraDocument;
use App\Models\Pra\PraRequest;
use App\Presenters\Pra\PraRequestPresenter;
use App\Services\FileUploadService;
use App\Services\NotificationService;
use App\Services\Pra\PraIntakeService;
use App\Services\ReferenceCodeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ThirdLine\Reporting\DocumentRenderer;

class PraRequestController extends PraController
{
    public function __construct(
        private readonly PraRequestPresenter $presenter,
        private readonly PraIntakeService $intakeService,
        private readonly FileUploadService $fileUploadService,
        private readonly DocumentRenderer $documentRenderer,
    ) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', PraRequest::class);

        return Inertia::render('Pra/Requests/Index', $this->presenter->index($request, $request->user()));
    }

    public function create(Request $request): Response
    {
        $this->authorize('create', PraRequest::class);

        return Inertia::render('Pra/Requests/Form', $this->presenter->form($request->user()));
    }

    public function store(StorePraRequestRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $files = $request->file('documents', []);

        $praRequest = $this->intakeService->saveDraft(
            $request->user(),
            $validated,
            null,
            is_array($files) ? $files : [$files],
        );

        if (($validated['intent'] ?? 'draft') === 'submit') {
            $praRequest = $this->intakeService->submit($praRequest, $request->user());

            return redirect()
                ->route('pra.requests.show', $praRequest)
                ->with('success', "Request {$praRequest->reference_code} submitted.");
        }

        return redirect()
            ->route('pra.requests.edit', $praRequest)
            ->with('success', 'Draft saved.');
    }

    public function show(Request $request, PraRequest $praRequest): Response
    {
        $this->authorize('view', $praRequest);

        return Inertia::render('Pra/Requests/Show', $this->presenter->show($praRequest, $request->user()));
    }

    public function edit(Request $request, PraRequest $praRequest): Response
    {
        $this->authorize('update', $praRequest);

        return Inertia::render('Pra/Requests/Form', $this->presenter->form($request->user(), $praRequest));
    }

    public function update(UpdatePraRequestRequest $request, PraRequest $praRequest): RedirectResponse
    {
        $validated = $request->validated();
        $files = $request->file('documents', []);

        $praRequest = $this->intakeService->saveDraft(
            $request->user(),
            $validated,
            $praRequest,
            is_array($files) ? $files : [$files],
        );

        if (($validated['intent'] ?? 'draft') === 'submit') {
            $praRequest = $this->intakeService->submit($praRequest, $request->user());

            return redirect()
                ->route('pra.requests.show', $praRequest)
                ->with('success', "Request {$praRequest->reference_code} submitted.");
        }

        return redirect()
            ->route('pra.requests.edit', $praRequest)
            ->with('success', 'Draft updated.');
    }

    public function withdraw(WithdrawPraRequestRequest $request, PraRequest $praRequest): RedirectResponse
    {
        $this->authorize('withdraw', $praRequest);

        try {
            $this->intakeService->withdraw(
                $praRequest,
                $request->user(),
                $request->validated('reason'),
                $request->validated('reason_code'),
            );
        } catch (ValidationException $e) {
            return redirect()
                ->route('pra.requests.show', $praRequest)
                ->withErrors($e->errors());
        }

        return redirect()
            ->route('pra.requests.show', $praRequest)
            ->with('success', "Request {$praRequest->reference_code} withdrawn.");
    }

    public function downloadDocument(PraRequest $praRequest, PraDocument $document): StreamedResponse
    {
        $this->authorize('view', $praRequest);

        abort_unless((int) $document->pra_request_id === (int) $praRequest->id, 404);

        return $this->fileUploadService->download($document->storage_path, $document->original_filename);
    }

    public function downloadReport(PraRequest $praRequest, string $format): HttpResponse
    {
        $this->authorize('view', $praRequest);

        // ADR 0032 D6.5: nothing to download before the report carries an approval.
        abort_unless(request()->user()->can('downloadReport', $praRequest), 404);

        $fmt = $this->documentRenderer->normalise(strtolower($format), [DocumentRenderer::FORMAT_PDF, DocumentRenderer::FORMAT_DOCX]);
        $data = $this->presenter->reportViewData($praRequest, $fmt === DocumentRenderer::FORMAT_DOCX);
        $rendered = $this->documentRenderer->render('reports.pdf.pra-assessment', $data, $fmt);

        return response($rendered['content'], 200, [
            'Content-Type' => $rendered['mime'],
            'Content-Disposition' => "attachment; filename=\"{$praRequest->reference_code}.{$rendered['extension']}\"",
        ]);
    }

    public function postPublishComment(StorePraClarificationRequest $request, PraRequest $praRequest): RedirectResponse
    {
        $this->authorize('view', $praRequest);
        $message = $request->validated('message');

        PraComment::create([
            'organization_id' => $praRequest->organization_id,
            'pra_request_id' => $praRequest->id,
            'author_id' => $request->user()->id,
            'thread_type' => 'post_publish',
            'body' => $message,
            'visible_to_requester' => true,
        ]);

        $analystIds = $praRequest->analysts()->pluck('analyst_id')->all();
        if ($analystIds !== []) {
            NotificationService::sendMany(
                (int) $praRequest->organization_id,
                $analystIds,
                'pra_post_publish_query',
                "New Query on {$praRequest->reference_code}",
                $message,
                ['pra_request_id' => $praRequest->id],
                route('pra.review.show', $praRequest, false),
            );
        }

        return redirect()->route('pra.requests.show', $praRequest)->with('success', 'Query sent to risk team.');
    }

    public function resubmit(Request $request, PraRequest $praRequest): RedirectResponse
    {
        $this->authorize('view', $praRequest);
        $this->authorize('create', PraRequest::class);

        $revision = PraRequest::create([
            'organization_id' => $praRequest->organization_id,
            'reference_code' => ReferenceCodeService::generate('pra_requests', 'reference_code', 'PRA-DRAFT', 4, (int) $praRequest->organization_id),
            'title' => "{$praRequest->title} (Revision)",
            'request_type' => $praRequest->request_type,
            'business_unit_id' => $praRequest->business_unit_id,
            'department_name' => $praRequest->department_name,
            'requester_id' => $request->user()->id,
            'status' => 'draft',
            'urgency' => $praRequest->urgency,
            'current_process' => $praRequest->current_process,
            'proposed_process' => $praRequest->proposed_process,
            'justification' => $praRequest->justification,
            'affected_applications' => $praRequest->affected_applications,
            'parent_request_id' => $praRequest->id,
        ]);

        return redirect()->route('pra.requests.edit', $revision)->with('success', 'Linked revision draft created.');
    }
}
