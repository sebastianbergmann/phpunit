<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TestFixture\DataProvider;

use Generator;
use PHPUnit\Framework\Attributes\DataProviderClosure;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ClosureGeneratorThrowsExceptionTest extends TestCase
{
    #[DataProviderClosure(static function (): Generator
    {
        yield [true];

        throw new RuntimeException('generator failed');
    })]
    public function testOne(bool $value): void
    {
        $this->assertTrue($value);
    }

    public function testTwo(): void
    {
        $this->assertTrue(true);
    }
}
