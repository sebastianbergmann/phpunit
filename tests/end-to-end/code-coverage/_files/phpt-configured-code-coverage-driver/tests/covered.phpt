--TEST--
The configuration of the test runner is only available to the bootstrap script, not to the test
--FILE--
<?php declare(strict_types=1);
var_dump((new PHPUnit\TestFixture\PhptConfiguredCodeCoverageDriver\Covered)->doSomething());

print CONFIGURED_CODE_COVERAGE_DRIVER . PHP_EOL;

var_dump((new ReflectionProperty(PHPUnit\TextUI\Configuration\Registry::class, 'instance'))->getValue());
--EXPECT--
bool(true)
PHPUnit\TestFixture\PhptConfiguredCodeCoverageDriver\DriverThatReportsFilesOfFilter
NULL
