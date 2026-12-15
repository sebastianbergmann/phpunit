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
use PHPUnit\TestFixture\ParallelExclusivity\Attribute\ExclusiveClassTest;
use PHPUnit\TestFixture\ParallelExclusivity\Attribute\InheritedTest;
use PHPUnit\TestFixture\ParallelExclusivity\Attribute\MethodTest;
use PHPUnit\TestFixture\ParallelWorker\WorkerFirstTest;

#[CoversClass(Exclusivity::class)]
#[Small]
final class ExclusivityTest extends TestCase
{
    public function testIsNotRequestedForTestWithoutAttribute(): void
    {
        $this->assertFalse(new Exclusivity()->isRequestedFor(new WorkerFirstTest('testStartsTheProcessLocalCounter')));
    }

    public function testIsRequestedForTestOfTestClassWithAttribute(): void
    {
        $exclusivity = new Exclusivity;

        $this->assertTrue($exclusivity->isRequestedFor(new ExclusiveClassTest('testOne')));
        $this->assertTrue($exclusivity->isRequestedFor(new ExclusiveClassTest('testOne')));
    }

    public function testIsRequestedForTestOfTestClassWhoseParentClassHasAttribute(): void
    {
        $this->assertTrue(new Exclusivity()->isRequestedFor(new InheritedTest('testOne')));
    }

    public function testIsRequestedForTestMethodWithAttribute(): void
    {
        $exclusivity = new Exclusivity;

        $this->assertFalse($exclusivity->isRequestedFor(new MethodTest('testOne')));
        $this->assertTrue($exclusivity->isRequestedFor(new MethodTest('testTwo')));
    }
}
