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

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Small;
use PHPUnit\Framework\TestCase;

#[CoversClass(System::class)]
#[Small]
#[Group('event-system')]
#[Group('event-system/value-objects')]
final class SystemTest extends TestCase
{
    public function testSnapshotReturnsSnapshot(): void
    {
        $clock = new readonly class implements StopWatch
        {
            public function current(): int
            {
                return 123000000456;
            }
        };

        $memoryMeter = new readonly class implements MemoryMeter
        {
            public function memoryUsage(): int
            {
                return 2000;
            }

            public function peakMemoryUsage(): int
            {
                return 3000;
            }
        };

        $garbageCollectorStatusProvider = new readonly class implements GarbageCollectorStatusProvider
        {
            public function status(): array
            {
                return [
                    'running'          => true,
                    'protected'        => false,
                    'full'             => true,
                    'runs'             => 1,
                    'collected'        => 2,
                    'threshold'        => 3,
                    'buffer_size'      => 4,
                    'roots'            => 5,
                    'application_time' => 0.6,
                    'collector_time'   => 0.7,
                    'destructor_time'  => 0.8,
                    'free_time'        => 0.9,
                ];
            }
        };

        $cpuTimeMeter = new readonly class implements CpuTimeMeter
        {
            public function cpuTime(): array
            {
                return ['user' => 1000200, 'system' => 2000300];
            }
        };

        $this->assertEquals(
            new Snapshot(123000000456, 2000, 3000, $garbageCollectorStatusProvider->status(), 1000200, 2000300),
            new System($clock, $memoryMeter, $garbageCollectorStatusProvider, $cpuTimeMeter)->snapshot(),
        );
    }
}
