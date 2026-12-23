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
use function array_any;
use function array_reverse;
use function array_slice;
use function array_unshift;
use function array_values;
use function assert;
use function count;
use function debug_backtrace;
use function defined;
use function error_reporting;
use function is_callable;
use function preg_match;
use function restore_error_handler;
use function set_error_handler;
use function sprintf;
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
use PHPUnit\Runner\IssueTriggerResolver\DefaultResolver as DefaultIssueTriggerResolver;
use PHPUnit\Runner\IssueTriggerResolver\Resolution;
use PHPUnit\Runner\IssueTriggerResolver\Resolver as IssueTriggerResolver;
use PHPUnit\TextUI\Configuration\Registry as ConfigurationRegistry;
use PHPUnit\TextUI\Configuration\SourceFilter;
use PHPUnit\Util\ExcludeList;
use Throwable;

/**
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 *
 * @phpstan-type DeprecationMethod array{className: string, methodName: non-empty-string}
 * @phpstan-type DeprecationTriggers array{functions: list<non-empty-string>, methods: list<DeprecationMethod>}
 * @phpstan-type StackFrame array{function: string, line?: int, file?: string, class?: class-string, type?: '->'|'::', args?: list<mixed>, object?: object}
 */
final class ErrorHandler
{
    private const int UNHANDLEABLE_LEVELS   = E_ERROR | E_PARSE | E_CORE_ERROR | E_CORE_WARNING | E_COMPILE_ERROR | E_COMPILE_WARNING;
    private const int INSUPPRESSIBLE_LEVELS = E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR | E_USER_ERROR | E_RECOVERABLE_ERROR;
    private static ?self $instance          = null;
    private ?Baseline $baseline             = null;
    private readonly ExcludeList $excludeList;
    private bool $enabled                          = false;
    private ?int $originalErrorReportingLevel      = null;
    private ?int $deferredIssueErrorReportingLevel = null;

    /**
     * @var ?array{int, string, string, int}
     */
    private ?array $forwardedError = null;

    /**
     * @var ?callable
     */
    private mixed $previousErrorHandler = null;

    /**
     * @var ?callable
     */
    private mixed $previousNonTestCaseErrorHandler = null;
    private readonly bool $identifyIssueTrigger;

    /**
     * @var array<string, list<array{int, string, string, int, int}>>
     */
    private array $testCaseContextIssues = [];
    private ?string $testCaseContext     = null;

    /**
     * The test that issues are attributed to while it is not on the call
     * stack: the issues that were triggered in its test case context before
     * it ran are reported when it is prepared, which happens outside of the
     * test case for an example of a property, for instance, and the issues
     * that are triggered while the arguments for the examples of a property
     * are generated are issues of the property.
     */
    private ?TestMethod $testNotOnCallStack = null;
    private readonly Event\Emitter $emitter;

    /**
     * @var ?list<callable>
     */
    private ?array $backupErrorHandlers = null;

    /**
     * @var ?DeprecationTriggers
     */
    private ?array $deprecationTriggers = null;

    /**
     * @var non-empty-list<IssueTriggerResolver>
     */
    private array $issueTriggerResolvers;

    /**
     * @var list<DeprecationFilter>
     */
    private array $deprecationFilters = [];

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

        if (self::$instance === null) {
            self::$instance = new self($identifyIssueTrigger, Event\Facade::emitter());
        }

        return self::$instance;
    }

    public function __construct(bool $identifyIssueTrigger, Event\Emitter $emitter)
    {
        $this->excludeList           = new ExcludeList;
        $this->identifyIssueTrigger  = $identifyIssueTrigger;
        $this->emitter               = $emitter;
        $this->issueTriggerResolvers = [new DefaultIssueTriggerResolver];
    }

    /**
     * @throws NoTestCaseObjectOnCallStackException
     */
    public function __invoke(int $errorNumber, string $errorString, string $errorFile, int $errorLine): bool
    {
        /**
         * A previously registered error handler may delegate an error that is being
         * forwarded to it back to this error handler: the issue must only be recorded
         * by the invocation that forwards the error, not by the delegating invocation.
         */
        if ($this->forwardedError === [$errorNumber, $errorString, $errorFile, $errorLine]) {
            return false;
        }

        /**
         * An issue that was triggered in a test case context before the test case
         * was run is replayed when the test case is prepared: whether it was
         * suppressed using the @ operator must be determined from the error
         * reporting level that was in effect when the error was triggered,
         * not from the error reporting level that is in effect on replay.
         *
         * @see https://github.com/sebastianbergmann/phpunit/issues/6855
         */
        if ($this->deferredIssueErrorReportingLevel !== null) {
            $errorReportingLevel = $this->deferredIssueErrorReportingLevel;
        } else {
            $errorReportingLevel = error_reporting();
        }

        $suppressed = ($errorReportingLevel & ~self::INSUPPRESSIBLE_LEVELS) === 0;

        if ($suppressed && $this->excludeList->isExcluded($errorFile)) {
            // @codeCoverageIgnoreStart
            return $this->forwardToPreviousErrorHandler($errorNumber, $errorString, $errorFile, $errorLine);
            // @codeCoverageIgnoreEnd
        }

        if ($errorString === '' || $errorFile === '' || $errorLine < 1) {
            // @codeCoverageIgnoreStart
            return $this->forwardToPreviousErrorHandler($errorNumber, $errorString, $errorFile, $errorLine);
            // @codeCoverageIgnoreEnd
        }

        /**
         * A previously registered error handler must run before the issue is recorded:
         * when it turns the error into an exception, the error becomes control flow
         * that the test runner observes directly and no issue must be recorded.
         *
         * @see https://github.com/sebastianbergmann/phpunit/issues/6817
         */
        $handledByPreviousErrorHandler = $this->forwardToPreviousErrorHandler($errorNumber, $errorString, $errorFile, $errorLine);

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

        if ($this->testNotOnCallStack !== null) {
            $test = $this->testNotOnCallStack;
        } else {
            $test = Event\Code\TestMethodBuilder::fromCallStack();
        }

        if ($errorNumber === E_USER_DEPRECATED) {
            [$errorFile, $errorLine] = $this->applyDeprecationFrame($errorFile, $errorLine);
        }

        $ignoredByBaseline = $this->ignoredByBaseline($errorFile, $errorLine, $errorString);
        $ignoredByTest     = $this->deprecationIgnoredByTest($test, $errorString);

        switch ($errorNumber) {
            case E_NOTICE:
                $this->emitter->testTriggeredPhpNotice(
                    $test,
                    $errorString,
                    $errorFile,
                    $errorLine,
                    $suppressed,
                    $ignoredByBaseline,
                );

                break;

            case E_USER_NOTICE:
                $this->emitter->testTriggeredNotice(
                    $test,
                    $errorString,
                    $errorFile,
                    $errorLine,
                    $suppressed,
                    $ignoredByBaseline,
                );

                break;

            case E_WARNING:
                $this->emitter->testTriggeredPhpWarning(
                    $test,
                    $errorString,
                    $errorFile,
                    $errorLine,
                    $suppressed,
                    $ignoredByBaseline,
                );

                break;

            case E_USER_WARNING:
                $this->emitter->testTriggeredWarning(
                    $test,
                    $errorString,
                    $errorFile,
                    $errorLine,
                    $suppressed,
                    $ignoredByBaseline,
                );

                break;

            case E_DEPRECATED:
                $trigger = $this->trigger($test, false, $errorString, $errorFile);

                $this->emitter->testTriggeredPhpDeprecation(
                    $test,
                    $errorString,
                    $errorFile,
                    $errorLine,
                    $suppressed,
                    $ignoredByBaseline,
                    $ignoredByTest,
                    $this->deprecationIgnoredByFilter($errorString, $errorFile, $errorLine, $trigger),
                    $trigger,
                );

                break;

            case E_USER_DEPRECATED:
                $trigger = $this->trigger($test, true, $errorString);

                $this->emitter->testTriggeredDeprecation(
                    $test,
                    $errorString,
                    $errorFile,
                    $errorLine,
                    $suppressed,
                    $ignoredByBaseline,
                    $ignoredByTest,
                    $this->deprecationIgnoredByFilter($errorString, $errorFile, $errorLine, $trigger),
                    $trigger,
                    $this->stackTrace($errorFile, $errorLine),
                );

                break;

            case E_USER_ERROR:
                $this->emitter->testTriggeredError(
                    $test,
                    $errorString,
                    $errorFile,
                    $errorLine,
                    $suppressed,
                );

                throw new ErrorException('E_USER_ERROR was triggered');

                /**
                 * No other error type that can be handled by a user-defined
                 * error handler is raised by PHP 8.
                 */
                // @codeCoverageIgnoreStart
            default:
                return $handledByPreviousErrorHandler;
                // @codeCoverageIgnoreEnd
        }

        return $handledByPreviousErrorHandler;
    }

    public function handleNonTestCaseIssue(int $errorNumber, string $errorString, string $errorFile, int $errorLine): true
    {
        /**
         * A previously registered error handler may delegate an error that is being
         * forwarded to it back to this error handler: the issue must only be recorded
         * by the invocation that forwards the error, not by the delegating invocation.
         */
        if ($this->forwardedError === [$errorNumber, $errorString, $errorFile, $errorLine]) {
            return true;
        }

        $suppressed = (error_reporting() & ~self::INSUPPRESSIBLE_LEVELS) === 0;

        if ($suppressed && $this->excludeList->isExcluded($errorFile)) {
            return true;
        }

        if ($this->testCaseContext !== null) {
            $this->testCaseContextIssues[$this->testCaseContext][] = [$errorNumber, $errorString, $errorFile, $errorLine, error_reporting()];

            return true;
        }

        if ($errorString === '' || $errorFile === '' || $errorLine < 1) {
            // @codeCoverageIgnoreStart
            $this->forwardToPreviousNonTestCaseErrorHandler($errorNumber, $errorString, $errorFile, $errorLine);

            return true;
            // @codeCoverageIgnoreEnd
        }

        /**
         * A previously registered error handler must run before the issue is recorded:
         * when it turns the error into an exception, the error becomes control flow
         * that the test runner observes directly and no issue must be recorded.
         *
         * @see https://github.com/sebastianbergmann/phpunit/issues/6817
         */
        $this->forwardToPreviousNonTestCaseErrorHandler($errorNumber, $errorString, $errorFile, $errorLine);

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

        if ($errorNumber === E_USER_DEPRECATED) {
            [$errorFile, $errorLine] = $this->applyDeprecationFrame($errorFile, $errorLine);
        }

        $ignoredByBaseline = $this->ignoredByBaseline($errorFile, $errorLine, $errorString);

        switch ($errorNumber) {
            case E_NOTICE:
                $this->emitter->testRunnerTriggeredPhpNotice(
                    $errorString,
                    $errorFile,
                    $errorLine,
                    $suppressed,
                    $ignoredByBaseline,
                );

                break;

            case E_USER_NOTICE:
                $this->emitter->testRunnerTriggeredNotice(
                    $errorString,
                    $errorFile,
                    $errorLine,
                    $suppressed,
                    $ignoredByBaseline,
                );

                break;

            case E_WARNING:
                $this->emitter->testRunnerTriggeredPhpWarning(
                    $errorString,
                    $errorFile,
                    $errorLine,
                    $suppressed,
                    $ignoredByBaseline,
                );

                break;

            case E_USER_WARNING:
                $this->emitter->testRunnerTriggeredWarning(
                    $errorString,
                    $errorFile,
                    $errorLine,
                    $suppressed,
                    $ignoredByBaseline,
                );

                break;

            case E_DEPRECATED:
                $trigger = $this->triggerWithoutTest(false, $errorString, $errorFile);

                $this->emitter->testRunnerTriggeredPhpDeprecation(
                    $errorString,
                    $errorFile,
                    $errorLine,
                    $suppressed,
                    $ignoredByBaseline,
                    $this->deprecationIgnoredByFilter($errorString, $errorFile, $errorLine, $trigger),
                    $trigger,
                );

                break;

            case E_USER_DEPRECATED:
                $trigger = $this->triggerWithoutTest(true, $errorString);

                $this->emitter->testRunnerTriggeredDeprecation(
                    $errorString,
                    $errorFile,
                    $errorLine,
                    $suppressed,
                    $ignoredByBaseline,
                    $this->deprecationIgnoredByFilter($errorString, $errorFile, $errorLine, $trigger),
                    $trigger,
                    $this->stackTrace($errorFile, $errorLine),
                );

                break;

                /**
                 * E_USER_ERROR is not part of the error types this error handler
                 * is registered for; PHP terminates the script when it is raised.
                 * This case only applies when a previously registered error
                 * handler delegates such an error here.
                 */
                // @codeCoverageIgnoreStart
            case E_USER_ERROR:
                $this->emitter->testRunnerTriggeredError(
                    $errorString,
                    $errorFile,
                    $errorLine,
                    $suppressed,
                );

                break;
                // @codeCoverageIgnoreEnd
        }

        return true;
    }

    public function registerForNonTestCaseContext(): void
    {
        $previousHandler = set_error_handler(
            [self::instance(), 'handleNonTestCaseIssue'],
            E_DEPRECATED | E_USER_DEPRECATED | E_NOTICE | E_USER_NOTICE | E_WARNING | E_USER_WARNING,
        );

        if ($previousHandler !== null) {
            $this->previousNonTestCaseErrorHandler = $previousHandler;
        }
    }

    public function restoreForNonTestCaseContext(): void
    {
        restore_error_handler();

        $this->previousNonTestCaseErrorHandler = null;
    }

    public function enable(TestCase $test): ?Throwable
    {
        $this->register();

        $throwableFromDeferredIssue = $this->triggerTestCaseContextIssues($test->valueObjectForEvents());

        $this->maskErrorReportingLevel();

        return $throwableFromDeferredIssue;
    }

    /**
     * Handles the issues that are triggered until disable() is called as
     * issues of the given test, which is not on the call stack meanwhile: the
     * issues that are triggered while the arguments for the examples of a
     * property are generated, for instance, are issues of the property, and
     * an example of a property, which is run by the test runner rather than
     * by TestCase::run(), is not on the call stack while code coverage data
     * is collected for it.
     */
    public function enableForTestNotOnCallStack(TestMethod $test): void
    {
        $this->register();

        $this->testNotOnCallStack = $test;

        $this->maskErrorReportingLevel();
    }

    /**
     * Reports the issues that were triggered in the test case context of a
     * property, while the test suite was built, for instance, once for the
     * property rather than for each of its examples. The error handler must
     * be enabled for the property with enableForTestNotOnCallStack().
     */
    public function triggerTestCaseContextIssuesOfProperty(TestMethod $test): ?Throwable
    {
        assert($this->enabled);

        return $this->triggerTestCaseContextIssues($test);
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
        $this->previousErrorHandler        = null;
        $this->testNotOnCallStack          = null;
    }

    /**
     * @return list<non-empty-string>
     */
    public function snapshotErrorHandlers(): array
    {
        $messages = [];

        $this->backupErrorHandlers = $this->activeErrorHandlers($messages);

        return $messages;
    }

    /**
     * @return list<non-empty-string>
     */
    public function restoreErrorHandlers(bool $inIsolation): array
    {
        $messages            = [];
        $activeErrorHandlers = $this->activeErrorHandlers($messages);
        $backupErrorHandlers = $this->backupErrorHandlers;

        assert($backupErrorHandlers !== null);

        $activeAbove = $this->handlersAboveSelf($activeErrorHandlers);
        $backupAbove = $this->handlersAboveSelf($backupErrorHandlers);

        if ($this->isOnStack($backupErrorHandlers) &&
            !$this->isOnStack($activeErrorHandlers)) {
            $messages[] = 'Test code or tested code removed error handlers other than its own';
        } elseif ($activeAbove !== $backupAbove) {
            if (count($activeAbove) > count($backupAbove)) {
                if (!$inIsolation) {
                    $messages[] = 'Test code or tested code did not remove its own error handlers';
                }
            } else {
                $messages[] = 'Test code or tested code removed error handlers other than its own';
            }
        }

        if ($activeErrorHandlers !== $backupErrorHandlers) {
            $numberOfActiveErrorHandlers = count($activeErrorHandlers);

            for ($i = 0; $i < $numberOfActiveErrorHandlers; $i++) {
                restore_error_handler();
            }

            foreach ($backupErrorHandlers as $handler) {
                set_error_handler($handler);
            }
        }

        $this->backupErrorHandlers = null;

        return $messages;
    }

    public function useBaseline(Baseline $baseline): void
    {
        $this->baseline = $baseline;
    }

    /**
     * @param DeprecationTriggers $deprecationTriggers
     */
    public function useDeprecationTriggers(array $deprecationTriggers): void
    {
        $this->deprecationTriggers = $deprecationTriggers;
    }

    public function addIssueTriggerResolver(IssueTriggerResolver $resolver): void
    {
        array_unshift($this->issueTriggerResolvers, $resolver);
    }

    public function addDeprecationFilter(DeprecationFilter $filter): void
    {
        $this->deprecationFilters[] = $filter;
    }

    public function enterTestCaseContext(string $className, string $methodName): void
    {
        $this->testCaseContext = $this->testCaseContext($className, $methodName);
    }

    public function leaveTestCaseContext(): void
    {
        $this->testCaseContext = null;
    }

    private function register(): void
    {
        assert(!$this->enabled);

        $previousErrorHandler = set_error_handler($this);

        if ($previousErrorHandler !== null) {
            $this->previousErrorHandler = $previousErrorHandler;
        }

        $this->enabled                     = true;
        $this->originalErrorReportingLevel = error_reporting();
    }

    private function maskErrorReportingLevel(): void
    {
        assert($this->originalErrorReportingLevel !== null);

        error_reporting($this->originalErrorReportingLevel & self::UNHANDLEABLE_LEVELS);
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
    private function triggerWithoutTest(bool $isUserland, string $errorString, ?string $errorFile = null): IssueTrigger
    {
        if (!$this->identifyIssueTrigger) {
            return IssueTrigger::from(null, null);
        }

        if (!$isUserland) {
            assert($errorFile !== null);

            return IssueTrigger::from(Code::PHP, $this->categorizeFileWithoutTest($errorFile));
        }

        $trace = $this->filteredStackTrace();

        return $this->triggerForUserlandDeprecationWithoutTest($errorString, $trace);
    }

    /**
     * @param null|non-empty-string $errorFile
     */
    private function trigger(TestMethod $test, bool $isUserland, string $errorString, ?string $errorFile = null): IssueTrigger
    {
        if (!$this->identifyIssueTrigger) {
            return IssueTrigger::from(null, null);
        }

        if (!$isUserland) {
            assert($errorFile !== null);

            return IssueTrigger::from(Code::PHP, $this->categorizeFile($errorFile, $test));
        }

        $trace = $this->filteredStackTrace();

        return $this->triggerForUserlandDeprecation($test, $errorString, $trace);
    }

    /**
     * @param list<StackFrame> $trace
     */
    private function triggerForUserlandDeprecation(TestMethod $test, string $message, array $trace): IssueTrigger
    {
        foreach ($this->issueTriggerResolvers as $resolver) {
            $result = $resolver->resolve($trace, $message);

            if ($result === null) {
                continue;
            }

            $callee = null;

            if ($result->hasCallee()) {
                $calleeFile = $result->callee();

                assert($calleeFile !== null);

                $callee = $this->categorizeFile($calleeFile, $test);
            }

            $caller = null;

            if ($result->hasCaller()) {
                $callerFile = $result->caller();

                assert($callerFile !== null);

                $caller = $this->categorizeFile($callerFile, $test);
            }

            return $this->issueTrigger($callee, $caller, $result);
        }

        // @codeCoverageIgnoreStart
        return IssueTrigger::from(null, null);
        // @codeCoverageIgnoreEnd
    }

    /**
     * PHPUnit calls the test method: the location of this call does not help
     * with finding the code that has to be changed and is not recorded.
     */
    private function issueTrigger(?Code $callee, ?Code $caller, Resolution $resolution): IssueTrigger
    {
        if ($caller === Code::PHPUnit) {
            return IssueTrigger::from($callee, $caller);
        }

        return IssueTrigger::from($callee, $caller, $resolution->caller(), $resolution->callerLine());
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
     * @param non-empty-string $file
     */
    private function categorizeFileWithoutTest(string $file): Code
    {
        if (SourceFilter::instance()->includes($file)) {
            return Code::FirstParty;
        }

        if ($this->excludeList->isExcluded($file)) {
            return Code::PHPUnit;
        }

        return Code::ThirdParty;
    }

    /**
     * @param list<StackFrame> $trace
     */
    private function triggerForUserlandDeprecationWithoutTest(string $message, array $trace): IssueTrigger
    {
        foreach ($this->issueTriggerResolvers as $resolver) {
            $result = $resolver->resolve($trace, $message);

            if ($result === null) {
                continue;
            }

            $callee = null;

            if ($result->hasCallee()) {
                $calleeFile = $result->callee();

                assert($calleeFile !== null);

                $callee = $this->categorizeFileWithoutTest($calleeFile);
            }

            $caller = null;

            if ($result->hasCaller()) {
                $callerFile = $result->caller();

                assert($callerFile !== null);

                $caller = $this->categorizeFileWithoutTest($callerFile);
            }

            return $this->issueTrigger($callee, $caller, $result);
        }

        // @codeCoverageIgnoreStart
        return IssueTrigger::from(null, null);
        // @codeCoverageIgnoreEnd
    }

    /**
     * @return list<StackFrame>
     */
    private function filteredStackTrace(): array
    {
        $ignoreArguments = count($this->issueTriggerResolvers) === 1;

        $trace = $this->errorStackTrace($ignoreArguments);

        $position = $this->deprecationTriggerFramePosition($trace);

        if ($position === null) {
            return $trace;
        }

        return array_values(array_slice($trace, $position));
    }

    /**
     * @return ?StackFrame
     */
    private function guessDeprecationFrame(): ?array
    {
        $trace = $this->errorStackTrace();

        $position = $this->deprecationTriggerFramePosition($trace);

        if ($position === null) {
            return null;
        }

        return $trace[$position] ?? null;
    }

    /**
     * Finds the frame of the outermost of the (consecutive) configured deprecation
     * trigger functions and methods that the deprecation was triggered through.
     *
     * The file and line of this frame point to the code that called into the
     * deprecation trigger, in other words the location where the deprecation
     * was actually triggered.
     *
     * @param list<StackFrame> $trace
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
     * @param StackFrame $frame
     */
    private function frameMatchesDeprecationTrigger(array $frame): bool
    {
        assert($this->deprecationTriggers !== null);

        if (
            array_any(
                $this->deprecationTriggers['functions'],
                /** @param non-empty-string $function */
                fn (string $function): bool => $this->frameIsFunction($frame, $function),
            )) {
            return true;
        }

        return array_any(
            $this->deprecationTriggers['methods'],
            /** @param DeprecationMethod $method */
            fn (array $method): bool => $this->frameIsMethod($frame, $method),
        );
    }

    /**
     * @param non-empty-string $errorFile
     * @param positive-int     $errorLine
     *
     * @return array{non-empty-string, positive-int}
     */
    private function applyDeprecationFrame(string $errorFile, int $errorLine): array
    {
        $deprecationFrame = $this->guessDeprecationFrame();

        if ($deprecationFrame === null) {
            return [$errorFile, $errorLine];
        }

        if (isset($deprecationFrame['file']) && $deprecationFrame['file'] !== '') {
            $errorFile = $deprecationFrame['file'];
        }

        if (isset($deprecationFrame['line']) && $deprecationFrame['line'] > 0) {
            $errorLine = $deprecationFrame['line'];
        }

        return [$errorFile, $errorLine];
    }

    /**
     * @return list<StackFrame>
     */
    private function errorStackTrace(bool $ignoreArgs = true): array
    {
        if ($ignoreArgs) {
            $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS);
        } else {
            $trace = debug_backtrace();
        }

        $i = 0;

        do {
            unset($trace[$i]);
        } while (self::class === ($trace[++$i]['class'] ?? null));

        return array_values($trace);
    }

    /**
     * @param StackFrame       $frame
     * @param non-empty-string $function
     */
    private function frameIsFunction(array $frame, string $function): bool
    {
        return !isset($frame['class']) && isset($frame['function']) && $frame['function'] === $function;
    }

    /**
     * @param StackFrame        $frame
     * @param DeprecationMethod $method
     */
    private function frameIsMethod(array $frame, array $method): bool
    {
        return isset($frame['class']) &&
            $frame['class'] === $method['className'] &&
            isset($frame['function']) &&
            $frame['function'] === $method['methodName'];
    }

    /**
     * @param non-empty-string $errorFile
     * @param positive-int     $errorLine
     *
     * @return non-empty-string
     */
    private function stackTrace(string $errorFile, int $errorLine): string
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

        if ($buffer === '') {
            // @codeCoverageIgnoreStart
            $buffer = sprintf("%s:%d\n", $errorFile, $errorLine);
            // @codeCoverageIgnoreEnd
        }

        return $buffer;
    }

    private function triggerTestCaseContextIssues(TestMethod $test): ?Throwable
    {
        $testCaseContext          = $this->testCaseContext($test->className(), $test->methodName());
        $testNotOnCallStack       = $this->testNotOnCallStack;
        $this->testNotOnCallStack = $test;

        try {
            foreach ($this->testCaseContextIssues[$testCaseContext] ?? [] as $issue) {
                [$errorNumber, $errorString, $errorFile, $errorLine, $errorReportingLevel] = $issue;

                $this->deferredIssueErrorReportingLevel = $errorReportingLevel;

                try {
                    $this->__invoke($errorNumber, $errorString, $errorFile, $errorLine);
                } catch (Throwable $t) {
                    /**
                     * A previously registered error handler may turn an issue that is
                     * being forwarded to it into an exception: the exception is control
                     * flow of the test the issue is attributed to and must not abort
                     * the test runner.
                     *
                     * @see https://github.com/sebastianbergmann/phpunit/issues/6831
                     */
                    return $t;
                } finally {
                    $this->deferredIssueErrorReportingLevel = null;
                }
            }
        } finally {
            $this->testNotOnCallStack = $testNotOnCallStack;
        }

        return null;
    }

    private function testCaseContext(string $className, string $methodName): string
    {
        return "{$className}::{$methodName}";
    }

    /**
     * @param list<non-empty-string> $messages
     *
     * @return list<callable>
     */
    private function activeErrorHandlers(array &$messages = []): array
    {
        $activeErrorHandlers = [];

        while (true) {
            $previousHandler = set_error_handler(static fn (): bool => false);

            restore_error_handler();

            if ($previousHandler === null) {
                break;
            }

            $activeErrorHandlers[] = $previousHandler;

            restore_error_handler();
        }

        $activeErrorHandlers      = array_reverse($activeErrorHandlers);
        $invalidErrorHandlerStack = false;

        foreach ($activeErrorHandlers as $handler) {
            if (!is_callable($handler)) {
                $invalidErrorHandlerStack = true;

                continue;
            }

            set_error_handler($handler);
        }

        if ($invalidErrorHandlerStack) {
            $messages[] = 'At least one error handler is not callable outside the scope it was registered in';
        }

        return $activeErrorHandlers;
    }

    /**
     * @param list<callable> $handlers
     *
     * @return list<callable>
     */
    private function handlersAboveSelf(array $handlers): array
    {
        $position = null;

        foreach ($handlers as $i => $handler) {
            if ($handler instanceof self) {
                $position = $i;

                break;
            }
        }

        if ($position === null) {
            return $handlers;
        }

        return array_slice($handlers, $position + 1);
    }

    /**
     * @param list<callable> $handlers
     */
    private function isOnStack(array $handlers): bool
    {
        foreach ($handlers as $handler) {
            if ($handler instanceof self) {
                return true;
            }
        }

        return false;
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

    private function deprecationIgnoredByFilter(string $message, string $file, int $line, IssueTrigger $trigger): bool
    {
        foreach ($this->deprecationFilters as $filter) {
            if ($filter->ignores($message, $file, $line, $trigger)) {
                return true;
            }
        }

        return false;
    }

    private function forwardToPreviousErrorHandler(int $errorNumber, string $errorString, string $errorFile, int $errorLine): bool
    {
        if ($this->previousErrorHandler === null || $this->forwardedError !== null) {
            return false;
        }

        /**
         * The previously registered error handler must observe the error reporting level
         * as it would be without PHPUnit's manipulation of it. The error reporting level
         * is only restored when it currently is the masked level configured by enable():
         * for errors suppressed using the @ operator it is the suppression mask set by
         * PHP and for errors triggered before enable() masked it (or after test code
         * changed it) it already is the level the previous error handler must observe.
         *
         * @see https://github.com/sebastianbergmann/phpunit/issues/6818
         */
        $errorReportingLevel = error_reporting();
        $restoreRequired     = false;

        if ($this->originalErrorReportingLevel !== null &&
            $errorReportingLevel === ($this->originalErrorReportingLevel & self::UNHANDLEABLE_LEVELS)) {
            error_reporting($this->originalErrorReportingLevel);

            $restoreRequired = true;
        }

        /**
         * An issue that was triggered in a test case context before the test case
         * was run is forwarded when the test case is prepared: the previously
         * registered error handler must observe the error reporting level that
         * was in effect when the error was triggered, for errors suppressed
         * using the @ operator this is the suppression mask set by PHP.
         *
         * @see https://github.com/sebastianbergmann/phpunit/issues/6831
         */
        if ($this->deferredIssueErrorReportingLevel !== null) {
            error_reporting($this->deferredIssueErrorReportingLevel);

            $restoreRequired = true;
        }

        $this->forwardedError = [$errorNumber, $errorString, $errorFile, $errorLine];

        try {
            return (bool) ($this->previousErrorHandler)($errorNumber, $errorString, $errorFile, $errorLine);
        } finally {
            $this->forwardedError = null;

            if ($restoreRequired) {
                error_reporting($errorReportingLevel);
            }
        }
    }

    private function forwardToPreviousNonTestCaseErrorHandler(int $errorNumber, string $errorString, string $errorFile, int $errorLine): void
    {
        if ($this->previousNonTestCaseErrorHandler === null || $this->forwardedError !== null) {
            return;
        }

        $this->forwardedError = [$errorNumber, $errorString, $errorFile, $errorLine];

        try {
            ($this->previousNonTestCaseErrorHandler)($errorNumber, $errorString, $errorFile, $errorLine);
        } finally {
            $this->forwardedError = null;
        }
    }
}
