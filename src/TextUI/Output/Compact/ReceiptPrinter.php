<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TextUI\Output\Compact;

use const DIRECTORY_SEPARATOR;
use const PHP_EOL;
use function array_map;
use function implode;
use function preg_match;
use function sprintf;
use function str_replace;
use function str_starts_with;
use function strlen;
use function substr;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Runner\Receipt\Invocation;
use PHPUnit\Runner\Receipt\IssueCounts;
use PHPUnit\Runner\Receipt\Outcome;
use PHPUnit\TextUI\Output\Printer;

/**
 * Prints the receipt of the test run as the last record of the compact output.
 *
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 */
final readonly class ReceiptPrinter
{
    private Printer $printer;
    private Renderer $renderer;

    public function __construct(Printer $printer)
    {
        $this->printer  = $printer;
        $this->renderer = new Renderer($printer);
    }

    public function print(Invocation $invocation, Outcome $outcome): void
    {
        $this->printer->print(PHP_EOL . '--- RECEIPT' . PHP_EOL);

        $this->printLine('PHPUnit', $this->phpunit($invocation));
        $this->printLine('PHP', $invocation->phpVersion());
        $this->printLine('Arguments', implode(' ', array_map($this->argument(...), $invocation->arguments())));
        $this->printLine('Working directory', $invocation->workingDirectory());
        $this->printLine('Configuration', $this->configuration($invocation));
        $this->printLine('Bootstrap', implode(', ', $this->paths($invocation, $invocation->bootstrapScripts())));
        $this->printLine('Extensions', implode(', ', [...$invocation->extensionClasses(), ...$this->paths($invocation, $invocation->extensionPhars())]));
        $this->printLine('Started', $this->time($invocation->startTime()));
        $this->printLine('Ended', $this->time($outcome->endTime()) . ' (' . $this->status($outcome) . ')');
        $this->printLine('Duration', sprintf('%.3F seconds', $outcome->duration()));
        $this->printLine('Shell exit code', (string) $outcome->shellExitCode());
        $this->printLine('Tests', $this->tests($outcome));
        $this->printLine('Issues triggered by tests', $this->issues($outcome->issuesTriggeredByTests()));
        $this->printLine('Issues triggered by the test runner', $this->issues($outcome->issuesTriggeredByTestRunner()));
    }

    /**
     * A line that has no value is not printed: that the test run has no
     * bootstrap script, for instance, is what the absence of the line says.
     *
     * @param non-empty-string $label
     */
    private function printLine(string $label, string $value): void
    {
        if ($value === '') {
            return;
        }

        $this->renderer->printLabelledLine($label, $value);
    }

    private function phpunit(Invocation $invocation): string
    {
        if (!$invocation->hasPhar()) {
            return $invocation->phpunitVersion();
        }

        if (!$invocation->hasPharChecksum()) {
            return sprintf(
                '%s (PHAR: %s)',
                $invocation->phpunitVersion(),
                $this->path($invocation, $invocation->phar()),
            );
        }

        return sprintf(
            '%s (PHAR: %s, SHA-256: %s)',
            $invocation->phpunitVersion(),
            $this->path($invocation, $invocation->phar()),
            $invocation->pharChecksum(),
        );
    }

    /**
     * A test run that was stopped names the option that stopped it.
     */
    private function status(Outcome $outcome): string
    {
        if (!$outcome->hasStopCondition()) {
            return $outcome->status()->value;
        }

        return 'stopped by --stop-on-' . $outcome->stopCondition()->value;
    }

    private function configuration(Invocation $invocation): string
    {
        if (!$invocation->hasConfigurationFile()) {
            return '';
        }

        if (!$invocation->hasConfigurationFileChecksum()) {
            return $this->path($invocation, $invocation->configurationFile());
        }

        return sprintf(
            '%s (SHA-256: %s)',
            $this->path($invocation, $invocation->configurationFile()),
            $invocation->configurationFileChecksum(),
        );
    }

    /**
     * @param list<non-empty-string> $paths
     *
     * @return list<string>
     */
    private function paths(Invocation $invocation, array $paths): array
    {
        $result = [];

        foreach ($paths as $path) {
            $result[] = $this->path($invocation, $path);
        }

        return $result;
    }

    /**
     * A path inside the working directory is printed relative to it: the
     * working directory is a line of the record. Every other path is printed
     * as it is, which makes a file outside the working directory stand out.
     */
    private function path(Invocation $invocation, string $path): string
    {
        $workingDirectory = $invocation->workingDirectory();

        if ($workingDirectory === '' || !str_starts_with($path, $workingDirectory)) {
            return $path;
        }

        $relativePath = substr($path, strlen($workingDirectory));

        if (!$this->isDirectorySeparator(substr($workingDirectory, -1))) {
            // /path/to/project-two is not inside /path/to/project
            if (!$this->isDirectorySeparator(substr($relativePath, 0, 1))) {
                return $path;
            }

            $relativePath = substr($relativePath, 1);
        }

        if ($relativePath === '') {
            return $path;
        }

        return $relativePath;
    }

    private function isDirectorySeparator(string $character): bool
    {
        return $character === '/' || $character === DIRECTORY_SEPARATOR;
    }

    /**
     * An argument that is not made of characters that are safe in every shell
     * is quoted, so that it can be told where one argument ends and where the
     * next one begins.
     */
    private function argument(string $argument): string
    {
        if (preg_match('/^[A-Za-z0-9_.,:=\/\\\\@%+-]+$/', $argument) === 1) {
            return $argument;
        }

        return "'" . str_replace("'", "'\\''", $argument) . "'";
    }

    private function time(DateTimeImmutable $time): string
    {
        return $time->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:sP');
    }

    private function tests(Outcome $outcome): string
    {
        $counts = [
            sprintf('%d run', $outcome->numberOfTestsRun()),
            $this->count($outcome->numberOfAssertions(), 'assertion'),
        ];

        foreach ([
            'errored'    => $outcome->numberOfErroredTests(),
            'failed'     => $outcome->numberOfFailedTests(),
            'skipped'    => $outcome->numberOfSkippedTests(),
            'incomplete' => $outcome->numberOfIncompleteTests(),
            'risky'      => $outcome->numberOfRiskyTests(),
        ] as $label => $count) {
            if ($count > 0) {
                $counts[] = sprintf('%d %s', $count, $label);
            }
        }

        return implode(', ', $counts);
    }

    private function issues(IssueCounts $issueCounts): string
    {
        $counts = [];

        foreach ([
            'error'               => $issueCounts->errors(),
            'deprecation'         => $issueCounts->deprecations(),
            'notice'              => $issueCounts->notices(),
            'warning'             => $issueCounts->warnings(),
            'PHPUnit error'       => $issueCounts->phpunitErrors(),
            'PHPUnit deprecation' => $issueCounts->phpunitDeprecations(),
            'PHPUnit notice'      => $issueCounts->phpunitNotices(),
            'PHPUnit warning'     => $issueCounts->phpunitWarnings(),
        ] as $label => $count) {
            if ($count > 0) {
                $counts[] = $this->count($count, $label);
            }
        }

        return implode(', ', $counts);
    }

    /**
     * @param non-empty-string $singular
     */
    private function count(int $count, string $singular): string
    {
        if ($count === 1) {
            return '1 ' . $singular;
        }

        return sprintf('%d %ss', $count, $singular);
    }
}
