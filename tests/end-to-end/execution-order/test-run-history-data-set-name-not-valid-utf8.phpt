--TEST--
Test run history is written when the name of a data set is not valid UTF-8
--FILE--
<?php declare(strict_types=1);
require __DIR__ . '/../../bootstrap.php';

require __DIR__ . '/../_files/test-run-history.php';

$cacheDirectory = sys_get_temp_dir() . '/phpunit-test-run-history-data-set-name-not-valid-utf8';
$testRunHistory = $cacheDirectory . '/test-run-history';

@unlink($testRunHistory);

(new PHPUnit\TextUI\Application)->run([
    $_SERVER['argv'][0],
    '--no-configuration',
    '--no-output',
    '--cache-directory',
    $cacheDirectory,
    '--record-test-run-history',
    __DIR__ . '/../../_files/InvalidXmlCharactersTest.php',
]);

foreach (array_keys(read_test_run_history($testRunHistory)['times']) as $id) {
    print json_encode($id) . PHP_EOL;
}

unlink($testRunHistory);
rmdir($cacheDirectory);
--EXPECT--
"PHPUnit\\TestFixture\\InvalidXmlCharactersTest::testOne with data set \"invalid \\x80 byte\""
"PHPUnit\\TestFixture\\InvalidXmlCharactersTest::testOne with data set \"control \\u{001B} character\""
