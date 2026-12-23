<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TestFixture\ParallelDivisibility;

use PHPUnit\Framework\Attributes\DependsOnClass;
use PHPUnit\Framework\Attributes\RunTestsInParallel;
use PHPUnit\Framework\TestCase;

#[RunTestsInParallel]
final class DependencyOnOwnClassTest extends TestCase
{
    public function testFirst(): void
    {
        $this->assertTrue(true);
    }

    public function testSecond(): void
    {
        $this->assertTrue(true);
    }

    #[DependsOnClass(self::class)]
    public function testThird(): void
    {
        $this->assertTrue(true);
    }

    public function testLast(): void
    {
        $this->assertTrue(true);
    }
}
