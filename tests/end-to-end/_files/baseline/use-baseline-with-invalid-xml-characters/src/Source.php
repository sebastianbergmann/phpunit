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

use const E_USER_WARNING;
use function trigger_error;

final class Source
{
    public function invalidByte(): void
    {
        trigger_error("invalid \x80 byte", E_USER_WARNING);
    }

    public function controlCharacter(): void
    {
        trigger_error("control \x1b character", E_USER_WARNING);
    }

    public function windowsLineEnding(): void
    {
        trigger_error("first line\r\nsecond line", E_USER_WARNING);
    }
}
