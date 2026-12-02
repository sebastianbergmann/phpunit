<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TestFixture\PrematureEnd;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ExitInDataProviderTest extends TestCase
{
    /**
     * @return array<int, array{0: int}>
     */
    public static function provider(): array
    {
        exit(0);
    }

    #[DataProvider('provider')]
    public function testOne(int $value): void
    {
        $this->assertSame(1, $value);
    }
}
