<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TestFixture\TestImpactData\DataSetNameNotValidUtf8;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Covered::class)]
final class CoveredTest extends TestCase
{
    /**
     * @return array<string, array{int, int, int}>
     */
    public static function provider(): array
    {
        return [
            "not valid UTF-8: \x80" => [3, 1, 2],
        ];
    }

    #[DataProvider('provider')]
    public function testAddsWithDataProvider(int $expected, int $a, int $b): void
    {
        $this->assertSame($expected, (new Covered)->add($a, $b));
    }

    public function testAdds(): void
    {
        $this->assertSame(3, (new Covered)->add(1, 2));
    }
}
