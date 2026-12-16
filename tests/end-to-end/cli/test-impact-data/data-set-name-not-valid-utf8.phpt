--TEST--
A test with a data set whose name is not valid UTF-8 is recorded, and is not run again when it cannot be affected by what changed
--CONFLICTS--
test-impact-data
--FILE--
<?php declare(strict_types=1);
$process = proc_open(
    [
        PHP_BINARY,
        __DIR__ . '/../../../../phpunit',
        '--no-output',
        '--configuration',
        __DIR__ . '/_files/data-set-name-not-valid-utf8/phpunit.xml',
    ],
    [1 => ['pipe', 'w']],
    $pipes,
);

stream_get_contents($pipes[1]);
fclose($pipes[1]);
proc_close($process);

require __DIR__ . '/_files/print-recorded-test-impact-data.php';

print_recorded_test_impact_data(__DIR__ . '/_files/data-set-name-not-valid-utf8/.phpunit.cache/test-impact-data');

print PHP_EOL;

$_SERVER['argv'][] = '--no-progress';
$_SERVER['argv'][] = '--colors=never';
$_SERVER['argv'][] = '--configuration';
$_SERVER['argv'][] = __DIR__ . '/_files/data-set-name-not-valid-utf8/phpunit.xml';
$_SERVER['argv'][] = '--do-not-record-test-impact-data';
$_SERVER['argv'][] = '--only-impacted';

require __DIR__ . '/../../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--CLEAN--
<?php declare(strict_types=1);
require __DIR__ . '/../../../_files/delete_directory.php';

delete_directory(__DIR__ . '/_files/data-set-name-not-valid-utf8/.phpunit.cache');
--EXPECTF--
PHPUnit\TestFixture\TestImpactData\DataSetNameNotValidUtf8\CoveredTest::testAdds => Covered.php, CoveredTest.php
PHPUnit\TestFixture\TestImpactData\DataSetNameNotValidUtf8\CoveredTest::testAddsWithDataProvider#not valid UTF-8: \x80 => Covered.php, CoveredTest.php

PHPUnit %s by Sebastian Bergmann and contributors.

Runtime:       %s
Configuration: %s
Impact:        0 of 2 tests can be affected by what changed; 2 tests are not run
Recorded:      %s

No tests executed!
