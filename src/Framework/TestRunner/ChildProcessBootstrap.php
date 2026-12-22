<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\Framework\TestRunner;

use function getmypid;
use function register_shutdown_function;
use function sys_get_temp_dir;
use function tempnam;
use function unlink;
use function var_export;
use PHPUnit\Framework\ProcessIsolationException;
use PHPUnit\Runner\CodeCoverage;
use PHPUnit\TextUI\Configuration\Registry as ConfigurationRegistry;
use PHPUnit\TextUI\Configuration\SourceMapper;

/**
 * Provides what the templates for the code that is run in a child process need
 * to load the configuration of the test runner in it.
 *
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 */
final class ChildProcessBootstrap
{
    private static ?string $configurationFile = null;
    private static ?string $sourceMapFile     = null;

    public static function sourceMapFile(): string
    {
        if (self::$sourceMapFile !== null) {
            return self::$sourceMapFile;
        }

        if (!ConfigurationRegistry::get()->source()->notEmpty()) {
            self::$sourceMapFile = '';

            return self::$sourceMapFile;
        }

        // the child process only needs the source map for the identification of
        // issue triggers and for the code coverage filter
        if (!ConfigurationRegistry::get()->source()->identifyIssueTrigger() &&
            !CodeCoverage::instance()->isActive()) {
            self::$sourceMapFile = '';

            return self::$sourceMapFile;
        }

        $path = self::createTemporaryFile();

        if ($path === false) {
            // @codeCoverageIgnoreStart
            self::$sourceMapFile = '';

            return self::$sourceMapFile;
            // @codeCoverageIgnoreEnd
        }

        if (!SourceMapper::saveTo($path, ConfigurationRegistry::get()->source())) {
            // @codeCoverageIgnoreStart
            self::$sourceMapFile = '';

            return self::$sourceMapFile;
            // @codeCoverageIgnoreEnd
        }

        self::$sourceMapFile = $path;

        return self::$sourceMapFile;
    }

    /**
     * @throws ProcessIsolationException
     */
    public static function configurationFile(): string
    {
        if (self::$configurationFile !== null) {
            return self::$configurationFile;
        }

        $path = self::createTemporaryFile();

        if ($path === false) {
            // @codeCoverageIgnoreStart
            throw new ProcessIsolationException;
            // @codeCoverageIgnoreEnd
        }

        if (!ConfigurationRegistry::saveTo($path)) {
            // @codeCoverageIgnoreStart
            throw new ProcessIsolationException;
            // @codeCoverageIgnoreEnd
        }

        self::$configurationFile = $path;

        return self::$configurationFile;
    }

    /**
     * The given value as the contents of a single-quoted string literal of
     * a template: the value is exported as a string literal of its own that
     * is concatenated with the empty strings that the quotes of the template
     * delimit.
     */
    public static function stringLiteralFragment(string $value): string
    {
        return "'." . var_export($value, true) . ".'";
    }

    /**
     * The configuration and the source map do not change while the test run is
     * in progress: each is written once and shared by all child processes, so
     * neither can be removed before the test run has ended.
     */
    private static function createTemporaryFile(): false|string
    {
        $path = tempnam(sys_get_temp_dir(), 'phpunit_');

        if ($path === false) {
            // @codeCoverageIgnoreStart
            return false;
            // @codeCoverageIgnoreEnd
        }

        $pid = getmypid();

        register_shutdown_function(
            static function () use ($path, $pid): void
            {
                // this runs during PHP's shutdown sequence, after code coverage
                // data has been collected
                // @codeCoverageIgnoreStart
                if (getmypid() !== $pid) {
                    // a process that was forked, for instance using pcntl_fork(),
                    // from the process that registered this shutdown function
                    // inherited it; only the process that created the temporary
                    // file may delete it
                    return;
                }

                @unlink($path);
                // @codeCoverageIgnoreEnd
            },
        );

        return $path;
    }
}
