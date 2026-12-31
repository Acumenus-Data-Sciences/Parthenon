<?php

use Parthenon\Testing\PestLanes;

require_once dirname(__DIR__, 3).'/scripts/pest-lanes.php';

it('assigns each test to one lane and isolates only the live OMOP audit', function () {
    $paths = [
        'tests/Unit/OneTest.php',
        'tests/Integration/DatabaseConnections/SearchPathTest.php',
        'tests/Feature/Api/V1/StatusTest.php',
        'tests/Feature/FinnGen/ResultsTest.php',
        'tests/Feature/RootTest.php',
        'tests/Feature/Console/ImportTest.php',
        'tests/Feature/Profiler/ProfileTest.php',
        'tests/Feature/Database/TestDatabaseIsolationTest.php',
        'tests/Feature/Fhir/ExportTest.php',
        PestLanes::LIVE_OMOP,
    ];

    expect(PestLanes::assign($paths))->toBe([
        'unit' => [$paths[0]],
        'integration' => [$paths[1]],
        'feature:api' => [$paths[2]],
        'feature:finngen' => [$paths[3]],
        'feature:modules' => array_slice($paths, 4, 5),
        'live-omop' => [PestLanes::LIVE_OMOP],
    ]);
});

it('reports every unmapped test before starting Pest', function () {
    $files = ['tests/Feature/NewArea/Nested/MissingTest.php', 'tests/Other/OrphanTest.php'];

    expect(fn () => PestLanes::assign($files))
        ->toThrow(RuntimeException::class, implode("\n", $files));
});

it('discovers all test files independently of the configured lanes', function () {
    $lanes = PestLanes::discover(dirname(__DIR__, 3));

    expect($lanes['live-omop'])->toBe([PestLanes::LIVE_OMOP]);
    foreach ($lanes as $paths) {
        expect($paths)->not->toBeEmpty();
    }
});
