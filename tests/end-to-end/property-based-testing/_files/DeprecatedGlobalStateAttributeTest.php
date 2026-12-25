<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TestFixture\PropertyBasedTesting;

use PHPUnit\Framework\Attributes\BackupGlobals;
use PHPUnit\Framework\Attributes\Property;
use PHPUnit\Framework\TestCase;

final class DeprecatedGlobalStateAttributeTest extends TestCase
{
    #[Property(10)]
    #[BackupGlobals(true)]
    public function testHolds(int $value): void
    {
        $this->assertSame($value, $value);
    }

    #[Property(10)]
    #[BackupGlobals(true)]
    public function testIsFalsified(int $value): void
    {
        $this->assertNotSame($value, $value);
    }
}
