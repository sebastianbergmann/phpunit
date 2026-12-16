--TEST--
Result cache is written when the name of a data set is not valid UTF-8
--FILE--
<?php declare(strict_types=1);
$cacheDirectory = sys_get_temp_dir() . '/phpunit-result-cache-data-set-name-not-valid-utf8';
$resultCache    = $cacheDirectory . '/test-results';

@unlink($resultCache);

require __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run([
    $_SERVER['argv'][0],
    '--no-configuration',
    '--no-output',
    '--cache-directory',
    $cacheDirectory,
    '--cache-result',
    __DIR__ . '/../../_files/InvalidXmlCharactersTest.php',
]);

foreach (array_keys(json_decode(file_get_contents($resultCache), true)['times']) as $id) {
    print json_encode($id) . PHP_EOL;
}

unlink($resultCache);
rmdir($cacheDirectory);
--EXPECT--
"PHPUnit\\TestFixture\\InvalidXmlCharactersTest::testOne with data set \"invalid \\x80 byte\""
"PHPUnit\\TestFixture\\InvalidXmlCharactersTest::testOne with data set \"control \u001b character\""
