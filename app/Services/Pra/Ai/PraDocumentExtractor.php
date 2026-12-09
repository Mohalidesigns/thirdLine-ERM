<?php

namespace App\Services\Pra\Ai;

use App\Models\Pra\PraDocument;
use App\Services\FileUploadService;
use Illuminate\Support\Facades\Storage;

class PraDocumentExtractor
{
    public function __construct(
        private readonly PraExtractionGuard $guard,
    ) {}

    public function extract(PraDocument $document): string
    {
        if (! empty($document->extracted_text) && $document->extraction_status === 'extracted') {
            return $document->extracted_text;
        }

        $disk = Storage::disk(FileUploadService::DISK);
        if (! $disk->exists($document->storage_path)) {
            $document->update(['extraction_status' => 'failed']);

            return '';
        }

        $raw = $disk->get($document->storage_path);
        $ext = strtolower(pathinfo($document->original_filename, PATHINFO_EXTENSION));

        $text = match ($ext) {
            'txt', 'csv' => $raw,
            'docx' => $this->extractDocxXml($disk->path($document->storage_path)),
            'pdf' => $this->extractPrintableText($raw),
            default => $this->extractPrintableText($raw),
        };

        $sanitised = $this->guard->sanitise($text);
        $finalText = mb_substr($sanitised['text'], 0, 12000);

        $document->update([
            'extracted_text' => $finalText,
            'extraction_status' => $finalText !== '' ? 'extracted' : 'skipped',
        ]);

        return $finalText;
    }

    private function extractDocxXml(string $path): string
    {
        if (! class_exists(\ZipArchive::class)) {
            return '';
        }

        $zip = new \ZipArchive;
        if ($zip->open($path) !== true) {
            return '';
        }

        $xml = $zip->getFromName('word/document.xml') ?: '';
        $zip->close();

        return trim(strip_tags(str_replace('</w:p>', "\n", $xml)));
    }

    private function extractPrintableText(string $binary): string
    {
        if (mb_check_encoding($binary, 'UTF-8') && preg_match('/^[\x20-\x7E\r\n\t]+$/', substr($binary, 0, 200))) {
            return $binary;
        }

        preg_match_all('/[A-Za-z0-9][A-Za-z0-9\s\.,;:\-\(\)\/]{4,}/', $binary, $matches);

        return implode("\n", $matches[0] ?? []);
    }
}
