--TEST--
The result of the test run in JSON format says that the test runner crashed
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--json';
$_SERVER['argv'][] = '--configuration';
$_SERVER['argv'][] = __DIR__ . '/_files/code-coverage-driver/phpunit-class-does-not-exist.xml';
$_SERVER['argv'][] = '--cache-directory';
$_SERVER['argv'][] = __DIR__ . '/_files/code-coverage-driver/.phpunit.cache.class-does-not-exist.json';

require __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--CLEAN--
<?php declare(strict_types=1);
require __DIR__ . '/../../_files/delete_directory.php';

delete_directory(__DIR__ . '/_files/code-coverage-driver/.phpunit.cache.class-does-not-exist.json');
--EXPECTF--
{"schemaVersion":1,"invocation":%s,"outcome":{"status":"crashed","shellExitCode":255,"time":"%s","duration":0.0},"tests":{"selected":0,"run":0,"passed":0,"failed":0,"errored":0,"skipped":0,"incomplete":0,"risky":0,"assertions":0},"observations":[{"kind":"crash","origin":"test-runner","failsRun":true,"throwable":{"class":"PHPUnit\\Runner\\CodeCoverageDriverException","type":"exception"},"message":"Configured code coverage driver class \"PHPUnit\\TestFixture\\CodeCoverageDriver\\DoesNotExist\" does not exist","file":"%sCodeCoverageDriverFactory.php","line":%d,"trace":[%s]}]}
