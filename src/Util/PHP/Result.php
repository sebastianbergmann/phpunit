<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\Util\PHP;

/**
 * @immutable
 *
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 */
final readonly class Result
{
    private string $stdout;
    private string $stderr;
    private ?int $exitCode;
    private ?int $signal;
    private bool $terminatedAtDeadline;

    public function __construct(string $stdout, string $stderr, ?int $exitCode, ?int $signal, bool $terminatedAtDeadline = false)
    {
        $this->stdout               = $stdout;
        $this->stderr               = $stderr;
        $this->exitCode             = $exitCode;
        $this->signal               = $signal;
        $this->terminatedAtDeadline = $terminatedAtDeadline;
    }

    public function stdout(): string
    {
        return $this->stdout;
    }

    public function stderr(): string
    {
        return $this->stderr;
    }

    /**
     * The exit code of the process, or null when the process was terminated
     * by a signal or when it is not known how the process ended.
     */
    public function exitCode(): ?int
    {
        return $this->exitCode;
    }

    /**
     * The signal that terminated the process, or null when the process was
     * not terminated by a signal.
     */
    public function signal(): ?int
    {
        return $this->signal;
    }

    /**
     * Whether the process was terminated because it was still running at the
     * deadline it was given.
     */
    public function wasTerminatedAtDeadline(): bool
    {
        return $this->terminatedAtDeadline;
    }
}
