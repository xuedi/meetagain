#!/usr/bin/env php
<?php declare(strict_types=1);

$root = dirname(__DIR__);

$command = sprintf(
    '%s %s debug:container --deprecations --format=json --env=dev --no-ansi 2>&1',
    escapeshellarg(PHP_BINARY),
    escapeshellarg($root . '/bin/console'),
);
exec($command, $output, $exitCode);
$raw = implode("\n", $output);
$report = json_decode($raw, true);

if ($exitCode !== 0 || !is_array($report) || !is_array($report['deprecations'] ?? null)) {
    echo 'Could not read the container deprecations:' . PHP_EOL . $raw . PHP_EOL;
    exit(1);
}

if ($report['deprecations'] === []) {
    echo 'Container compiles without deprecations.' . PHP_EOL;
    exit(0);
}

echo sprintf('The container build logs %d deprecation(s):', $report['remainingCount'] ?? 0), PHP_EOL;
foreach ($report['deprecations'] as $deprecation) {
    echo sprintf('  %dx %s', $deprecation['count'], $deprecation['message']), PHP_EOL;
}
exit(1);
