--TEST--
A PHPT test that executes code for which code coverage is collected
--FILE--
<?php declare(strict_types=1);
print (new PHPUnit\TestFixture\PhptCodeCoveragePathWithQuote\Greeter)->greet();
--EXPECT--
Hello
