<?php

declare(strict_types=1);

/*
 * This file is part of the humbug/php-scoper package.
 *
 * Copyright (c) 2017 Théo FIDRY <theo.fidry@gmail.com>,
 *                    Pádraic Brady <padraic.brady@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Humbug\PhpScoper\Logger;

use Psr\Log\AbstractLogger;
use Psr\Log\InvalidArgumentException;
use Psr\Log\LogLevel;
use Stringable;
use Symfony\Component\Console\Output\OutputInterface;
use function get_debug_type;
use function is_string;
use function sprintf;

/**
 * Keeps the messages the given verbosity shows, in the order they were logged,
 * so that they can be printed later.
 *
 * @private
 */
final class MessageCollector extends AbstractLogger
{
    private const VERBOSITY_BY_LEVEL = [
        LogLevel::EMERGENCY => OutputInterface::VERBOSITY_NORMAL,
        LogLevel::ALERT => OutputInterface::VERBOSITY_NORMAL,
        LogLevel::CRITICAL => OutputInterface::VERBOSITY_NORMAL,
        LogLevel::ERROR => OutputInterface::VERBOSITY_NORMAL,
        LogLevel::WARNING => OutputInterface::VERBOSITY_NORMAL,
        LogLevel::NOTICE => OutputInterface::VERBOSITY_VERBOSE,
        LogLevel::INFO => OutputInterface::VERBOSITY_VERY_VERBOSE,
        LogLevel::DEBUG => OutputInterface::VERBOSITY_DEBUG,
    ];

    /**
     * @var list<array{string, string}>
     */
    private array $messages = [];

    /**
     * @param OutputInterface::VERBOSITY_* $verbosity
     */
    public function __construct(private readonly int $verbosity)
    {
    }

    public function log($level, string|Stringable $message, array $context = []): void
    {
        if (!is_string($level) || !isset(self::VERBOSITY_BY_LEVEL[$level])) {
            throw new InvalidArgumentException(
                sprintf(
                    'The log level "%s" does not exist.',
                    is_string($level) ? $level : get_debug_type($level),
                ),
            );
        }

        if ($this->verbosity >= self::VERBOSITY_BY_LEVEL[$level]) {
            $this->messages[] = [$level, (string) $message];
        }
    }

    /**
     * @return list<array{string, string}> The level and the message of each kept message.
     */
    public function getMessages(): array
    {
        return $this->messages;
    }
}
