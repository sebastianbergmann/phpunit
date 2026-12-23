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

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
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
            'a' => [1],
            'b' => [2],
            'c' => [3],
            'd' => [4],
        ];
    }

    public function testFirst(): void
    {
        $this->assertTrue(true);
    }

    #[DataProvider('provider')]
    #[Group('provided')]
    public function testProvided(int $value): void
    {
        $this->assertGreaterThan(0, $value);
    }

    public function testLast(): void
    {
        $this->assertTrue(true);
    }
}
