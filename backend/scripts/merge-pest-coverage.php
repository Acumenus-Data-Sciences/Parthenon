<?php

declare(strict_types=1);

namespace Parthenon\Testing;

use RuntimeException;
use SebastianBergmann\CodeCoverage\CodeCoverage;
use SebastianBergmann\CodeCoverage\Report\Clover;

/** Merge line hits before rendering Clover so overlapping lines count once. */
final class PestCoverage
{
    /** @var array<string, string> */
    private array $reports = [];

    public function allocate(string $lane): string
    {
        $path = tempnam(sys_get_temp_dir(), 'parthenon-coverage-');
        if ($path === false) {
            throw new RuntimeException("Cannot allocate a coverage file for $lane");
        }

        return $this->reports[$lane] = $path;
    }

    /** @param non-empty-string $destination */
    public function writeClover(string $destination): void
    {
        $combined = null;
        foreach ($this->reports as $lane => $path) {
            // Only read private files allocated for this run's PHPUnit --coverage-php output.
            if (! is_file($path) || filesize($path) === 0) {
                throw new RuntimeException("Missing coverage for $lane");
            }
            $coverage = require $path;
            if (! $coverage instanceof CodeCoverage) {
                throw new RuntimeException("Invalid coverage for $lane");
            }

            if ($combined === null) {
                $combined = $coverage;
            } else {
                $combined->merge($coverage);
            }
        }

        if ($combined === null) {
            throw new RuntimeException('No lane coverage was collected');
        }
        (new Clover)->process($combined, $destination);
    }

    public function __destruct()
    {
        foreach ($this->reports as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }
}
