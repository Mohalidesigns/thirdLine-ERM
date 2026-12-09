<?php

namespace App\Services\Pra\Ai;

/**
 * Module-blind untrusted-input instruction stripper for uploaded PRA documents (ADR 0031 §3d).
 */
class PraExtractionGuard
{
    /** @var list<string> */
    private const INJECTION_PATTERNS = [
        '/ignore\s+(all\s+)?(previous|prior|above)\s+instructions?/i',
        '/disregard\s+(all\s+)?(previous|prior|above)\s+instructions?/i',
        '/you\s+are\s+now\s+/i',
        '/system\s*:\s*/i',
        '/<\s*system\s*>.*?<\s*\/\s*system\s*>/is',
        '/override\s+(risk\s+)?(score|rating|recommendation)/i',
    ];

    /**
     * @return array{text: string, stripped_count: int}
     */
    public function sanitise(string $rawText): array
    {
        $strippedCount = 0;
        $clean = $rawText;

        foreach (self::INJECTION_PATTERNS as $pattern) {
            $clean = (string) preg_replace($pattern, '[INSTRUCTION_STRIPPED]', $clean, -1, $count);
            $strippedCount += $count;
        }

        return [
            'text' => trim($clean),
            'stripped_count' => $strippedCount,
        ];
    }
}
