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
use function bin2hex;
use function defined;
use function get_include_path;
use function hrtime;
use function random_bytes;
use function serialize;
use function sprintf;
use function sys_get_temp_dir;
use function tempnam;
use function var_export;
use PHPUnit\Event\Code\TestMethodBuilder;
use PHPUnit\Event\Code\ThrowableBuilder;
use PHPUnit\Event\Emitter;
use PHPUnit\Event\NoPreviousThrowableException;
use PHPUnit\Event\TestRunner\ChildProcessReason;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\Exception;
use PHPUnit\Framework\ProcessIsolationException;
use PHPUnit\Framework\TestCase;
use PHPUnit\Metadata\Api\Requirements;
use PHPUnit\Runner\CodeCoverage;
use PHPUnit\TextUI\Configuration\Registry as ConfigurationRegistry;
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
    private readonly Emitter $emitter;

    public function __construct(Emitter $emitter)
    {
        $this->emitter = $emitter;
    }

    /**
     * @throws \PHPUnit\Runner\Exception
     * @throws \PHPUnit\Util\Exception
     * @throws Exception
     * @throws InvalidArgumentException
     * @throws NoPreviousThrowableException
     * @throws ProcessIsolationException
     */
    public function run(TestCase $test): void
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

        $bootstrap     = '';
        $constants     = '';
        $globals       = '';
        $includedFiles = '';
        $iniSettings   = '';

        if (ConfigurationRegistry::get()->hasBootstrap()) {
            $bootstrap = ConfigurationRegistry::get()->bootstrap();
        }

        if ($test->preservesGlobalState()) {
            $constants         = GlobalState::getConstantsAsString();
            $globalStateResult = GlobalState::exportGlobals();
            $globals           = $globalStateResult->globalsString();
            $includedFiles     = GlobalState::getIncludedFilesAsString();
            $iniSettings       = GlobalState::getIniSettingsAsString();

            foreach ($globalStateResult->skippedGlobals() as $skipped) {
                $this->emitter->testTriggeredPhpunitWarning(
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

        $data            = var_export($serializedData, true);
        $dataName        = var_export($test->dataName(), true);
        $dependencyInput = var_export($serializedDependencyInput, true);
        $includePath     = var_export(get_include_path(), true);
        // must do these fixes because TestCaseMethod.tpl has unserialize('{data}') in it, and we can't break BC
        // the lines above used to use addcslashes() rather than var_export(), which breaks null byte escape sequences
        // $dataName is not quoted in the template so that an integer data set name does not become a string
        $data                    = "'." . $data . ".'";
        $dependencyInput         = "'." . $dependencyInput . ".'";
        $includePath             = "'." . $includePath . ".'";
        $offset                  = hrtime();
        $serializedConfiguration = ChildProcessBootstrap::configurationFile();
        $processResultFile       = tempnam(sys_get_temp_dir(), 'phpunit_');

        if ($processResultFile === false) {
            // @codeCoverageIgnoreStart
            throw new ProcessIsolationException;
            // @codeCoverageIgnoreEnd
        }

        $processResultNonce = bin2hex(random_bytes(16));
        $sourceMapFile      = ChildProcessBootstrap::sourceMapFile();

        $file = $class->getFileName();

        assert($file !== false);

        // The paths are pasted into single-quoted string literals of the
        // template; a single quote or a backslash in a path would otherwise
        // break the code of the child process.
        $var = [
            'bootstrap'                      => ChildProcessBootstrap::stringLiteralFragment($bootstrap),
            'composerAutoload'               => $composerAutoload,
            'phar'                           => $phar,
            'filename'                       => ChildProcessBootstrap::stringLiteralFragment($file),
            'className'                      => $class->getName(),
            'methodName'                     => $test->name(),
            'collectCodeCoverageInformation' => $coverage,
            'data'                           => $data,
            'dataName'                       => $dataName,
            'dependencyInput'                => $dependencyInput,
            'repetition'                     => (string) $test->repetition(),
            'totalRepetitions'               => (string) $test->totalRepetitions(),
            'attempt'                        => (string) $test->attempt(),
            'maxAttempts'                    => (string) $test->maxAttempts(),
            'constants'                      => $constants,
            'globals'                        => $globals,
            'include_path'                   => $includePath,
            'included_files'                 => $includedFiles,
            'iniSettings'                    => $iniSettings,
            'name'                           => $test->name(),
            'offsetSeconds'                  => (string) $offset[0],
            'offsetNanoseconds'              => (string) $offset[1],
            'serializedConfiguration'        => ChildProcessBootstrap::stringLiteralFragment($serializedConfiguration),
            'processResultFile'              => ChildProcessBootstrap::stringLiteralFragment($processResultFile),
            'processResultNonce'             => $processResultNonce,
            'sourceMapFile'                  => ChildProcessBootstrap::stringLiteralFragment($sourceMapFile),
        ];

        $template = new Template(__DIR__ . '/templates/method.tpl');

        $template->setVar($var);

        $code = $template->render();

        assert($code !== '');

        $requiresXdebug = new Requirements($this->emitter)->requiresXdebug($test::class, $test->name());

        JobRunnerRegistry::runTestJob(new Job($code, ChildProcessReason::TestRequiringProcessIsolation, [], [], [], null, false, $requiresXdebug), $processResultFile, $test, $processResultNonce);
    }

    /**
     * @throws Exception
     * @throws NoPreviousThrowableException
     */
    private function testCouldNotBeRun(TestCase $test, string $message): void
    {
        $this->emitter->testErrored(
            TestMethodBuilder::fromTestCase($test),
            ThrowableBuilder::from(new AssertionFailedError($message)),
        );
    }
}
