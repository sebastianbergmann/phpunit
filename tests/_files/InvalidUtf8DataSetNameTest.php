<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TestFixture;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class InvalidUtf8DataSetNameTest extends TestCase
{
    public static function provideInput(): array
    {
        return ["café & \x80" => ["\x80"]];
    }

    #[DataProvider('provideInput')]
    public function testInput(string $input): void
    {
        $this->assertSame("\x80", $input);
    }
}
