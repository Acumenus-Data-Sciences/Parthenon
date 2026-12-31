#!/usr/bin/env php
<?php

declare(strict_types=1);

use Parthenon\Testing\PestCoverage;
use Parthenon\Testing\PestLanes;

require_once __DIR__.'/pest-lanes.php';

$root = dirname(__DIR__);
$selection = $argv[1] ?? 'all';

try {
    $lanes = PestLanes::discover($root);
} catch (RuntimeException $e) {
    fwrite(STDERR, $e->getMessage()."\n");
    exit(2);
}

if ($selection === '--check') {
    foreach ($lanes as $name => $paths) {
        printf("%s: %d files\n", $name, count($paths));
    }
    echo 'Opt-in only (composer test:live-omop): '.PestLanes::LIVE_OMOP."\n";
    exit(0);
}

if ($selection === 'all') {
    unset($lanes['live-omop']);
} elseif (isset($lanes[$selection])) {
    $lanes = [$selection => $lanes[$selection]];
} else {
    fwrite(STDERR, "Unknown test lane: $selection\n");
    exit(2);
}

$options = [];
$clover = null;
for ($i = 2; $i < $argc; $i++) {
    if ($argv[$i] === '--coverage-clover') {
        $clover = $argv[++$i] ?? '';
    } elseif (str_starts_with($argv[$i], '--coverage-clover=')) {
        $clover = substr($argv[$i], strlen('--coverage-clover='));
    } else {
        $options[] = $argv[$i];
    }
}

if ($clover === '') {
    fwrite(STDERR, "Expected a file path for --coverage-clover\n");
    exit(2);
}

if ($clover !== null) {
    require_once $root.'/vendor/autoload.php';
    require_once __DIR__.'/merge-pest-coverage.php';
    $coverage = new PestCoverage;
}

foreach ($lanes as $name => $paths) {
    if ($paths === []) {
        fwrite(STDERR, "No test files in $name\n");
        exit(2);
    }

    printf("\nRunning %s (%d files)\n", $name, count($paths));
    $command = [
        PHP_BINARY,
        $root.'/vendor/bin/pest',
        ...$paths,
        '--stop-on-failure',
        '--fail-on-empty-test-suite',
        '--do-not-fail-on-warning',
        '--do-not-fail-on-risky',
        '--do-not-fail-on-deprecation',
        '--do-not-fail-on-phpunit-deprecation',
        '--do-not-fail-on-phpunit-warning',
        '--do-not-fail-on-notice',
        '--do-not-fail-on-skipped',
        '--do-not-fail-on-incomplete',
        ...($name === 'live-omop' ? ['--group=live-omop', '--profile'] : ['--exclude-group=environment-bound']),
        ...$options,
    ];
    if (isset($coverage)) {
        $command[] = '--coverage-php='.$coverage->allocate($name);
    }

    $process = proc_open($command, [STDIN, STDOUT, STDERR], $pipes, $root);
    if (! is_resource($process)) {
        fwrite(STDERR, "Unable to start Pest for $name\n");
        exit(2);
    }

    $status = proc_close($process);
    if ($status !== 0) {
        exit($status);
    }
}

if (isset($coverage)) {
    $coverage->writeClover($clover);
}
