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

use function hrtime;
use function usleep;
use PHPUnit\Framework\TestCase;
use Throwable;

final class TestThatDoesNotLetItselfBeAbortedTest extends TestCase
{
    public function testOne(): void
    {
        $this->assertTrue(true);
    }

    public function testTwo(): void
    {
        $end = hrtime(true) + 10_000_000_000;

        // The loop that waits is inside of the try block: the exception that
        // aborts this test is thrown at any point in time, for instance while
        // the condition of the loop is evaluated.
        do {
            try {
                while (hrtime(true) < $end) {
                    usleep(1000);
                }
            } catch (Throwable) {
            }
        } while (hrtime(true) < $end);

        $this->assertTrue(true);
    }

    public function testThree(): void
    {
        $this->assertTrue(true);
    }
}
