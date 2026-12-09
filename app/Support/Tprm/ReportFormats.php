<?php

namespace App\Support\Tprm;

use ThirdLine\Reporting\DocumentRenderer;

/**
 * The formats the TPRM regulator registers and packs offer (ADR 0032 D2.1, A5).
 *
 * `DocumentRenderer::SUPPORTED` is what the renderer CAN produce; this is what
 * these surfaces OFFER. They are XLSX/CSV registers with a PDF rendering, and
 * Word is deliberately not among them: a request for it is a 422, not a
 * `match` arm that was written before Word existed and now 500s.
 */
final class ReportFormats
{
    /** @var list<string> */
    public const OFFERED = [DocumentRenderer::FORMAT_PDF, DocumentRenderer::FORMAT_XLSX, DocumentRenderer::FORMAT_CSV];

    public static function resolve(DocumentRenderer $renderer, string $requested): string
    {
        try {
            return $renderer->normalise($requested, self::OFFERED);
        } catch (\InvalidArgumentException $e) {
            abort(422, $e->getMessage());
        }
    }
}
