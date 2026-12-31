<?php

namespace App\Services\Profiler;

use App\Models\App\FieldProfile;
use App\Models\App\SourceProfile;

class ScanComparisonService
{
    /**
     * Compare two source profile scans and return regressions, improvements, and schema changes.
     *
     * @return array{summary: array<string, mixed>, regressions: list<array<string, mixed>>, improvements: list<array<string, mixed>>, schema_changes: list<array<string, mixed>>, vocabulary_changes: list<array<string, mixed>>, distribution_changes: list<array<string, mixed>>}
     */
    public function compare(SourceProfile $current, SourceProfile $baseline): array
    {
        $currentFields = $current->fields()->get();
        $baselineFields = $baseline->fields()->get();

        // Schema-qualified tables and quoted column names can contain dots.
        // PostgreSQL identifiers cannot contain a NUL byte.
        $currentIndex = [];
        foreach ($currentFields as $field) {
            $key = $field->table_name."\0".$field->column_name;
            $currentIndex[$key] = $field;
        }

        $baselineIndex = [];
        foreach ($baselineFields as $field) {
            $key = $field->table_name."\0".$field->column_name;
            $baselineIndex[$key] = $field;
        }

        $allKeys = array_unique(array_merge(array_keys($currentIndex), array_keys($baselineIndex)));
        sort($allKeys);

        $regressions = [];
        $improvements = [];
        $schemaChanges = [];
        $vocabularyChanges = [];
        $distributionChanges = [];
        $comparedDistributions = 0;

        foreach ($allKeys as $key) {
            [$tableName, $columnName] = explode("\0", $key, 2);
            $inCurrent = isset($currentIndex[$key]);
            $inBaseline = isset($baselineIndex[$key]);

            // Schema changes: added, removed, or type changed
            if ($inCurrent && ! $inBaseline) {
                $schemaChanges[] = [
                    'table' => $tableName,
                    'column' => $columnName,
                    'change' => 'added',
                    'type' => $currentIndex[$key]->inferred_type,
                    'current_type' => $currentIndex[$key]->inferred_type,
                ];

                continue;
            }

            if (! $inCurrent && $inBaseline) {
                $schemaChanges[] = [
                    'table' => $tableName,
                    'column' => $columnName,
                    'change' => 'removed',
                    'type' => $baselineIndex[$key]->inferred_type,
                    'baseline_type' => $baselineIndex[$key]->inferred_type,
                ];

                continue;
            }

            // Both exist — check for type change
            $currentField = $currentIndex[$key];
            $baselineField = $baselineIndex[$key];

            if ($currentField->inferred_type !== $baselineField->inferred_type) {
                $schemaChanges[] = [
                    'table' => $tableName,
                    'column' => $columnName,
                    'change' => 'type_changed',
                    'type' => $currentField->inferred_type,
                    'baseline_type' => $baselineField->inferred_type,
                    'current_type' => $currentField->inferred_type,
                ];
            }

            // Null percentage: regression if increased > 5pp, improvement if decreased > 5pp
            $currentNull = (float) $currentField->null_percentage;
            $baselineNull = (float) $baselineField->null_percentage;
            $nullDelta = round($currentNull - $baselineNull, 2);

            if ($nullDelta > 5) {
                $regressions[] = [
                    'table' => $tableName,
                    'column' => $columnName,
                    'metric' => 'null_pct',
                    'baseline' => $baselineNull,
                    'current' => $currentNull,
                    'delta' => round($nullDelta, 2),
                ];
            } elseif ($nullDelta < -5) {
                $improvements[] = [
                    'table' => $tableName,
                    'column' => $columnName,
                    'metric' => 'null_pct',
                    'baseline' => $baselineNull,
                    'current' => $currentNull,
                    'delta' => round($nullDelta, 2),
                ];
            }

            // Distinct count: regression if dropped > 20%
            $currentDistinct = (int) $currentField->distinct_count;
            $baselineDistinct = (int) $baselineField->distinct_count;

            if ($baselineDistinct > 0) {
                $distinctDeltaPct = ($currentDistinct - $baselineDistinct) / $baselineDistinct * 100;

                if ($distinctDeltaPct < -20) {
                    $regressions[] = [
                        'table' => $tableName,
                        'column' => $columnName,
                        'metric' => 'distinct_count',
                        'baseline' => $baselineDistinct,
                        'current' => $currentDistinct,
                        'delta' => $currentDistinct - $baselineDistinct,
                    ];
                }
            }

            if ($baselineField->inferred_type !== $currentField->inferred_type) {
                continue;
            }

            $before = $this->frequencies($baselineField);
            $after = $this->frequencies($currentField);
            if ($before === [] || $after === []) {
                continue;
            }

            $comparedDistributions++;
            $column = ['table' => $tableName, 'column' => $columnName];
            $added = count(array_diff_key($after, $before));
            $removed = count(array_diff_key($before, $after));
            if ($added || $removed) {
                $vocabularyChanges[] = $column + [
                    'baseline' => count($before),
                    'current' => count($after),
                    'added' => $added,
                    'removed' => $removed,
                ];
            }

            // Total variation on the *recorded* top values. Normalizing each
            // side separately prevents larger scans from looking like drift.
            $beforeTotal = array_sum($before);
            $afterTotal = array_sum($after);
            $distance = 0.0;
            foreach ($before + $after as $value => $_) {
                $distance += abs(($after[$value] ?? 0) / $afterTotal - ($before[$value] ?? 0) / $beforeTotal);
            }
            $variation = round(100 * $distance / 2, 2);
            if ($variation > 0) {
                $distributionChanges[] = $column + [
                    'baseline_top_pct' => round(100 * max($before) / $beforeTotal, 2),
                    'current_top_pct' => round(100 * max($after) / $afterTotal, 2),
                    'total_variation_pct' => $variation,
                ];
            }
        }

        $baselineRows = $baseline->total_rows ?? $baseline->row_count;
        $currentRows = $current->total_rows ?? $current->row_count;
        $summary = [
            'grade_change' => [
                'baseline' => $baseline->overall_grade,
                'current' => $current->overall_grade,
            ],
            'regressions' => count($regressions),
            'improvements' => count($improvements),
            'schema_changes' => count($schemaChanges),
            'compared_distributions' => $comparedDistributions,
            'vocabulary_changes' => count($vocabularyChanges),
            'distribution_changes' => count($distributionChanges),
            'row_count_delta' => [
                'baseline' => $baselineRows,
                'current' => $currentRows,
                'delta_pct' => $baselineRows > 0 && $currentRows !== null
                    ? round(($currentRows - $baselineRows) / $baselineRows * 100, 1)
                    : null,
            ],
        ];

        return [
            'summary' => $summary,
            'regressions' => $regressions,
            'improvements' => $improvements,
            'schema_changes' => $schemaChanges,
            'vocabulary_changes' => $vocabularyChanges,
            'distribution_changes' => $distributionChanges,
        ];
    }

    /**
     * BlackRabbit persists top-value maps in sample_values. Older scans can
     * have a dedicated top_values map or a list of value/frequency pairs.
     * Never compare redacted fields or return the values in the response.
     *
     * @return array<array-key, int>
     */
    private function frequencies(FieldProfile $field): array
    {
        if ($field->is_potential_pii || $field->pii_type !== null) {
            return [];
        }

        $values = $field->top_values ?: $field->sample_values;
        if (empty($values) || ! is_array($values)) {
            return [];
        }

        $pairs = array_is_list($values) && is_array($values[0]);
        $counts = [];
        foreach ($values as $key => $count) {
            if ($pairs) {
                if (! is_array($count) || ! is_scalar($count['value'] ?? null)) {
                    return [];
                }
                $key = (string) $count['value'];
                $count = $count['frequency'] ?? $count['count'] ?? null;
            }
            if ((! is_int($count) && ! (is_string($count) && ctype_digit($count))) || (int) $count <= 0) {
                return [];
            }
            $counts[$key] = ($counts[$key] ?? 0) + (int) $count;
        }

        // PHP re-encodes a map keyed by 0, 1, ... as a list. Only accept
        // ambiguous numeric samples when the full frequency totals match.
        if (! $pairs && array_is_list($values) && ! $field->top_values
            && (count($counts) !== $field->distinct_count || array_sum($counts) !== $field->non_null_count)) {
            return [];
        }

        return $counts;
    }
}
