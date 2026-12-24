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

/**
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This interface is not covered by the backward compatibility promise for PHPUnit
 *
 * @phpstan-type GarbageCollectorStatusValues array{running: bool, protected: bool, full: bool, runs: int, collected: int, threshold: int, buffer_size: int, roots: int, application_time: float, collector_time: float, destructor_time: float, free_time: float}
 */
interface GarbageCollectorStatusProvider
{
    /**
     * @return GarbageCollectorStatusValues the values as returned by gc_status()
     */
    public function status(): array;
}
