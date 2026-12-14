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

namespace Humbug\PhpScoper\Console;

use Fidry\Console\Application\Application as FidryApplication;
use Fidry\Console\IO;
use Humbug\PhpScoper\Logger\MessageCollector;
use Humbug\PhpScoper\Throwable\ParsingException;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use Stringable;
use Symfony\Component\Console\Helper\ProgressBar;
use Symfony\Component\Console\Output\NullOutput;
use Symfony\Component\Console\Output\OutputInterface;
use Webmozart\Assert\Assert;
use function array_column;
use function array_intersect;
use function array_map;
use function count;
use function in_array;
use function memory_get_peak_usage;
use function memory_get_usage;
use function microtime;
use function round;
use function sprintf;

/**
 * @private
 * @final
 * @codeCoverageIgnore
 */
class ScoperLogger extends AbstractLogger
{
    private const ERROR_LEVELS = [
        LogLevel::EMERGENCY,
        LogLevel::ALERT,
        LogLevel::CRITICAL,
        LogLevel::ERROR,
    ];

    private readonly float $startTime;
    private ProgressBar $progressBar;

    /**
     * @var list<string>
     */
    private array $messages = [];

    private int $failureCount = 0;

    private readonly MessageCollector $patcherMessages;

    public function __construct(
        private readonly FidryApplication $application,
        private readonly IO $io,
    ) {
        $this->startTime = microtime(true);
        $this->progressBar = new ProgressBar(new NullOutput());
        $this->patcherMessages = new MessageCollector($io->getVerbosity());
    }

    public function getPatcherLogger(): LoggerInterface
    {
        return $this->patcherMessages;
    }

    /**
     * @param string[] $paths
     */
    public function outputScopingStart(?string $prefix, array $paths): void
    {
        $this->io->writeln($this->application->getHelp());

        $newLine = 1;

        if ($this->io->getVerbosity() >= OutputInterface::VERBOSITY_DEBUG) {
            $this->io->section('Input');

            $this->io->writeln(
                sprintf(
                    'Prefix: %s',
                    $prefix,
                ),
            );

            $this->io->write('Paths:');

            if (0 === count($paths)) {
                $this->io->writeln(' Loaded from config');
            } else {
                $this->io->writeln('');
                $this->io->listing($paths);
            }

            $this->io->section('Processing');
            $newLine = 0;
        }

        $this->io->newLine($newLine);
    }

    /**
     * Output file count message if relevant.
     */
    public function outputFileCount(int $count): void
    {
        if (OutputInterface::VERBOSITY_NORMAL === $this->io->getVerbosity()) {
            $this->progressBar = $this->io->createProgressBar($count);
            $this->progressBar->start();
        } elseif ($this->io->getVerbosity() >= OutputInterface::VERBOSITY_VERBOSE) {
            $this->progressBar = new ProgressBar(new NullOutput());
        }
    }

    /**
     * Output scoping success message.
     */
    public function outputSuccess(string $path): void
    {
        if ($this->io->getVerbosity() >= OutputInterface::VERBOSITY_VERBOSE) {
            $this->io->writeln(
                sprintf(
                    ' * [<info>OK</info>] %s',
                    $path,
                ),
            );
        }

        $this->progressBar->advance();
    }

    public function log($level, string|Stringable $message, array $context = []): void
    {
        Assert::string($level);

        // Printed once the progress bar is complete, so it cannot overwrite them.
        $this->messages[] = LogLevel::WARNING === $level
            ? (string) $message
            : sprintf('[%s] %s', $level, $message);
    }

    public function outputWarnOfFailure(string $path, ParsingException $exception): void
    {
        if ($this->io->getVerbosity() >= OutputInterface::VERBOSITY_VERBOSE) {
            $this->io->writeln(
                sprintf(
                    ' * [<error>NO</error>] %s',
                    $path,
                ),
            );
        }

        if ($this->io->getVerbosity() >= OutputInterface::VERBOSITY_VERY_VERBOSE) {
            $this->io->writeln(
                sprintf(
                    "\t".'%s: %s',
                    $exception->getMessage(),
                    (string) $exception->getPrevious(),
                ),
            );
        }

        ++$this->failureCount;

        $this->warning(
            sprintf(
                'Could not scope the file "%s", it was copied unchanged: %s',
                $path,
                ($exception->getPrevious() ?? $exception)->getMessage(),
            ),
        );

        $this->progressBar->advance();
    }

    public function outputScopingEnd(): void
    {
        $this->finish(failed: false);
    }

    public function outputScopingEndWithFailure(): void
    {
        $this->finish(failed: true);
    }

    private function finish(bool $failed): void
    {
        $this->progressBar->finish();
        $this->io->newLine(2);

        if ([] !== $this->messages) {
            $this->io->warning(
                1 === count($this->messages)
                    ? 'Scoping produced 1 warning:'
                    : sprintf(
                        'Scoping produced %d warnings:',
                        count($this->messages),
                    ),
            );
            $this->io->listing($this->messages);
        }

        $this->outputPatcherMessages();

        if (!$failed) {
            $this->outputSummary($this->progressBar->getMaxSteps());
        }

        if (
            $this->failureCount > 0
            && $this->io->getVerbosity() < OutputInterface::VERBOSITY_VERY_VERBOSE
        ) {
            $this->io->comment('Increase the verbosity with -vv to see more details about the files that could not be scoped.');
        }

        if ($this->io->getVerbosity() >= OutputInterface::VERBOSITY_NORMAL) {
            $this->io->comment(
                sprintf(
                    '<info>Memory usage: %.2fMB (peak: %.2fMB), time: %.2fs</info>',
                    round(memory_get_usage() / 1024 / 1024, 2),
                    round(memory_get_peak_usage() / 1024 / 1024, 2),
                    round(microtime(true) - $this->startTime, 2),
                ),
            );
        }
    }

    private function outputPatcherMessages(): void
    {
        $messages = $this->patcherMessages->getMessages();

        if ([] === $messages) {
            return;
        }

        $levels = array_column($messages, 0);
        $heading = sprintf(
            'Patchers produced %d %s:',
            count($messages),
            1 === count($messages) ? 'message' : 'messages',
        );

        if ([] !== array_intersect($levels, self::ERROR_LEVELS)) {
            $this->io->error($heading);
        } elseif (in_array(LogLevel::WARNING, $levels, true)) {
            $this->io->warning($heading);
        } else {
            $this->io->note($heading);
        }

        $this->io->listing(
            array_map(
                static fn (array $levelAndMessage) => sprintf('[%s] %s', ...$levelAndMessage),
                $messages,
            ),
        );
    }

    private function outputSummary(int $fileCount): void
    {
        if (0 === $this->failureCount) {
            $this->io->success(
                sprintf(
                    'Successfully prefixed %d files.',
                    $fileCount,
                ),
            );

            return;
        }

        $this->io->warning(
            sprintf(
                'Prefixed %d of %d files. %s',
                $fileCount - $this->failureCount,
                $fileCount,
                1 === $this->failureCount
                    ? '1 file could not be scoped and was copied unchanged.'
                    : sprintf(
                        '%d files could not be scoped and were copied unchanged.',
                        $this->failureCount,
                    ),
            ),
        );
    }
}
