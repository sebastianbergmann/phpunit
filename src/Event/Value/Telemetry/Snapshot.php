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

use function intdiv;

/**
 * The values of a snapshot are stored the way the system reports them, and
 * the value objects that represent them are created on demand: a snapshot is
 * taken for each event, but most of the values are never read.
 *
 * @immutable
 *
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 *
 * @phpstan-import-type GarbageCollectorStatusValues from GarbageCollectorStatusProvider
 */
final readonly class Snapshot
{
    /**
     * @var non-negative-int
     */
    private int $timeInNanoseconds;
    private int $memoryUsageInBytes;
    private int $peakMemoryUsageInBytes;

    /**
     * @var GarbageCollectorStatusValues
     */
    private array $garbageCollectorStatus;

    /**
     * @var non-negative-int
     */
    private int $userCpuTimeInMicroseconds;

    /**
     * @var non-negative-int
     */
    private int $systemCpuTimeInMicroseconds;

    /**
     * @param non-negative-int             $timeInNanoseconds
     * @param GarbageCollectorStatusValues $garbageCollectorStatus
     * @param non-negative-int             $userCpuTimeInMicroseconds
     * @param non-negative-int             $systemCpuTimeInMicroseconds
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public function __construct(int $timeInNanoseconds, int $memoryUsageInBytes, int $peakMemoryUsageInBytes, array $garbageCollectorStatus, int $userCpuTimeInMicroseconds, int $systemCpuTimeInMicroseconds)
    {
        $this->timeInNanoseconds           = $timeInNanoseconds;
        $this->memoryUsageInBytes          = $memoryUsageInBytes;
        $this->peakMemoryUsageInBytes      = $peakMemoryUsageInBytes;
        $this->garbageCollectorStatus      = $garbageCollectorStatus;
        $this->userCpuTimeInMicroseconds   = $userCpuTimeInMicroseconds;
        $this->systemCpuTimeInMicroseconds = $systemCpuTimeInMicroseconds;
    }

    public function time(): HRTime
    {
        return HRTime::fromSecondsAndNanoseconds(
            intdiv($this->timeInNanoseconds, 1000000000),
            $this->timeInNanoseconds % 1000000000,
        );
    }

    public function memoryUsage(): MemoryUsage
    {
        return MemoryUsage::fromBytes($this->memoryUsageInBytes);
    }

    public function peakMemoryUsage(): MemoryUsage
    {
        return MemoryUsage::fromBytes($this->peakMemoryUsageInBytes);
    }

    public function garbageCollectorStatus(): GarbageCollectorStatus
    {
        return new GarbageCollectorStatus(
            $this->garbageCollectorStatus['runs'],
            $this->garbageCollectorStatus['collected'],
            $this->garbageCollectorStatus['threshold'],
            $this->garbageCollectorStatus['roots'],
            $this->garbageCollectorStatus['application_time'],
            $this->garbageCollectorStatus['collector_time'],
            $this->garbageCollectorStatus['destructor_time'],
            $this->garbageCollectorStatus['free_time'],
            $this->garbageCollectorStatus['running'],
            $this->garbageCollectorStatus['protected'],
            $this->garbageCollectorStatus['full'],
            $this->garbageCollectorStatus['buffer_size'],
        );
    }

    public function userCpuTime(): CpuTime
    {
        return $this->cpuTime($this->userCpuTimeInMicroseconds);
    }

    public function systemCpuTime(): CpuTime
    {
        return $this->cpuTime($this->systemCpuTimeInMicroseconds);
    }

    public function totalCpuTime(): CpuTime
    {
        return $this->cpuTime($this->userCpuTimeInMicroseconds + $this->systemCpuTimeInMicroseconds);
    }

    /**
     * @param non-negative-int $microseconds
     */
    private function cpuTime(int $microseconds): CpuTime
    {
        return CpuTime::fromSecondsAndNanoseconds(
            intdiv($microseconds, 1000000),
            ($microseconds % 1000000) * 1000,
        );
    }
}
