<?php

declare(strict_types=1);

namespace App\Services\Studies\Runs;

use App\Support\Statistics\Multiplicity;

/** One locked family, keyed by hypothesis. Never correct a paginated or per-execution list. */
final class RunCalibrationFamily
{
    /**
     * @param  array<string, mixed>  $contract
     * @param  array<string, array<string, array<string, mixed>>>  $calibrated  Eligible contrast => outcome => validated artifact.
     * @param  array<string, array<string, true>>  $blinded  Failed or incomplete S5 secondary pairs.
     * @return array<string, array<string, array<string, mixed>>>
     */
    public static function adjust(array $contract, array $calibrated, array $blinded): array
    {
        $primary = $contract['primary_contrast_key'];
        $outcome = $contract['primary_outcome_key'];
        $declared = array_column($contract['contrasts'], 'key');
        $supplied = array_keys($calibrated + $blinded);
        RunEvidenceMismatch::check(! isset($blinded[$primary][$outcome]) && count($declared) === count($supplied)
            && array_diff($declared, $supplied) === [], 'contrast set');
        $remaining = $calibrated;
        $take = static function (string $key, string $endpoint) use (&$remaining): float {
            $p = RunEvidenceMismatch::probability($remaining[$key][$endpoint]['calibrated_p'] ?? null, 'calibrated p');
            unset($remaining[$key][$endpoint]);

            return $p;
        };

        // The primary is calibrated, never a member of the BH family.
        $take($primary, $outcome);
        $family = [];
        $eligible = [];
        foreach ($contract['secondary_hypotheses'] as $i => $hypothesis) {
            $key = $hypothesis['contrast_key'];
            $endpoint = $hypothesis['outcome_key'];
            if (($blinded[$key][$endpoint] ?? false) === true) {
                // Keep the locked BH denominator. The p = 1 placeholder
                // exists only in this calculation, never in a result row.
                unset($blinded[$key][$endpoint]);
                $family[$i] = 1.0;

                continue;
            }
            $family[$i] = $take($key, $endpoint);
            $eligible[$i] = [$key, $endpoint];
        }
        RunEvidenceMismatch::check(array_filter($remaining) === [] && array_filter($blinded) === [], 'unexpected calibrated or blinded outcome');

        $adjusted = Multiplicity::benjaminiHochberg($family);
        foreach ($eligible as $i => [$key, $endpoint]) {
            $calibrated[$key][$endpoint]['calibrated_adjusted_p'] = $adjusted[$i];
        }

        return $calibrated;
    }
}
