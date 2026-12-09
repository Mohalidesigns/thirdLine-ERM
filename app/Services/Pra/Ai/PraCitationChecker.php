<?php

namespace App\Services\Pra\Ai;

/**
 * Validates every AI finding's source_ids against the issued context-bundle IDs (ERM-13.22).
 *
 * `PRIOR:` and `FB:` ids (ADR 0032 D4) are calibration, not evidence. They are
 * never in the bundle's allowed list, and they are refused here even if a caller
 * passed one in: a finding that cites only these is `unsupported`.
 */
class PraCitationChecker
{
    public const NON_CITABLE_PREFIXES = ['PRIOR:', 'FB:'];

    public static function isCitable(string $id): bool
    {
        foreach (self::NON_CITABLE_PREFIXES as $prefix) {
            if (str_starts_with($id, $prefix)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  list<string>  $bundleSourceIds
     * @param  list<string>  $findingSourceIds
     * @return array{status: string, valid_ids: list<string>, invalid_ids: list<string>}
     */
    public function verify(array $bundleSourceIds, array $findingSourceIds): array
    {
        $allowed = array_flip(array_filter($bundleSourceIds, [self::class, 'isCitable']));
        $valid = [];
        $invalid = [];

        foreach ($findingSourceIds as $id) {
            $idStr = (string) $id;
            if (! self::isCitable($idStr)) {
                continue;
            }
            if (isset($allowed[$idStr])) {
                $valid[] = $idStr;
            } else {
                $invalid[] = $idStr;
            }
        }

        $status = ($valid !== [] && $invalid === []) ? 'supported' : 'unsupported';

        return [
            'status' => $status,
            'valid_ids' => array_values(array_unique($valid)),
            'invalid_ids' => array_values(array_unique($invalid)),
        ];
    }
}
