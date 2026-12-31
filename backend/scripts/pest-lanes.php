<?php

declare(strict_types=1);

namespace Parthenon\Testing;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;

/**
 * The same inventory drives composer test, individual lanes and CI.
 * Run composer test:lanes to check discovery without booting Laravel.
 * CI migrates a fresh database. Local parthenon_testing is pre-migrated,
 * so RefreshDatabase does not apply new migrations to that shared schema.
 */
final class PestLanes
{
    public const LIVE_OMOP = 'tests/Feature/Database/CrossSchemaForeignKeyTest.php';

    // New Feature subdirectories need an explicit home. Files at the root
    // of Feature and new tests nested in existing modules are automatic.
    private const MODULES = [
        'Achilles', 'Audit', 'Auth', 'Broadcasting', 'Commands', 'Commons',
        'Console', 'Crypto', 'Database', 'FeatureFlags', 'Fhir', 'Gis', 'Jobs',
        'Migrations', 'Observability', 'Omop', 'Profiler', 'Provenance',
        'Security', 'Services', 'Shiny', 'Studies', 'StudyDesign', 'Templates',
        'Tenancy', 'Vocabulary', 'Wiki',
    ];

    /** @return array<string, list<string>> */
    public static function discover(string $root): array
    {
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root.'/tests', FilesystemIterator::SKIP_DOTS)
        );
        $paths = [];
        foreach ($files as $file) {
            if ($file->isFile() && str_ends_with($file->getFilename(), 'Test.php')) {
                $paths[] = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
            }
        }
        sort($paths);

        return self::assign($paths);
    }

    /**
     * @param  list<string>  $paths
     * @return array<string, list<string>>
     */
    public static function assign(array $paths): array
    {
        $lanes = array_fill_keys(['unit', 'integration', 'feature:api', 'feature:finngen', 'feature:modules', 'live-omop'], []);
        $unassigned = [];
        foreach ($paths as $path) {
            $lane = match (true) {
                $path === self::LIVE_OMOP => 'live-omop',
                str_starts_with($path, 'tests/Unit/') => 'unit',
                str_starts_with($path, 'tests/Integration/') => 'integration',
                str_starts_with($path, 'tests/Feature/Api/') => 'feature:api',
                str_starts_with($path, 'tests/Feature/FinnGen/') => 'feature:finngen',
                dirname($path) === 'tests/Feature' => 'feature:modules',
                str_starts_with($path, 'tests/Feature/') && in_array(explode('/', $path)[2], self::MODULES, true) => 'feature:modules',
                default => null,
            };

            if ($lane === null) {
                $unassigned[] = $path;
            } else {
                $lanes[$lane][] = $path;
            }
        }

        if ($unassigned !== []) {
            throw new RuntimeException("Unassigned test files. Update scripts/pest-lanes.php\n".implode("\n", $unassigned));
        }

        return $lanes;
    }
}
