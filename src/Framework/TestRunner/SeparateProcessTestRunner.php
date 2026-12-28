<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\Framework;

use function assert;
use function bin2hex;
use function defined;
use function get_include_path;
use function hrtime;
use function random_bytes;
use function serialize;
use function sprintf;
use function sys_get_temp_dir;
use function tempnam;
use function unlink;
use function var_export;
use PHPUnit\Event\Code\TestMethodBuilder;
use PHPUnit\Event\Code\ThrowableBuilder;
use PHPUnit\Event\Facade as EventFacade;
use PHPUnit\Event\NoPreviousThrowableException;
use PHPUnit\Runner\CodeCoverage;
use PHPUnit\TextUI\Configuration\Registry as ConfigurationRegistry;
use PHPUnit\TextUI\Configuration\SourceMapper;
use PHPUnit\Util\GlobalState;
use PHPUnit\Util\PHP\Job;
use PHPUnit\Util\PHP\JobRunnerRegistry;
use ReflectionClass;
use SebastianBergmann\Template\InvalidArgumentException;
use SebastianBergmann\Template\Template;
use Throwable;

/**
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 */
final class SeparateProcessTestRunner
{
    private static ?string $sourceMapFile = null;

    /**
     * @throws \PHPUnit\Runner\Exception
     * @throws \PHPUnit\Util\Exception
     * @throws Exception
     * @throws InvalidArgumentException
     * @throws NoPreviousThrowableException
     * @throws ProcessIsolationException
     */
    public function run(TestCase $test, bool $runEntireClass, bool $preserveGlobalState, bool $requiresXdebug): void
    {
        try {
            $serializedData = serialize($test->providedData());
        } catch (Throwable $t) {
            $this->testCouldNotBeRun(
                $test,
                sprintf(
                    'Test could not be run in child process because its data set could not be serialized: %s',
                    $t->getMessage(),
                ),
            );

            return;
        }

        try {
            $serializedDependencyInput = serialize($test->dependencyInput());
        } catch (Throwable $t) {
            $this->testCouldNotBeRun(
                $test,
                sprintf(
                    'Test could not be run in child process because a value returned by a test it depends on could not be serialized: %s',
                    $t->getMessage(),
                ),
            );

            return;
        }

        $class = new ReflectionClass($test);

        if ($runEntireClass) {
            $template = new Template(
                __DIR__ . '/templates/class.tpl',
            );
        } else {
            $template = new Template(
                __DIR__ . '/templates/method.tpl',
            );
        }

        $bootstrap     = '';
        $constants     = '';
        $globals       = '';
        $includedFiles = '';
        $iniSettings   = '';

        if (ConfigurationRegistry::get()->hasBootstrap()) {
            $bootstrap = ConfigurationRegistry::get()->bootstrap();
        }

        if ($preserveGlobalState) {
            $constants         = GlobalState::getConstantsAsString();
            $globalStateResult = GlobalState::exportGlobals();
            $globals           = $globalStateResult->globalsString();
            $includedFiles     = GlobalState::getIncludedFilesAsString();
            $iniSettings       = GlobalState::getIniSettingsAsString();

            foreach ($globalStateResult->skippedGlobals() as $skipped) {
                EventFacade::emitter()->testTriggeredPhpunitWarning(
                    $test->valueObjectForEvents(),
                    sprintf(
                        'Global variable %s was not preserved because it %s',
                        $skipped['name'],
                        $skipped['reason'],
                    ),
                );
            }
        }

        if (CodeCoverage::instance()->isActive()) {
            $coverage = 'true';
        } else {
            $coverage = 'false';
        }

        if (defined('PHPUNIT_COMPOSER_INSTALL')) {
            $composerAutoload = var_export(PHPUNIT_COMPOSER_INSTALL, true);
        } else {
            $composerAutoload = '\'\'';
        }

        if (defined('__PHPUNIT_PHAR__')) {
            $phar = var_export(__PHPUNIT_PHAR__, true);
        } else {
            $phar = '\'\'';
        }

        $data            = var_export($serializedData, true);
        $dataName        = var_export($test->dataName(), true);
        $dependencyInput = var_export($serializedDependencyInput, true);
        $includePath     = var_export(get_include_path(), true);
        // must do these fixes because TestCaseMethod.tpl has unserialize('{data}') in it, and we can't break BC
        // the lines above used to use addcslashes() rather than var_export(), which breaks null byte escape sequences
        $data                    = "'." . $data . ".'";
        $dataName                = "'.(" . $dataName . ").'";
        $dependencyInput         = "'." . $dependencyInput . ".'";
        $includePath             = "'." . $includePath . ".'";
        $offset                  = hrtime();
        $serializedConfiguration = $this->saveConfigurationForChildProcess();
        $processResultFile       = $this->pathForCachedSourceMap();
        $processResultNonce      = bin2hex(random_bytes(16));
        $sourceMapFile           = $this->sourceMapFileForChildProcess();

        $file = $class->getFileName();

        assert($file !== false);

        // The paths are pasted into single-quoted string literals of the
        // template; a single quote or a backslash in a path would otherwise
        // break the code of the child process.
        $var = [
            'bootstrap'                      => self::stringLiteralFragment($bootstrap),
            'composerAutoload'               => $composerAutoload,
            'phar'                           => $phar,
            'filename'                       => self::stringLiteralFragment($file),
            'className'                      => $class->getName(),
            'collectCodeCoverageInformation' => $coverage,
            'data'                           => $data,
            'dataName'                       => $dataName,
            'dependencyInput'                => $dependencyInput,
            'constants'                      => $constants,
            'globals'                        => $globals,
            'include_path'                   => $includePath,
            'included_files'                 => $includedFiles,
            'iniSettings'                    => $iniSettings,
            'name'                           => $test->name(),
            'offsetSeconds'                  => (string) $offset[0],
            'offsetNanoseconds'              => (string) $offset[1],
            'serializedConfiguration'        => self::stringLiteralFragment($serializedConfiguration),
            'processResultFile'              => self::stringLiteralFragment($processResultFile),
            'processResultNonce'             => $processResultNonce,
            'sourceMapFile'                  => self::stringLiteralFragment($sourceMapFile),
        ];

        if (!$runEntireClass) {
            $var['methodName'] = $test->name();
        }

        $template->setVar($var);

        $code = $template->render();

        assert($code !== '');

        JobRunnerRegistry::runTestJob(new Job($code, [], [], [], null, false, $requiresXdebug), $processResultFile, $test, $processResultNonce);

        @unlink($serializedConfiguration);
    }

    /**
     * @throws Exception
     * @throws NoPreviousThrowableException
     */
    private function testCouldNotBeRun(TestCase $test, string $message): void
    {
        EventFacade::emitter()->testErrored(
            TestMethodBuilder::fromTestCase($test),
            ThrowableBuilder::from(new AssertionFailedError($message)),
        );
    }

    private function sourceMapFileForChildProcess(): string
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

        $path = $this->pathForCachedSourceMap();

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
    private function saveConfigurationForChildProcess(): string
    {
        $path = $this->pathForCachedSourceMap();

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

        return $path;
    }

    private function pathForCachedSourceMap(): false|string
    {
        return tempnam(sys_get_temp_dir(), 'phpunit_');
    }

    /**
     * The given value as the contents of a single-quoted string literal of
     * a template: the value is exported as a string literal of its own that
     * is concatenated with the empty strings that the quotes of the template
     * delimit, as is done for the data of the test above.
     */
    private static function stringLiteralFragment(string $value): string
    {
        return "'." . var_export($value, true) . ".'";
    }
}
