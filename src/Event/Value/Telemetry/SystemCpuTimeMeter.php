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

use function getrusage;
use function is_int;
use function sprintf;
use PHPUnit\Event\RuntimeException;

/**
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 */
final readonly class SystemCpuTimeMeter implements CpuTimeMeter
{
    /**
     * @throws RuntimeException
     *
     * @return array{user: non-negative-int, system: non-negative-int} the CPU times in microseconds
     */
    public function cpuTime(): array
    {
        $usage = getrusage();

        if ($usage === false) {
            // @codeCoverageIgnoreStart
            throw new RuntimeException('getrusage() failed.');
            // @codeCoverageIgnoreEnd
        }

        return [
            'user'   => $this->microseconds($usage, 'ru_utime.tv_sec', 'ru_utime.tv_usec'),
            'system' => $this->microseconds($usage, 'ru_stime.tv_sec', 'ru_stime.tv_usec'),
        ];
    }

    /**
     * @param array<mixed>                          $usage
     * @param 'ru_stime.tv_sec'|'ru_utime.tv_sec'   $secondsKey
     * @param 'ru_stime.tv_usec'|'ru_utime.tv_usec' $microsecondsKey
     *
     * @throws RuntimeException
     *
     * @return non-negative-int
     */
    private function microseconds(array $usage, string $secondsKey, string $microsecondsKey): int
    {
        if (!isset($usage[$secondsKey]) || !isset($usage[$microsecondsKey])) {
            // @codeCoverageIgnoreStart
            throw new RuntimeException(
                sprintf(
                    'getrusage() did not return the expected keys "%s" and "%s".',
                    $secondsKey,
                    $microsecondsKey,
                ),
            );
            // @codeCoverageIgnoreEnd
        }

        $seconds      = $usage[$secondsKey];
        $microseconds = $usage[$microsecondsKey];

        if (!is_int($seconds) || !is_int($microseconds) || $seconds < 0 || $microseconds < 0) {
            // @codeCoverageIgnoreStart
            throw new RuntimeException(
                sprintf(
                    'getrusage() did not return non-negative integers for "%s" and/or "%s".',
                    $secondsKey,
                    $microsecondsKey,
                ),
            );
            // @codeCoverageIgnoreEnd
        }

        return $seconds * 1000000 + $microseconds;
    }
}
