<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TestFixture\TestRunHistory;

use function hrtime;
use function usleep;
use PHPUnit\Framework\TestCase;

final class TestClassHookMethodsTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        self::waitForAtLeast20Milliseconds();
    }

    public static function tearDownAfterClass(): void
    {
        self::waitForAtLeast20Milliseconds();
    }

    protected function setUp(): void
    {
        self::waitForAtLeast20Milliseconds();
    }

    public function testOne(): void
    {
        $this->assertTrue(true);
    }

    /**
     * usleep() can return too early on Windows, where the timer it uses
     * expires with the granularity of the system clock.
     */
    private static function waitForAtLeast20Milliseconds(): void
    {
        $end = hrtime(true) + 20_000_000;

        while (hrtime(true) < $end) {
            usleep(1000);
        }
    }
}
