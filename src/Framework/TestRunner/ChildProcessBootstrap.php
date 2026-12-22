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

use function assert;
use function defined;
use function get_include_path;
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
use SebastianBergmann\Template\Template;

/**
 * Assembles the code that boots PHPUnit in a child process, shared by every
 * kind of child process the test runner spawns: the per-test process of a test
 * that requires process isolation, and the persistent worker process of a
 * parallel run.
 *
 * The boot code comes in three fragments that the child process templates embed:
 * the head, which captures output, adjusts the include path, and loads the
 * autoloader; the fragment that loads the parent's configuration and source map;
 * and the configuration fragment, which applies the configuration and runs the
 * configured bootstrap scripts.
 *
 * The configuration and the source map are written to temporary files that the
 * child processes read; both are the same for every child of one test run, so
 * each is written once and shared by all of them.
 *
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 */
final class ChildProcessBootstrap
{
    private static ?string $configurationFile = null;
    private static ?string $sourceMapFile     = null;

    /**
     * The head of a child process template: rendered with the INI settings the
     * child is to apply — an empty string when there are none.
     */
    public static function headFragment(string $iniSettings): string
    {
        // the branches below that are excluded from code coverage are only
        // taken when PHPUnit is used from its PHAR distribution, whereas code
        // coverage is only collected when PHPUnit is used from a Composer
        // installation
        if (defined('PHPUNIT_COMPOSER_INSTALL')) {
            $composerAutoload = var_export(PHPUNIT_COMPOSER_INSTALL, true);
        } else {
            // @codeCoverageIgnoreStart
            $composerAutoload = '\'\'';
            // @codeCoverageIgnoreEnd
        }

        if (defined('__PHPUNIT_PHAR__')) {
            // @codeCoverageIgnoreStart
            $phar = var_export(__PHPUNIT_PHAR__, true);
            // @codeCoverageIgnoreEnd
        } else {
            $phar = '\'\'';
        }

        $includePath = var_export(get_include_path(), true);

        $template = new Template(__DIR__ . '/templates/child-process-head.tpl');

        $template->setVar(
            [
                'iniSettings'      => $iniSettings,
                'include_path'     => "'." . $includePath . ".'",
                'composerAutoload' => $composerAutoload,
                'phar'             => $phar,
            ],
        );

        return $template->render();
    }

    /**
     * Has to be embedded before the configuration fragment.
     *
     * @throws ProcessIsolationException
     */
    public static function loadConfigurationFragment(): string
    {
        $template = new Template(__DIR__ . '/templates/child-process-load-configuration.tpl');

        $template->setVar(
            [
                'serializedConfiguration' => self::stringLiteralFragment(self::configurationFile()),
                'sourceMapFile'           => self::stringLiteralFragment(self::sourceMapFile()),
            ],
        );

        return $template->render();
    }

    /**
     * The code that is given is run once the configuration has been applied
     * and before the bootstrap scripts are run.
     */
    public static function configurationFragment(string $beforeBootstrap = ''): string
    {
        $bootstrap = '';

        if (ConfigurationRegistry::get()->hasBootstrap()) {
            $bootstrap = ConfigurationRegistry::get()->bootstrap();
        }

        // The paths are pasted into single-quoted string literals of the
        // template; a single quote or a backslash in a path would otherwise
        // break the code of the child process.
        $template = new Template(__DIR__ . '/templates/child-process-configuration.tpl');

        $template->setVar(
            [
                'bootstrap'       => self::stringLiteralFragment($bootstrap),
                'beforeBootstrap' => $beforeBootstrap,
            ],
        );

        return $template->render();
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

    public static function sourceMapFile(): string
    {
        if (self::$sourceMapFile !== null) {
            return self::$sourceMapFile;
        }

        if (!ConfigurationRegistry::get()->source()->notEmpty()) {
            // @codeCoverageIgnoreStart
            self::$sourceMapFile = '';

            return self::$sourceMapFile;
            // @codeCoverageIgnoreEnd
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

        assert($path !== '');

        self::$sourceMapFile = $path;

        return self::$sourceMapFile;
    }

    /**
     * The configuration and the source map are written once per test run and
     * shared by all child processes, so they can only be removed when the test
     * run has ended.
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
