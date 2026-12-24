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

/**
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 *
 * @phpstan-import-type GarbageCollectorStatusValues from GarbageCollectorStatusProvider
 */
final readonly class SystemGarbageCollectorStatusProvider implements GarbageCollectorStatusProvider
{
    /**
     * @return GarbageCollectorStatusValues the values as returned by gc_status()
     */
    public function status(): array
    {
        return gc_status();
    }
}
