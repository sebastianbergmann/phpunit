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

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInParallel;
use PHPUnit\Framework\TestCase;

#[RunTestsInParallel]
final class DividedTest extends TestCase
{
    /**
     * @return array<string, array{int}>
     */
    public static function provider(): array
    {
        return [
            'one'   => [1],
            'two'   => [2],
            'three' => [3],
            'four'  => [4],
        ];
    }

    public function testFirst(): void
    {
        $this->assertTrue(true);
    }

    #[DataProvider('provider')]
    public function testProvided(int $value): void
    {
        $this->assertNotSame(3, $value);
    }

    public function testLast(): void
    {
        $this->markTestSkipped('message');
    }
}
