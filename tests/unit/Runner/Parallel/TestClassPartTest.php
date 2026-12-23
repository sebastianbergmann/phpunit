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

use PHPUnit\Event\Code\TestCollection;
use PHPUnit\Event\TestSuite\TestSuiteWithName;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Small;
use PHPUnit\Framework\TestCase;

#[CoversClass(TestClassPart::class)]
#[Small]
final class TestClassPartTest extends TestCase
{
    public function testCanBeTheFirstPart(): void
    {
        $part = new TestClassPart([], [], true, false);

        $this->assertTrue($part->isFirst());
        $this->assertFalse($part->isLast());
    }

    public function testCanBeTheLastPart(): void
    {
        $part = new TestClassPart([], [], false, true);

        $this->assertFalse($part->isFirst());
        $this->assertTrue($part->isLast());
    }

    public function testKnowsTheTestSuitesThatCanHaveTestsInMoreThanOnePart(): void
    {
        $testSuite = new TestSuiteWithName('name', 0, TestCollection::fromArray([]));

        $part = new TestClassPart(['name' => $testSuite], [], true, false);

        $this->assertTrue($part->hasTestSuite('name'));
        $this->assertFalse($part->hasTestSuite('another name'));
        $this->assertSame($testSuite, $part->testSuite('name'));
    }

    public function testKnowsTheTestSuitesThatAreContinuedByTheNextPart(): void
    {
        $part = new TestClassPart([], ['name' => true], true, false);

        $this->assertTrue($part->isContinuedByNextPart('name'));
        $this->assertFalse($part->isContinuedByNextPart('another name'));
    }
}
