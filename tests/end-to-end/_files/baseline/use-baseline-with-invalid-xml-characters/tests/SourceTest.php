<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TestFixture\Baseline;

use PHPUnit\Framework\TestCase;

final class SourceTest extends TestCase
{
    public function testInvalidByte(): void
    {
        (new Source)->invalidByte();

        $this->assertTrue(true);
    }

    public function testControlCharacter(): void
    {
        (new Source)->controlCharacter();

        $this->assertTrue(true);
    }

    public function testWindowsLineEnding(): void
    {
        (new Source)->windowsLineEnding();

        $this->assertTrue(true);
    }
}
