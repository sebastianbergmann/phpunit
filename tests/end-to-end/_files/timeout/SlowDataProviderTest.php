<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TestFixture\Timeout;

use function sleep;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SlowDataProviderTest extends TestCase
{
    /**
     * @return list<array{0: true}>
     */
    public static function provider(): array
    {
        sleep(2);

        return [[true]];
    }

    #[DataProvider('provider')]
    public function testOne(bool $value): void
    {
        $this->assertTrue($value);
    }

    public function testTwo(): void
    {
        $this->assertTrue(true);
    }
}
