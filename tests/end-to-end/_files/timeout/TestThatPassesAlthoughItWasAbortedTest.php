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
use PHPUnit\Framework\TestCase;
use Throwable;

final class TestThatPassesAlthoughItWasAbortedTest extends TestCase
{
    public function testOne(): void
    {
        try {
            sleep(5);
        } catch (Throwable) {
        }

        $this->assertTrue(true);
    }

    public function testTwo(): void
    {
        $this->assertTrue(true);
    }
}
