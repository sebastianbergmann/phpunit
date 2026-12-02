<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TestFixture\Logging\Json;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SameOutcomeForDataSetsTest extends TestCase
{
    /**
     * @return array<int|string, array{0: int}>
     */
    public static function provider(): array
    {
        return [
            [1],
            'two' => [2],
        ];
    }

    #[DataProvider('provider')]
    public function testFailsInTheSameWayForEachDataSet(int $value): void
    {
        $this->assertSame('expected', 'actual');
    }

    #[DataProvider('provider')]
    public function testFailsInAnotherWayForEachDataSet(int $value): void
    {
        $this->assertSame(0, $value);
    }

    #[DataProvider('provider')]
    public function testIsSkippedInTheSameWayForEachDataSet(int $value): void
    {
        $this->markTestSkipped('message');
    }
}
