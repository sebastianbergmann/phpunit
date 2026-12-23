<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\Runner\Parallel;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Small;
use PHPUnit\Framework\TestCase;
use PHPUnit\TestFixture\ParallelDivisibility\DividedTest;
use PHPUnit\TestFixture\ParallelDivisibility\InheritedTest;
use PHPUnit\TestFixture\ParallelWorker\WorkerFirstTest;

#[CoversClass(Divisibility::class)]
#[Small]
final class DivisibilityTest extends TestCase
{
    public function testIsNotRequestedForTestClassWithoutAttribute(): void
    {
        $divisibility = new Divisibility;

        $this->assertFalse($divisibility->isRequestedFor(WorkerFirstTest::class));
        $this->assertFalse($divisibility->isRequestedFor(WorkerFirstTest::class));
    }

    public function testIsRequestedForTestClassWithAttribute(): void
    {
        $divisibility = new Divisibility;

        $this->assertTrue($divisibility->isRequestedFor(DividedTest::class));
        $this->assertTrue($divisibility->isRequestedFor(DividedTest::class));
    }

    public function testIsRequestedForTestClassWhoseParentClassHasAttribute(): void
    {
        $this->assertTrue(new Divisibility()->isRequestedFor(InheritedTest::class));
    }
}
