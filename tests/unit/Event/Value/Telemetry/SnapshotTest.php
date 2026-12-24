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

#[CoversClass(Snapshot::class)]
#[Small]
#[Group('event-system')]
#[Group('event-system/value-objects')]
final class SnapshotTest extends TestCase
{
    public function testHasTime(): void
    {
        $this->assertEquals(HRTime::fromSecondsAndNanoseconds(123, 456), $this->snapshot()->time());
    }

    public function testHasMemoryUsage(): void
    {
        $this->assertEquals(MemoryUsage::fromBytes(2000), $this->snapshot()->memoryUsage());
    }

    public function testHasPeakMemoryUsage(): void
    {
        $this->assertEquals(MemoryUsage::fromBytes(3000), $this->snapshot()->peakMemoryUsage());
    }

    public function testHasGarbageCollectorStatus(): void
    {
        $this->assertEquals(
            new GarbageCollectorStatus(1, 2, 3, 4, 0.5, 0.6, 0.7, 0.8, true, false, true, 9),
            $this->snapshot()->garbageCollectorStatus(),
        );
    }

    public function testHasUserCpuTime(): void
    {
        $this->assertEquals(CpuTime::fromSecondsAndNanoseconds(1, 700000000), $this->snapshot()->userCpuTime());
    }

    public function testHasSystemCpuTime(): void
    {
        $this->assertEquals(CpuTime::fromSecondsAndNanoseconds(2, 300001000), $this->snapshot()->systemCpuTime());
    }

    public function testTotalCpuTimeIsSumOfUserCpuTimeAndSystemCpuTime(): void
    {
        $snapshot = $this->snapshot();

        $this->assertEquals(CpuTime::fromSecondsAndNanoseconds(4, 1000), $snapshot->totalCpuTime());
        $this->assertEquals($snapshot->userCpuTime()->add($snapshot->systemCpuTime()), $snapshot->totalCpuTime());
    }

    private function snapshot(): Snapshot
    {
        return new Snapshot(
            123000000456,
            2000,
            3000,
            [
                'running'          => true,
                'protected'        => false,
                'full'             => true,
                'runs'             => 1,
                'collected'        => 2,
                'threshold'        => 3,
                'buffer_size'      => 9,
                'roots'            => 4,
                'application_time' => 0.5,
                'collector_time'   => 0.6,
                'destructor_time'  => 0.7,
                'free_time'        => 0.8,
            ],
            1700000,
            2300001,
        );
    }
}
