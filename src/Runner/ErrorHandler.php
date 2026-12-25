<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\Runner;

use const DEBUG_BACKTRACE_IGNORE_ARGS;
use const E_COMPILE_ERROR;
use const E_COMPILE_WARNING;
use const E_CORE_ERROR;
use const E_CORE_WARNING;
use const E_DEPRECATED;
use const E_ERROR;
use const E_NOTICE;
use const E_PARSE;
use const E_RECOVERABLE_ERROR;
use const E_USER_DEPRECATED;
use const E_USER_ERROR;
use const E_USER_NOTICE;
use const E_USER_WARNING;
use const E_WARNING;
use function array_slice;
use function array_values;
use function assert;
use function class_exists;
use function debug_backtrace;
use function defined;
use function error_reporting;
use function preg_match;
use function restore_error_handler;
use function set_error_handler;
use function sprintf;
use Composer\Autoload\ClassLoader;
use PHPUnit\Event;
use PHPUnit\Event\Code\IssueTrigger\Code;
use PHPUnit\Event\Code\IssueTrigger\IssueTrigger;
use PHPUnit\Event\Code\NoTestCaseObjectOnCallStackException;
use PHPUnit\Event\Code\TestMethod;
use PHPUnit\Framework\TestCase;
use PHPUnit\Metadata\IgnoreDeprecations;
use PHPUnit\Metadata\Parser\Registry as MetadataParserRegistry;
use PHPUnit\Runner\Baseline\Baseline;
use PHPUnit\Runner\Baseline\Issue;
use PHPUnit\TextUI\Configuration\Registry as ConfigurationRegistry;
use PHPUnit\TextUI\Configuration\SourceFilter;
use PHPUnit\Util\ExcludeList;
use ReflectionClass;

/**
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 */
final class ErrorHandler
{
    private const int UNHANDLEABLE_LEVELS   = E_ERROR | E_PARSE | E_CORE_ERROR | E_CORE_WARNING | E_COMPILE_ERROR | E_COMPILE_WARNING;
    private const int INSUPPRESSIBLE_LEVELS = E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR | E_USER_ERROR | E_RECOVERABLE_ERROR;
    private static ?self $instance          = null;
    private ?Baseline $baseline             = null;
    private ExcludeList $excludeList;
    private bool $enabled                     = false;
    private ?int $originalErrorReportingLevel = null;
    private readonly bool $identifyIssueTrigger;

    /**
     * @var list<array{int, string, string, int, int}>
     */
    private array $globalDeprecations = [];

    /**
     * @var array<string, list<array{int, string, string, int, int}>>
     */
    private array $testCaseContextDeprecations             = [];
    private ?string $testCaseContext                       = null;
    private ?int $errorReportingLevelOfDeferredDeprecation = null;

    /**
     * @var ?array{functions: list<non-empty-string>, methods: list<array{className: class-string, methodName: non-empty-string}>}
     */
    private ?array $deprecationTriggers = null;

    public static function instance(): self
    {
        $source = ConfigurationRegistry::get()->source();

        $identifyIssueTrigger = true;

        if (!$source->identifyIssueTrigger()) {
            $identifyIssueTrigger = false;
        }

        if (!$source->notEmpty()) {
            $identifyIssueTrigger = false;
        }

        return self::$instance ?? self::$instance = new self($identifyIssueTrigger);
    }

    private function __construct(bool $identifyIssueTrigger)
    {
        $this->excludeList          = new ExcludeList;
        $this->identifyIssueTrigger = $identifyIssueTrigger;
    }

    /**
     * @throws NoTestCaseObjectOnCallStackException
     */
    public function __invoke(int $errorNumber, string $errorString, string $errorFile, int $errorLine): false
    {
        /**
         * A deprecation that was triggered before a test was run, for instance
         * while the test suite was loaded, is processed when a test is prepared:
         * whether it was suppressed using the @ operator must be determined from
         * the error reporting level that was in effect when the deprecation was
         * triggered, not from the error reporting level that is in effect when
         * the deprecation is processed.
         */
        $errorReportingLevel = $this->errorReportingLevelOfDeferredDeprecation ?? error_reporting();

        $suppressed = ($errorReportingLevel & ~self::INSUPPRESSIBLE_LEVELS) === 0;

        if ($suppressed && $this->excludeList->isExcluded($errorFile)) {
            // @codeCoverageIgnoreStart
            return false;
            // @codeCoverageIgnoreEnd
        }

        /**
         * E_STRICT is deprecated since PHP 8.4.
         *
         * @see https://github.com/sebastianbergmann/phpunit/issues/5956
         */
        if (defined('E_STRICT') && $errorNumber === 2048) {
            // @codeCoverageIgnoreStart
            $errorNumber = E_NOTICE;
            // @codeCoverageIgnoreEnd
        }

        $test = Event\Code\TestMethodBuilder::fromCallStack();

        if ($errorNumber === E_USER_DEPRECATED) {
            $deprecationFrame = $this->guessDeprecationFrame();
            $errorFile        = $deprecationFrame['file'] ?? $errorFile;
            $errorLine        = $deprecationFrame['line'] ?? $errorLine;
        }

        $ignoredByBaseline = $this->ignoredByBaseline($errorFile, $errorLine, $errorString);
        $ignoredByTest     = $this->deprecationIgnoredByTest($test, $errorString);

        switch ($errorNumber) {
            case E_NOTICE:
                Event\Facade::emitter()->testTriggeredPhpNotice(
                    $test,
                    $errorString,
                    $errorFile,
                    $errorLine,
                    $suppressed,
                    $ignoredByBaseline,
                );

                break;

            case E_USER_NOTICE:
                Event\Facade::emitter()->testTriggeredNotice(
                    $test,
                    $errorString,
                    $errorFile,
                    $errorLine,
                    $suppressed,
                    $ignoredByBaseline,
                );

                break;

            case E_WARNING:
                Event\Facade::emitter()->testTriggeredPhpWarning(
                    $test,
                    $errorString,
                    $errorFile,
                    $errorLine,
                    $suppressed,
                    $ignoredByBaseline,
                );

                break;

            case E_USER_WARNING:
                Event\Facade::emitter()->testTriggeredWarning(
                    $test,
                    $errorString,
                    $errorFile,
                    $errorLine,
                    $suppressed,
                    $ignoredByBaseline,
                );

                break;

            case E_DEPRECATED:
                Event\Facade::emitter()->testTriggeredPhpDeprecation(
                    $test,
                    $errorString,
                    $errorFile,
                    $errorLine,
                    $suppressed,
                    $ignoredByBaseline,
                    $ignoredByTest,
                    $this->trigger($test, false, $errorFile),
                );

                break;

            case E_USER_DEPRECATED:
                Event\Facade::emitter()->testTriggeredDeprecation(
                    $test,
                    $errorString,
                    $errorFile,
                    $errorLine,
                    $suppressed,
                    $ignoredByBaseline,
                    $ignoredByTest,
                    $this->trigger($test, true),
                    $this->stackTrace(),
                );

                break;

            case E_USER_ERROR:
                Event\Facade::emitter()->testTriggeredError(
                    $test,
                    $errorString,
                    $errorFile,
                    $errorLine,
                    $suppressed,
                );

                throw new ErrorException('E_USER_ERROR was triggered');

            default:
                return false;
        }

        return false;
    }

    public function deprecationHandler(int $errorNumber, string $errorString, string $errorFile, int $errorLine): true
    {
        if ($this->testCaseContext !== null) {
            $this->testCaseContextDeprecations[$this->testCaseContext][] = [$errorNumber, $errorString, $errorFile, $errorLine, error_reporting()];
        } else {
            $this->globalDeprecations[] = [$errorNumber, $errorString, $errorFile, $errorLine, error_reporting()];
        }

        return true;
    }

    public function registerDeprecationHandler(): void
    {
        set_error_handler([self::$instance, 'deprecationHandler'], E_USER_DEPRECATED | E_DEPRECATED);
    }

    public function restoreDeprecationHandler(): void
    {
        restore_error_handler();
    }

    public function enable(TestCase $test): void
    {
        assert(!$this->enabled);

        $oldErrorHandler = set_error_handler($this);

        if ($oldErrorHandler !== null) {
            restore_error_handler();

            return;
        }

        $this->enabled                     = true;
        $this->originalErrorReportingLevel = error_reporting();

        $this->triggerGlobalDeprecations($test);

        error_reporting($this->originalErrorReportingLevel & self::UNHANDLEABLE_LEVELS);
    }

    public function disable(): void
    {
        if (!$this->enabled) {
            return;
        }

        restore_error_handler();

        error_reporting(error_reporting() | $this->originalErrorReportingLevel);

        $this->enabled                     = false;
        $this->originalErrorReportingLevel = null;
    }

    public function useBaseline(Baseline $baseline): void
    {
        $this->baseline = $baseline;
    }

    /**
     * @param array{functions: list<non-empty-string>, methods: list<array{className: class-string, methodName: non-empty-string}>} $deprecationTriggers
     */
    public function useDeprecationTriggers(array $deprecationTriggers): void
    {
        $this->deprecationTriggers = $deprecationTriggers;
    }

    public function enterTestCaseContext(string $className, string $methodName): void
    {
        $this->testCaseContext = $this->testCaseContext($className, $methodName);
    }

    public function leaveTestCaseContext(): void
    {
        $this->testCaseContext = null;
    }

    /**
     * @param non-empty-string $file
     * @param positive-int     $line
     * @param non-empty-string $description
     */
    private function ignoredByBaseline(string $file, int $line, string $description): bool
    {
        if ($this->baseline === null) {
            return false;
        }

        return $this->baseline->has(Issue::from($file, $line, null, $description));
    }

    /**
     * @param null|non-empty-string $errorFile
     */
    private function trigger(TestMethod $test, bool $isUserland, ?string $errorFile = null): IssueTrigger
    {
        if (!$this->identifyIssueTrigger) {
            return IssueTrigger::from(null, null);
        }

        if (!$isUserland) {
            assert($errorFile !== null);

            return IssueTrigger::from(Code::PHP, $this->categorizeFile($errorFile, $test));
        }

        $trace = $this->filteredStackTrace();

        return $this->triggerForUserlandDeprecation($test, $trace);
    }

    /**
     * @param list<array{file?: string, line?: int, class?: class-string, function?: string, type?: string, ...}> $trace
     */
    private function triggerForUserlandDeprecation(TestMethod $test, array $trace): IssueTrigger
    {
        $callee = null;
        $caller = null;

        if (isset($trace[0]['file'])) {
            $callee = $this->categorizeFile($trace[0]['file'], $test);
        }

        $callerFramePosition = $this->callerFramePosition($trace);

        if (isset($trace[$callerFramePosition]['file'])) {
            $caller = $this->categorizeFile($trace[$callerFramePosition]['file'], $test);
        }

        return IssueTrigger::from($callee, $caller);
    }

    /**
     * A deprecation that is triggered outside of a function or method, usually
     * because the class that is declared in the same file is deprecated, is
     * triggered when Composer's class loader loads this file. The caller is
     * then not the class loader but the code that uses the class.
     *
     * The frame for the call of the class loader does not have a file when the
     * class loader is called by a function of PHP, class_exists() for instance.
     *
     * @param list<array{file?: string, line?: int, class?: class-string, function?: string, type?: string, ...}> $trace
     *
     * @return positive-int
     */
    private function callerFramePosition(array $trace): int
    {
        $position = 1;

        if (!isset($trace[$position]['file']) || !$this->isComposerClassLoader($trace[$position]['file'])) {
            return $position;
        }

        do {
            $position++;
        } while (isset($trace[$position]) && (!isset($trace[$position]['file']) || $this->isComposerClassLoader($trace[$position]['file'])));

        return $position;
    }

    private function isComposerClassLoader(string $file): bool
    {
        return class_exists(ClassLoader::class, false) && (new ReflectionClass(ClassLoader::class))->getFileName() === $file;
    }

    /**
     * @param non-empty-string $file
     */
    private function categorizeFile(string $file, TestMethod $test): Code
    {
        if ($file === $test->file()) {
            return Code::Test;
        }

        if (SourceFilter::instance()->includes($file)) {
            return Code::FirstParty;
        }

        if ($this->excludeList->isExcluded($file)) {
            return Code::PHPUnit;
        }

        return Code::ThirdParty;
    }

    /**
     * @return list<array{file?: string, line?: int, class?: class-string, function?: string, type?: string, ...}>
     */
    private function filteredStackTrace(): array
    {
        $trace = $this->errorStackTrace();

        $position = $this->deprecationTriggerFramePosition($trace);

        if ($position === null) {
            return $trace;
        }

        return array_values(array_slice($trace, $position));
    }

    /**
     * @return ?array{file: non-empty-string, line: positive-int}
     */
    private function guessDeprecationFrame(): ?array
    {
        $trace = $this->errorStackTrace();

        $position = $this->deprecationTriggerFramePosition($trace);

        if ($position === null) {
            return null;
        }

        $frame = $trace[$position];

        if (!isset($frame['file']) || $frame['file'] === '' || !isset($frame['line']) || $frame['line'] < 1) {
            return null;
        }

        return ['file' => $frame['file'], 'line' => $frame['line']];
    }

    /**
     * Finds the frame of the outermost of the (consecutive) configured deprecation
     * trigger functions and methods that the deprecation was triggered through.
     *
     * The file and line of this frame point to the code that called into the
     * deprecation trigger, in other words the location where the deprecation
     * was actually triggered.
     *
     * @param list<array{file?: string, line?: int, class?: class-string, function?: string, type?: string, ...}> $trace
     *
     * @return ?non-negative-int
     */
    private function deprecationTriggerFramePosition(array $trace): ?int
    {
        if ($this->deprecationTriggers === null) {
            return null;
        }

        $position = null;

        foreach ($trace as $currentPosition => $frame) {
            if ($this->frameMatchesDeprecationTrigger($frame)) {
                $position = $currentPosition;

                continue;
            }

            if ($position !== null) {
                break;
            }
        }

        return $position;
    }

    /**
     * @param array{file?: string, line?: int, class?: class-string, function?: string, type?: string, ...} $frame
     */
    private function frameMatchesDeprecationTrigger(array $frame): bool
    {
        foreach ($this->deprecationTriggers['functions'] as $function) {
            if ($this->frameIsFunction($frame, $function)) {
                return true;
            }
        }

        foreach ($this->deprecationTriggers['methods'] as $method) {
            if ($this->frameIsMethod($frame, $method)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<array{file?: string, line?: int, class?: class-string, function?: string, type?: string, ...}>
     */
    private function errorStackTrace(): array
    {
        $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS);

        $i = 0;

        do {
            unset($trace[$i]);
        } while (self::class === ($trace[++$i]['class'] ?? null));

        return array_values($trace);
    }

    /**
     * @param array{class?: class-string, function?: non-empty-string, ...<mixed>} $frame
     * @param non-empty-string                                                     $function
     */
    private function frameIsFunction(array $frame, string $function): bool
    {
        return !isset($frame['class']) && isset($frame['function']) && $frame['function'] === $function;
    }

    /**
     * @param array{class?: class-string, function?: non-empty-string, ...<mixed>} $frame
     * @param array{className: class-string, methodName: non-empty-string}         $method
     */
    private function frameIsMethod(array $frame, array $method): bool
    {
        return isset($frame['class']) &&
            $frame['class'] === $method['className'] &&
            isset($frame['function']) &&
            $frame['function'] === $method['methodName'];
    }

    /**
     * @return non-empty-string
     */
    private function stackTrace(): string
    {
        $buffer = '';

        foreach ($this->errorStackTrace() as $frame) {
            /**
             * @see https://github.com/sebastianbergmann/phpunit/issues/6043
             */
            if (!isset($frame['file'])) {
                continue;
            }

            if ($this->excludeList->isExcluded($frame['file'])) {
                continue;
            }

            $buffer .= sprintf(
                "%s:%s\n",
                $frame['file'],
                $frame['line'] ?? '?',
            );
        }

        return $buffer;
    }

    private function triggerGlobalDeprecations(TestCase $test): void
    {
        foreach ($this->globalDeprecations as $deprecation) {
            $this->triggerDeferredDeprecation($deprecation);
        }

        $testCaseContext = $this->testCaseContext($test::class, $test->name());

        foreach ($this->testCaseContextDeprecations[$testCaseContext] ?? [] as $deprecation) {
            $this->triggerDeferredDeprecation($deprecation);
        }
    }

    /**
     * @param array{int, string, string, int, int} $deprecation
     */
    private function triggerDeferredDeprecation(array $deprecation): void
    {
        [$errorNumber, $errorString, $errorFile, $errorLine, $errorReportingLevel] = $deprecation;

        $this->errorReportingLevelOfDeferredDeprecation = $errorReportingLevel;

        try {
            $this->__invoke($errorNumber, $errorString, $errorFile, $errorLine);
        } finally {
            $this->errorReportingLevelOfDeferredDeprecation = null;
        }
    }

    private function testCaseContext(string $className, string $methodName): string
    {
        return "{$className}::{$methodName}";
    }

    private function deprecationIgnoredByTest(TestMethod $test, string $message): bool
    {
        $metadata = MetadataParserRegistry::parser()->forClassAndMethod($test->className(), $test->methodName())->isIgnoreDeprecations()->asArray();

        foreach ($metadata as $metadatum) {
            assert($metadatum instanceof IgnoreDeprecations);

            $ignoreDeprecationMessagePattern = $metadatum->messagePattern();

            if ($ignoreDeprecationMessagePattern === null ||
                (bool) preg_match('{' . $ignoreDeprecationMessagePattern . '}', $message)) {
                return true;
            }
        }

        return false;
    }
}
