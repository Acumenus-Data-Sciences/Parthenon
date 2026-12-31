<?php

use Parthenon\Testing\PestCoverage;
use SebastianBergmann\CodeCoverage\CodeCoverage;
use SebastianBergmann\CodeCoverage\Driver\Driver;
use SebastianBergmann\CodeCoverage\Filter;
use SebastianBergmann\CodeCoverage\Report\PHP;

require_once dirname(__DIR__, 3).'/scripts/merge-pest-coverage.php';

it('combines overlapping lane hits without doubling the coverage denominator', function () {
    $source = tempnam(sys_get_temp_dir(), 'pest-source-');
    $clover = tempnam(sys_get_temp_dir(), 'pest-clover-');
    file_put_contents($source, "<?php\necho 1;\necho 2;\necho 3;\necho 4;\n");

    try {
        $reports = new PestCoverage;
        foreach (['unit' => [2, 3], 'integration' => [3, 4]] as $lane => $hits) {
            $filter = new Filter;
            $filter->includeFile($source);
            $part = new CodeCoverage($this->createStub(Driver::class), $filter);
            $lines = array_fill_keys([2, 3, 4, 5], []);
            foreach ($hits as $line) {
                $lines[$line] = [$lane];
            }
            $part->getData(true)->setLineCoverage([$source => $lines]);
            (new PHP)->process($part, $reports->allocate($lane));
        }
        $reports->writeClover($clover);
        $metrics = simplexml_load_file($clover)->project->metrics;
        expect((int) $metrics['statements'])->toBe(4)
            ->and((int) $metrics['coveredstatements'])->toBe(3);
    } finally {
        unlink($source);
        unlink($clover);
    }
});

it('rejects missing or invalid coverage and cleans up temporary files', function (string $contents, string $error) {
    $reports = new PestCoverage;
    $path = $reports->allocate('integration');
    file_put_contents($path, $contents);
    expect(fn () => $reports->writeClover($path.'.xml'))->toThrow(RuntimeException::class, $error);
    unset($reports);
    expect(is_file($path))->toBeFalse()
        ->and(is_file($path.'.xml'))->toBeFalse();
})->with([
    ['', 'Missing coverage for integration'],
    ['<?php return false;', 'Invalid coverage for integration'],
]);
