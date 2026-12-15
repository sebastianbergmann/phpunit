<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TestFixture\ParallelExclusivity\Crash;

use function file_get_contents;
use function getenv;
use function substr_count;
use PHPUnit\Framework\Attributes\DoNotRunInParallel;
use PHPUnit\Framework\TestCase;
use PHPUnit\TestFixture\ParallelExclusivity\Log;

require_once __DIR__ . '/../Log.php';

#[DoNotRunInParallel]
final class BExclusiveTest extends TestCase
{
    public function testThatCrashesOnTheFirstAttempt(): void
    {
        Log::write('start BExclusiveTest');

        if (substr_count((string) file_get_contents((string) getenv('PHPUNIT_TEST_LOG')), 'start BExclusiveTest') === 1) {
            exit(1);
        }

        Log::write('end BExclusiveTest');

        $this->assertTrue(true);
    }
}
