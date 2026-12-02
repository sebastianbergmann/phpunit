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

use const PHP_BINARY;
use function escapeshellarg;
use function exec;
use PHPUnit\Framework\TestCase;

final class TestThatWaitsForProcessTest extends TestCase
{
    public function testOne(): void
    {
        exec(escapeshellarg(PHP_BINARY) . ' -r "sleep(10);"');

        $this->assertTrue(true);
    }

    public function testTwo(): void
    {
        $this->assertTrue(true);
    }
}
