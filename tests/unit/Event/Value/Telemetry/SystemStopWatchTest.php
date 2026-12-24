<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\Event\Telemetry;

use function hrtime;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Small;
use PHPUnit\Framework\TestCase;

#[CoversClass(SystemStopWatch::class)]
#[Small]
#[Group('event-system')]
#[Group('event-system/value-objects')]
final class SystemStopWatchTest extends TestCase
{
    public function testReturnsCurrentTimeInNanoseconds(): void
    {
        $before  = hrtime(true);
        $current = new SystemStopWatch()->current();
        $after   = hrtime(true);

        $this->assertGreaterThanOrEqual($before, $current);
        $this->assertLessThanOrEqual($after, $current);
    }
}
