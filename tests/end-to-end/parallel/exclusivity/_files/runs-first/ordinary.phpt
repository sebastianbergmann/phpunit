--TEST--
PHPT test that records when it ran
--FILE--
<?php declare(strict_types=1);
require_once __DIR__ . '/../Log.php';

PHPUnit\TestFixture\ParallelExclusivity\Log::write('start ordinary.phpt');
PHPUnit\TestFixture\ParallelExclusivity\Log::write('end ordinary.phpt');
--EXPECT--
