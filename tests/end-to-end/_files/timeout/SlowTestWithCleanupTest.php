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
use function usleep;
use PHPUnit\Framework\TestCase;

final class SlowTestWithCleanupTest extends TestCase
{
    public static function tearDownAfterClass(): void
    {
        usleep(100000);
    }

    protected function tearDown(): void
    {
        usleep(100000);
    }

    public function testOne(): void
    {
        sleep(2);

        $this->assertTrue(true);
    }

    public function testTwo(): void
    {
        $this->assertTrue(true);
    }
}
