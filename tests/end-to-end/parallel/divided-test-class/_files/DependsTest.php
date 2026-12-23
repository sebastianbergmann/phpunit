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

use PHPUnit\Framework\Attributes\Depends;
use PHPUnit\Framework\Attributes\RunTestsInParallel;
use PHPUnit\Framework\TestCase;

#[RunTestsInParallel]
final class DependsTest extends TestCase
{
    public function testFirst(): void
    {
        $this->assertTrue(true);
    }

    public function testProducer(): string
    {
        $this->assertTrue(true);

        return 'value';
    }

    #[Depends('testProducer')]
    public function testConsumer(string $value): void
    {
        $this->assertSame('value', $value);
    }

    public function testLast(): void
    {
        $this->assertTrue(true);
    }
}
