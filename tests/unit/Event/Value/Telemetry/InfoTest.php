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

use function gc_status;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Small;
use PHPUnit\Framework\TestCase;

#[CoversClass(Info::class)]
#[Small]
#[Group('event-system')]
#[Group('event-system/value-objects')]
final class InfoTest extends TestCase
{
    public function testHasTime(): void
    {
        $this->assertEquals(HRTime::fromSecondsAndNanoseconds(7, 100), $this->info()->time());
    }

    public function testHasMemoryUsage(): void
    {
        $this->assertSame(3000, $this->info()->memoryUsage()->bytes());
    }

    public function testHasPeakMemoryUsage(): void
    {
        $this->assertSame(6000, $this->info()->peakMemoryUsage()->bytes());
    }

    public function testHasDurationSinceStart(): void
    {
        $this->assertEquals(
            Duration::fromSecondsAndNanoseconds(4, 999999900),
            $this->info()->durationSinceStart(),
        );
    }

    public function testHasDurationSincePrevious(): void
    {
        $this->assertEquals(
            Duration::fromSecondsAndNanoseconds(0, 500000100),
            $this->info()->durationSincePrevious(),
        );
    }

    public function testDurationsAreZeroWhenTimeWentBackwards(): void
    {
        $info = $this->infoWithStartAndPreviousSnapshotAfterCurrentSnapshot();

        $this->assertEquals(Duration::fromSecondsAndNanoseconds(0, 0), $info->durationSinceStart());
        $this->assertEquals(Duration::fromSecondsAndNanoseconds(0, 0), $info->durationSincePrevious());
    }

    public function testHasMemoryUsageSinceStart(): void
    {
        $this->assertSame(2000, $this->info()->memoryUsageSinceStart()->bytes());
    }

    public function testMemoryUsageSincePreviousIsNegativeWhenMemoryWasFreed(): void
    {
        $this->assertSame(-1500, $this->info()->memoryUsageSincePrevious()->bytes());
    }

    public function testHasProcessId(): void
    {
        $this->assertSame(12345, $this->info()->processId());
    }

    public function testHasGarbageCollectorStatus(): void
    {
        $this->assertSame(gc_status()['threshold'], $this->info()->garbageCollectorStatus()->threshold());
    }

    public function testHasUserCpuTime(): void
    {
        $this->assertEquals(CpuTime::fromSecondsAndNanoseconds(4, 200000000), $this->info()->userCpuTime());
    }

    public function testHasSystemCpuTime(): void
    {
        $this->assertEquals(CpuTime::fromSecondsAndNanoseconds(1, 900000000), $this->info()->systemCpuTime());
    }

    public function testHasTotalCpuTime(): void
    {
        $this->assertEquals(CpuTime::fromSecondsAndNanoseconds(6, 100000000), $this->info()->totalCpuTime());
    }

    public function testHasUserCpuTimeSinceStart(): void
    {
        $this->assertEquals(
            CpuTime::fromSecondsAndNanoseconds(2, 700000000),
            $this->info()->userCpuTimeSinceStart(),
        );
    }

    public function testHasSystemCpuTimeSinceStart(): void
    {
        $this->assertEquals(
            CpuTime::fromSecondsAndNanoseconds(1, 200000000),
            $this->info()->systemCpuTimeSinceStart(),
        );
    }

    public function testHasTotalCpuTimeSinceStart(): void
    {
        $this->assertEquals(
            CpuTime::fromSecondsAndNanoseconds(3, 900000000),
            $this->info()->totalCpuTimeSinceStart(),
        );
    }

    public function testHasUserCpuTimeSincePrevious(): void
    {
        $this->assertEquals(
            CpuTime::fromSecondsAndNanoseconds(0, 100000),
            $this->info()->userCpuTimeSincePrevious(),
        );
    }

    public function testHasSystemCpuTimeSincePrevious(): void
    {
        $this->assertEquals(
            CpuTime::fromSecondsAndNanoseconds(0, 20000),
            $this->info()->systemCpuTimeSincePrevious(),
        );
    }

    public function testHasTotalCpuTimeSincePrevious(): void
    {
        $this->assertEquals(
            CpuTime::fromSecondsAndNanoseconds(0, 120000),
            $this->info()->totalCpuTimeSincePrevious(),
        );
    }

    public function testCpuTimesAreZeroWhenCpuTimeWentBackwards(): void
    {
        $info = $this->infoWithStartAndPreviousSnapshotAfterCurrentSnapshot();
        $zero = CpuTime::fromSecondsAndNanoseconds(0, 0);

        $this->assertEquals($zero, $info->userCpuTimeSinceStart());
        $this->assertEquals($zero, $info->systemCpuTimeSinceStart());
        $this->assertEquals($zero, $info->totalCpuTimeSinceStart());
        $this->assertEquals($zero, $info->userCpuTimeSincePrevious());
        $this->assertEquals($zero, $info->systemCpuTimeSincePrevious());
        $this->assertEquals($zero, $info->totalCpuTimeSincePrevious());
    }

    public function testCanBeFormattedAsString(): void
    {
        $this->assertSame(
            '[00:00:04.999999900 / 00:00:00.500000100] [6000 bytes]',
            $this->info()->asString(),
        );
    }

    private function info(): Info
    {
        return new Info(
            new Snapshot(7000000100, 3000, 6000, gc_status(), 4200000, 1900000),
            new Snapshot(2000000200, 1000, 2000, gc_status(), 1500000, 700000),
            new Snapshot(6500000000, 4500, 5000, gc_status(), 4199900, 1899980),
            12345,
        );
    }

    private function infoWithStartAndPreviousSnapshotAfterCurrentSnapshot(): Info
    {
        $later = new Snapshot(3000000000, 2000, 2000, gc_status(), 3000000, 3000000);

        return new Info(
            new Snapshot(2000000000, 1000, 1000, gc_status(), 2000000, 2000000),
            $later,
            $later,
            12345,
        );
    }
}
