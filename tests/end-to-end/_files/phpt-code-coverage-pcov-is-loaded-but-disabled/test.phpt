--TEST--
A PHPT test that executes code for which code coverage is collected
--FILE--
<?php declare(strict_types=1);
require __DIR__ . '/src/Greeter.php';

print (new PHPUnit\TestFixture\PhptCodeCoveragePcovIsLoadedButDisabled\Greeter)->greet();
--EXPECT--
Hello
