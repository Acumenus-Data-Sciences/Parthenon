<?php

declare(strict_types=1);

namespace App\Services\Studies\Runs;

use RuntimeException;

/** Operational failure. Never turn an incomplete observation into a scientific decision. */
final class RunEvidenceMismatch extends RuntimeException
{
    /** @phpstan-assert true $valid */
    public static function check(bool $valid, string $field): void
    {
        if (! $valid) {
            throw new self("Missing or mismatched run evidence: {$field}.");
        }
    }

    public static function number(mixed $value, string $field): float
    {
        self::check((is_int($value) || is_float($value)) && is_finite((float) $value), $field);

        return (float) $value;
    }

    public static function probability(mixed $value, string $field): float
    {
        $p = self::number($value, $field);
        self::check($p >= 0 && $p <= 1, $field);

        return $p;
    }
}
