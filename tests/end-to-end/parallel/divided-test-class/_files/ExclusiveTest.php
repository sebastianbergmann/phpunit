<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TestFixture\ParallelDividedTestClass;

use PHPUnit\Framework\Attributes\DoNotRunInParallel;
use PHPUnit\Framework\Attributes\RunTestsInParallel;
use PHPUnit\Framework\TestCase;

#[RunTestsInParallel]
#[DoNotRunInParallel]
final class ExclusiveTest extends TestCase
{
    private static int $numberOfTestsRunInThisProcess = 0;

    public function testOne(): void
    {
        self::$numberOfTestsRunInThisProcess++;

        $this->assertSame(1, self::$numberOfTestsRunInThisProcess);
    }

    public function testTwo(): void
    {
        self::$numberOfTestsRunInThisProcess++;

        $this->assertSame(2, self::$numberOfTestsRunInThisProcess);
    }
}
