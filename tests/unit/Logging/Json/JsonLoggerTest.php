<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\Logging\Json;

use const JSON_THROW_ON_ERROR;
use const PHP_EOL;
use function array_column;
use function json_decode;
use function str_ends_with;
use function str_repeat;
use function substr;
use function substr_count;
use DateTimeImmutable;
use Error;
use Exception;
use LogicException;
use PHPUnit\Event\AbstractEventTestCase;
use PHPUnit\Event\Code\ClassMethod;
use PHPUnit\Event\Code\ComparisonFailure;
use PHPUnit\Event\Code\IssueTrigger\Code;
use PHPUnit\Event\Code\IssueTrigger\IssueTrigger;
use PHPUnit\Event\Code\Phpt;
use PHPUnit\Event\Code\Test;
use PHPUnit\Event\Code\TestCollection;
use PHPUnit\Event\Code\TestDoxBuilder;
use PHPUnit\Event\Code\TestMethod;
use PHPUnit\Event\Code\Throwable;
use PHPUnit\Event\Code\ThrowableBuilder;
use PHPUnit\Event\Emitter;
use PHPUnit\Event\Facade;
use PHPUnit\Event\Test\BeforeFirstTestMethodErrored;
use PHPUnit\Event\Test\BeforeTestMethodErrored;
use PHPUnit\Event\Test\Errored;
use PHPUnit\Event\Test\Failed;
use PHPUnit\Event\Test\PhpunitDeprecationTriggered;
use PHPUnit\Event\Test\PhpunitNoticeTriggered;
use PHPUnit\Event\Test\PreparationStarted;
use PHPUnit\Event\Test\Skipped;
use PHPUnit\Event\TestData\DataFromDataProvider;
use PHPUnit\Event\TestData\TestDataCollection;
use PHPUnit\Event\TestRunner\ChildProcessErrored;
use PHPUnit\Event\TestRunner\ChildProcessFinished;
use PHPUnit\Event\TestRunner\ChildProcessReason;
use PHPUnit\Event\TestRunner\DeprecationTriggered as TestRunnerIssueDeprecationTriggered;
use PHPUnit\Event\TestRunner\ErrorTriggered as TestRunnerIssueErrorTriggered;
use PHPUnit\Event\TestRunner\NoticeTriggered as TestRunnerIssueNoticeTriggered;
use PHPUnit\Event\TestRunner\PhpDeprecationTriggered as TestRunnerIssuePhpDeprecationTriggered;
use PHPUnit\Event\TestRunner\PhpNoticeTriggered as TestRunnerIssuePhpNoticeTriggered;
use PHPUnit\Event\TestRunner\PhpunitDeprecationTriggered as TestRunnerDeprecationTriggered;
use PHPUnit\Event\TestRunner\PhpunitNoticeTriggered as TestRunnerNoticeTriggered;
use PHPUnit\Event\TestRunner\PhpWarningTriggered as TestRunnerIssuePhpWarningTriggered;
use PHPUnit\Event\TestRunner\TimeLimitExceeded;
use PHPUnit\Event\TestRunner\WarningTriggered as TestRunnerIssueWarningTriggered;
use PHPUnit\Event\TestSuite\Skipped as TestSuiteSkipped;
use PHPUnit\Event\TestSuite\TestSuiteForTestClass;
use PHPUnit\Event\TestSuite\TestSuiteWithName;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Medium;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Metadata\MetadataCollection;
use PHPUnit\Runner\Receipt\Invocation;
use PHPUnit\Runner\Receipt\IssueCounts;
use PHPUnit\Runner\Receipt\Outcome;
use PHPUnit\Runner\Receipt\OutcomeBuilder;
use PHPUnit\Runner\Receipt\Status;
use PHPUnit\Runner\Receipt\StopCondition;
use PHPUnit\TestRunner\TestResult\Issues\Issue;
use PHPUnit\TestRunner\TestResult\TestResult;
use PHPUnit\TextUI\CliArguments\Builder as CliBuilder;
use PHPUnit\TextUI\Configuration\Merger;
use PHPUnit\TextUI\FailurePolicy;
use PHPUnit\TextUI\Output\DetailsLimit;
use PHPUnit\TextUI\Output\Printer;
use PHPUnit\TextUI\XmlConfiguration\DefaultConfiguration;
use PHPUnit\Util\Filesystem;
use RuntimeException;

#[CoversClass(JsonLogger::class)]
#[UsesClass(FailurePolicy::class)]
#[UsesClass(DetailsLimit::class)]
#[UsesClass(Invocation::class)]
#[UsesClass(Outcome::class)]
#[UsesClass(Filesystem::class)]
#[UsesClass(OutcomeBuilder::class)]
#[UsesClass(IssueCounts::class)]
#[Medium]
#[Group('logging')]
#[Group('logging/json')]
final class JsonLoggerTest extends AbstractEventTestCase
{
    private string $output = '';

    public function testWritesDocumentAsSingleLine(): void
    {
        $this->logger([])->finish(
            $this->invocationWithNothingOptional(),
            $this->outcome(Status::Completed, 0),
            $this->testResult(),
            false,
        );

        $this->assertSame(1, substr_count($this->output, "\n"));
        $this->assertTrue(str_ends_with($this->output, PHP_EOL));
    }

    public function testWritesWhatWasRunAndHowTheTestRunEnded(): void
    {
        $this->logger([])->finish(
            $this->invocationWithNothingOptional(),
            $this->outcome(Status::Completed, 0, null, 0.0123),
            $this->testResult(),
            false,
        );

        $this->assertSame(
            [
                'schemaVersion' => 1,
                'invocation'    => [
                    'version'          => '13.5.0',
                    'php'              => '8.5.0',
                    'workingDirectory' => '/path/to/project',
                    'time'             => '2026-12-04T10:00:00.123456Z',
                    'arguments'        => [],
                    'bootstrap'        => [],
                    'extensions'       => [],
                ],
                'outcome' => [
                    'status'        => 'completed',
                    'shellExitCode' => 0,
                    'time'          => '2026-12-04T10:00:02.654321Z',
                    'duration'      => 0.012,
                ],
                'tests' => [
                    'selected'   => 0,
                    'run'        => 12,
                    'passed'     => 0,
                    'failed'     => 3,
                    'errored'    => 2,
                    'skipped'    => 4,
                    'incomplete' => 5,
                    'risky'      => 6,
                    'assertions' => 30,
                ],
                'observations' => [
                    [
                        'kind'     => 'no-tests',
                        'origin'   => 'test-runner',
                        'failsRun' => false,
                    ],
                ],
            ],
            $this->document(),
        );
    }

    public function testWritesEverythingThatIsKnownAboutWhatWasRun(): void
    {
        $this->logger([])->finish(
            $this->invocationWithEverythingOptional(),
            $this->outcome(Status::Completed, 0),
            $this->testResult(),
            false,
        );

        $this->assertSame(
            [
                'version'          => '13.5.0',
                'php'              => '8.5.0',
                'workingDirectory' => '/path/to/project',
                'time'             => '2026-12-04T10:00:00.123456Z',
                'phar'             => [
                    'path'   => '/path/to/phpunit.phar',
                    'sha256' => str_repeat('a', 64),
                ],
                'arguments'         => ['--log-json', 'build/result.json'],
                'configurationFile' => [
                    'path'   => 'phpunit.xml',
                    'sha256' => str_repeat('b', 64),
                ],
                'bootstrap'  => ['tests/bootstrap.php'],
                'extensions' => [
                    ['className' => 'Vendor\Extension\Bootstrap'],
                ],
            ],
            $this->section('invocation'),
        );
    }

    public function testWritesPharAndConfigurationFileWithoutChecksum(): void
    {
        $this->logger([])->finish(
            new Invocation(
                '13.5.0',
                '/path/to/phpunit.phar',
                null,
                '8.5.0',
                [],
                '/path/to/project',
                '/path/to/project/phpunit.xml',
                null,
                [],
                [],
                new DateTimeImmutable('2026-12-04T11:00:00.123456+01:00'),
            ),
            $this->outcome(Status::Completed, 0),
            $this->testResult(),
            false,
        );

        $invocation = $this->section('invocation');

        $this->assertSame(['path' => '/path/to/phpunit.phar'], $invocation['phar']);
        $this->assertSame(['path' => 'phpunit.xml'], $invocation['configurationFile']);
    }

    public function testNamesTheSettingThatStoppedTheTestRun(): void
    {
        $this->logger([])->finish(
            $this->invocationWithNothingOptional(),
            $this->outcome(Status::Stopped, 1, StopCondition::Failure),
            $this->testResult(),
            false,
        );

        $this->assertSame('failure', $this->section('outcome')['stoppedBy']);
    }

    public function testDoesNotNameSettingThatStoppedTheTestRunWhenTheTestRunWasNotStopped(): void
    {
        $this->logger([])->finish(
            $this->invocationWithNothingOptional(),
            $this->outcome(Status::Interrupted, 1),
            $this->testResult(),
            false,
        );

        $this->assertArrayNotHasKey('stoppedBy', $this->section('outcome'));
    }

    public function testEmptyTestSuiteFailsTestRunWhenConfigured(): void
    {
        $this->logger(['--fail-on-empty-test-suite'])->finish(
            $this->invocationWithNothingOptional(),
            $this->outcome(Status::Completed, 1),
            $this->testResult(),
            false,
        );

        $this->assertSame(
            [
                [
                    'kind'     => 'no-tests',
                    'origin'   => 'test-runner',
                    'failsRun' => true,
                ],
            ],
            $this->observations(),
        );
    }

    public function testEmptyTestSuiteDoesNotFailTestRunWhenNoTestCanBeAffectedByWhatChanged(): void
    {
        $this->logger(['--fail-on-empty-test-suite'])->finish(
            $this->invocationWithNothingOptional(),
            $this->outcome(Status::Completed, 0),
            $this->testResult(),
            true,
        );

        $this->assertSame(
            [
                [
                    'kind'     => 'no-tests',
                    'origin'   => 'test-runner',
                    'failsRun' => false,
                ],
            ],
            $this->observations(),
        );
    }

    public function testEmptyTestSuiteIsNotObservedForTestRunThatWasNotStarted(): void
    {
        $this->logger([])->finish(
            $this->invocationWithNothingOptional(),
            $this->outcome(Status::NotStarted, 1),
            $this->testResult(),
            false,
        );

        $this->assertSame([], $this->observations());
    }

    public function testExceededTimeLimitForTestRunAlwaysFailsTestRun(): void
    {
        $this->logger([])->finish(
            $this->invocationWithNothingOptional(),
            $this->outcome(Status::TimeLimitExceeded, 124),
            $this->testResult(timeLimitExceededEvent: new TimeLimitExceeded($this->telemetryInfo(), 60)),
            false,
        );

        $this->assertSame(
            [
                'kind'     => 'time-limit-exceeded',
                'origin'   => 'test-runner',
                'scope'    => 'test-run',
                'limit'    => 60,
                'failsRun' => true,
            ],
            $this->observations()[0],
        );
    }

    public function testWritesDocumentForTestRunThatWasNotStarted(): void
    {
        $this->logger([])->finishForTestRunThatWasNotStarted(
            $this->invocationWithNothingOptional(),
            $this->outcomeOfTestRunThatWasNotStarted(),
            'Cannot open bootstrap script "bootstrap.php"',
            'bootstrap',
        );

        $this->assertSame(
            [
                'status'        => 'not-started',
                'shellExitCode' => 2,
                'time'          => '2026-12-04T10:00:02.654321Z',
                'duration'      => 0.0,
            ],
            $this->section('outcome'),
        );

        $this->assertSame(
            [
                'selected'   => 0,
                'run'        => 0,
                'passed'     => 0,
                'failed'     => 0,
                'errored'    => 0,
                'skipped'    => 0,
                'incomplete' => 0,
                'risky'      => 0,
                'assertions' => 0,
            ],
            $this->section('tests'),
        );

        $this->assertSame(
            [
                [
                    'kind'     => 'error',
                    'origin'   => 'test-runner',
                    'phase'    => 'bootstrap',
                    'failsRun' => true,
                    'message'  => 'Cannot open bootstrap script "bootstrap.php"',
                ],
            ],
            $this->observations(),
        );
    }

    public function testWritesDocumentForTestRunThatWasNotStartedInUnknownPhase(): void
    {
        $this->logger([])->finishForTestRunThatWasNotStarted(
            $this->invocationWithNothingOptional(),
            $this->outcomeOfTestRunThatWasNotStarted(),
            'message',
            null,
        );

        $this->assertArrayNotHasKey('phase', $this->observations()[0]);
    }

    public function testWritesIssuesTriggeredByTests(): void
    {
        $test = $this->testValueObject();

        $deprecation = Issue::from('first.php', 1, 'self and unknown', $test, null, IssueTrigger::from(Code::FirstParty, Code::FirstParty));
        $deprecation->triggeredBy($test, IssueTrigger::from(null, null));

        $this->logger(['--fail-on-notice', '--fail-on-self-deprecation', '--fail-on-phpunit-notice'])->finish(
            $this->invocationWithNothingOptional(),
            $this->outcome(Status::Completed, 1),
            $this->testResult(
                testTriggeredPhpunitDeprecationEvents: ['FooTest::testBar' => [new PhpunitDeprecationTriggered($this->telemetryInfo(), $test, 'PHPUnit deprecation')]],
                testTriggeredPhpunitNoticeEvents: ['FooTest::testBar' => [new PhpunitNoticeTriggered($this->telemetryInfo(), $test, 'PHPUnit notice')]],
                deprecations: [
                    $deprecation,
                    Issue::from('third.php', 2, 'direct', $test, null, IssueTrigger::from(Code::ThirdParty, Code::FirstParty)),
                ],
                notices: [Issue::from('first.php', 3, 'notice', $test)],
                warnings: [Issue::from('first.php', 4, 'warning', $test)],
                phpNotices: [Issue::from('first.php', 5, 'PHP notice', $test)],
                numberOfTests: 1,
            ),
            false,
        );

        $this->assertSame(
            [
                [
                    'kind'     => 'deprecation',
                    'origin'   => 'test',
                    'failsRun' => true,
                    'triggers' => ['self', 'unknown'],
                    'count'    => 2,
                    'tests'    => ['FooTest::testBar'],
                    'message'  => 'self and unknown',
                    'file'     => 'first.php',
                    'line'     => 1,
                ],
                [
                    'kind'     => 'deprecation',
                    'origin'   => 'test',
                    'failsRun' => false,
                    'triggers' => ['direct'],
                    'count'    => 1,
                    'tests'    => ['FooTest::testBar'],
                    'message'  => 'direct',
                    'file'     => 'third.php',
                    'line'     => 2,
                ],
                [
                    'kind'     => 'notice',
                    'origin'   => 'test',
                    'failsRun' => true,
                    'count'    => 1,
                    'tests'    => ['FooTest::testBar'],
                    'message'  => 'notice',
                    'file'     => 'first.php',
                    'line'     => 3,
                ],
                [
                    'kind'     => 'php-notice',
                    'origin'   => 'test',
                    'failsRun' => true,
                    'count'    => 1,
                    'tests'    => ['FooTest::testBar'],
                    'message'  => 'PHP notice',
                    'file'     => 'first.php',
                    'line'     => 5,
                ],
                [
                    'kind'     => 'warning',
                    'origin'   => 'test',
                    'failsRun' => false,
                    'count'    => 1,
                    'tests'    => ['FooTest::testBar'],
                    'message'  => 'warning',
                    'file'     => 'first.php',
                    'line'     => 4,
                ],
                [
                    'kind'     => 'phpunit-deprecation',
                    'origin'   => 'test',
                    'failsRun' => false,
                    'test'     => [
                        'id'   => 'FooTest::testBar',
                        'file' => 'FooTest.php',
                        'line' => 1,
                    ],
                    'message' => 'PHPUnit deprecation',
                ],
                [
                    'kind'     => 'phpunit-notice',
                    'origin'   => 'test',
                    'failsRun' => true,
                    'test'     => [
                        'id'   => 'FooTest::testBar',
                        'file' => 'FooTest.php',
                        'line' => 1,
                    ],
                    'message' => 'PHPUnit notice',
                ],
            ],
            $this->observations(),
        );
    }

    public function testWritesIssuesTriggeredByTestRunner(): void
    {
        $info = $this->telemetryInfo();

        $this->logger(['--fail-on-indirect-deprecation', '--fail-on-phpunit-deprecation'])->finish(
            $this->invocationWithNothingOptional(),
            $this->outcome(Status::Completed, 2),
            $this->testResult(
                testRunnerTriggeredDeprecationEvents: [new TestRunnerDeprecationTriggered($info, 'PHPUnit deprecation')],
                testRunnerTriggeredNoticeEvents: [new TestRunnerNoticeTriggered($info, 'PHPUnit notice')],
                testRunnerTriggeredIssueDeprecationEvents: [
                    new TestRunnerIssueDeprecationTriggered($info, 'indirect', 'bootstrap.php', 1, false, false, false, IssueTrigger::from(Code::ThirdParty, Code::ThirdParty), ''),
                    new TestRunnerIssueDeprecationTriggered($info, 'self', 'bootstrap.php', 8, false, false, false, IssueTrigger::from(Code::FirstParty, Code::FirstParty), ''),
                    new TestRunnerIssueDeprecationTriggered($info, 'direct', 'bootstrap.php', 9, false, false, false, IssueTrigger::from(Code::ThirdParty, Code::FirstParty), ''),
                ],
                testRunnerTriggeredIssueErrorEvents: [new TestRunnerIssueErrorTriggered($info, 'error', 'bootstrap.php', 2, false)],
                testRunnerTriggeredIssueNoticeEvents: [new TestRunnerIssueNoticeTriggered($info, 'notice', 'bootstrap.php', 3, false, false)],
                testRunnerTriggeredIssuePhpDeprecationEvents: [new TestRunnerIssuePhpDeprecationTriggered($info, 'unknown', 'bootstrap.php', 4, false, false, false, IssueTrigger::from(null, null))],
                testRunnerTriggeredIssuePhpNoticeEvents: [new TestRunnerIssuePhpNoticeTriggered($info, 'PHP notice', 'bootstrap.php', 5, false, false)],
                testRunnerTriggeredIssuePhpWarningEvents: [new TestRunnerIssuePhpWarningTriggered($info, 'PHP warning', 'bootstrap.php', 6, false, false)],
                testRunnerTriggeredIssueWarningEvents: [new TestRunnerIssueWarningTriggered($info, 'warning', 'bootstrap.php', 7, false, false)],
            ),
            false,
        );

        $observations = $this->observations();

        $this->assertSame(
            [
                'no-tests',
                'phpunit-deprecation',
                'phpunit-notice',
                'triggered-error',
                'deprecation',
                'deprecation',
                'deprecation',
                'php-deprecation',
                'notice',
                'php-notice',
                'warning',
                'php-warning',
            ],
            array_column($observations, 'kind'),
        );

        $this->assertSame(
            [false, true, false, true, true, false, false, false, false, false, false, false],
            array_column($observations, 'failsRun'),
        );

        $this->assertSame(
            [
                'kind'     => 'phpunit-deprecation',
                'origin'   => 'test-runner',
                'failsRun' => true,
                'message'  => 'PHPUnit deprecation',
            ],
            $observations[1],
        );

        $this->assertSame(
            [
                'kind'     => 'deprecation',
                'origin'   => 'test-runner',
                'failsRun' => true,
                'triggers' => ['indirect'],
                'message'  => 'indirect',
                'file'     => 'bootstrap.php',
                'line'     => 1,
            ],
            $observations[4],
        );

        $this->assertSame(['self'], $observations[5]['triggers']);
        $this->assertSame(['direct'], $observations[6]['triggers']);
        $this->assertSame(['unknown'], $observations[7]['triggers']);
        $this->assertArrayNotHasKey('triggers', $observations[8]);
    }

    public function testWritesDocumentOnlyOnce(): void
    {
        $logger = $this->logger([]);

        $logger->finish(
            $this->invocationWithNothingOptional(),
            $this->outcome(Status::Completed, 0),
            $this->testResult(),
            false,
        );

        $logger->finish(
            $this->invocationWithNothingOptional(),
            $this->outcome(Status::Completed, 0),
            $this->testResult(),
            false,
        );

        $logger->finishForTestRunThatWasNotStarted(
            $this->invocationWithNothingOptional(),
            $this->outcomeOfTestRunThatWasNotStarted(),
            'message',
            null,
        );

        $this->assertSame(1, substr_count($this->output, "\n"));
    }

    public function testDoesNotListTestSuiteThatIsSkippedAndThatIsNotForTestClass(): void
    {
        $logger = $this->logger([]);

        $logger->testSuiteSkipped(
            new TestSuiteSkipped(
                $this->telemetryInfo(),
                new TestSuiteWithName('test suite', 5, TestCollection::fromArray([])),
                'message',
            ),
        );

        $this->assertSame(['no-tests'], $this->kindsOfObservationsAfterFinishing($logger));
    }

    public function testIgnoresChildProcessThatDoesNotRunTestInIsolation(): void
    {
        $logger = $this->logger([]);
        $info   = $this->telemetryInfo();

        $logger->childProcessFinished(new ChildProcessFinished($info, ChildProcessReason::PhptTest, '', 'message', 1, null));
        $logger->childProcessErrored(new ChildProcessErrored($info, ChildProcessReason::PhptTest, 'message', 1, null));

        $this->assertSame(['no-tests'], $this->kindsOfObservationsAfterFinishing($logger));
    }

    public function testIgnoresChildProcessThatEndedTheWayItShould(): void
    {
        $logger = $this->logger([]);

        $logger->childProcessFinished(
            new ChildProcessFinished($this->telemetryInfo(), ChildProcessReason::TestRequiringProcessIsolation, '', '', 0, null),
        );

        $this->assertSame(['no-tests'], $this->kindsOfObservationsAfterFinishing($logger));
    }

    public function testAttachesHowChildProcessEndedToErrorsAndFailuresOnly(): void
    {
        $logger = $this->logger([]);
        $info   = $this->telemetryInfo();
        $test   = $this->testValueObject();

        $logger->testPreparationStarted(new PreparationStarted($info, $test));
        $logger->childProcessFinished(new ChildProcessFinished($info, ChildProcessReason::TestRequiringProcessIsolation, '', '', null, 9));
        $logger->childProcessErrored(new ChildProcessErrored($info, ChildProcessReason::TestRequiringProcessIsolation, 'message', null, 9));
        $logger->testSkipped(new Skipped($info, $test, 'message'));
        $logger->testErrored(new Errored($info, $test, ThrowableBuilder::from(new Exception('message'))));
        $logger->testFinished();

        $logger->finish(
            $this->invocationWithNothingOptional(),
            $this->outcome(Status::Completed, 2),
            $this->testResult(numberOfTests: 1),
            false,
        );

        $observations = $this->observations();

        $this->assertSame(['skipped', 'error'], array_column($observations, 'kind'));
        $this->assertArrayNotHasKey('childProcess', $observations[0]);

        $this->assertSame(
            [
                'exitCode'     => null,
                'signal'       => 9,
                'usableResult' => false,
                'stderr'       => false,
            ],
            $observations[1]['childProcess'],
        );
    }

    public function testKnowsThatResultCannotBeUsedWhenThisIsReportedBeforeChildProcessFinished(): void
    {
        $logger = $this->logger([]);
        $info   = $this->telemetryInfo();
        $test   = $this->testValueObject();

        $logger->testPreparationStarted(new PreparationStarted($info, $test));
        $logger->childProcessErrored(new ChildProcessErrored($info, ChildProcessReason::TestRequiringProcessIsolation, 'message', 0, null));
        $logger->childProcessFinished(new ChildProcessFinished($info, ChildProcessReason::TestRequiringProcessIsolation, '', '', 0, null));
        $logger->testErrored(new Errored($info, $test, ThrowableBuilder::from(new Exception('message'))));

        // the next test is started without the test having been finished
        $logger->testPreparationStarted(new PreparationStarted($info, $test));

        $logger->finish(
            $this->invocationWithNothingOptional(),
            $this->outcome(Status::Completed, 2),
            $this->testResult(numberOfTests: 1),
            false,
        );

        $this->assertSame(
            [
                'exitCode'     => 0,
                'signal'       => null,
                'usableResult' => false,
                'stderr'       => false,
            ],
            $this->observations()[0]['childProcess'],
        );
    }

    public function testListsChildProcessThatEndedAbnormallyForTestThatDidNotFailOrError(): void
    {
        $logger = $this->logger([]);
        $info   = $this->telemetryInfo();
        $test   = $this->testValueObject();

        $logger->testPreparationStarted(new PreparationStarted($info, $test));
        $logger->childProcessFinished(new ChildProcessFinished($info, ChildProcessReason::TestRequiringProcessIsolation, '', '', 3, null));
        $logger->testFinished();

        $logger->finish(
            $this->invocationWithNothingOptional(),
            $this->outcome(Status::Completed, 0),
            $this->testResult(numberOfTests: 1),
            false,
        );

        $this->assertSame(
            [
                [
                    'kind'     => 'child-process-ended-abnormally',
                    'origin'   => 'test',
                    'failsRun' => false,
                    'test'     => [
                        'id'   => 'FooTest::testBar',
                        'file' => 'FooTest.php',
                        'line' => 1,
                    ],
                    'childProcess' => [
                        'exitCode'     => 3,
                        'signal'       => null,
                        'usableResult' => true,
                        'stderr'       => false,
                    ],
                ],
            ],
            $this->observations(),
        );
    }

    public function testListsChildProcessThatEndedAbnormallyWithoutTestWhenTestIsNotKnown(): void
    {
        $logger = $this->logger([]);

        $logger->childProcessFinished(
            new ChildProcessFinished($this->telemetryInfo(), ChildProcessReason::TestRequiringProcessIsolation, '', '', null, 15),
        );

        $logger->finish(
            $this->invocationWithNothingOptional(),
            $this->outcome(Status::Completed, 0),
            $this->testResult(numberOfTests: 1),
            false,
        );

        $this->assertSame(
            [
                [
                    'kind'         => 'child-process-ended-abnormally',
                    'origin'       => 'test',
                    'failsRun'     => false,
                    'childProcess' => [
                        'exitCode'     => null,
                        'signal'       => 15,
                        'usableResult' => true,
                        'stderr'       => false,
                    ],
                ],
            ],
            $this->observations(),
        );
    }

    public function testLimitsDetailsOfDocumentThatIsWrittenToOutputAndRecordsHowLongTheyWere(): void
    {
        $output = $this->bufferingPrinter();
        $logger = new JsonLogger(new Facade, null, $output, new DetailsLimit(10), $this->failurePolicy());
        $info   = $this->telemetryInfo();
        $test   = $this->testValueObject();

        $logger->testFailed(
            new Failed(
                $info,
                $test,
                new Throwable(
                    'PHPUnit\\Framework\\ExpectationFailedException',
                    'message that is long',
                    'message that is long',
                    "FooTest.php:1\nFoo.php:2\nBar.php:3\n",
                    null,
                    false,
                ),
                new ComparisonFailure('expected', 'actual', 'diff that is long'),
            ),
        );

        $logger->testErrored(
            new Errored(
                $info,
                $test,
                new Throwable(
                    'RuntimeException',
                    'äöüäöüäöüäöü',
                    'RuntimeException: äöüäöüäöüäöü',
                    "FooTest.php:1\n",
                    new Throwable(
                        'LogicException',
                        'previous message that is long',
                        'LogicException: previous message that is long',
                        "Foo.php:2\n",
                        new Throwable(
                            'LogicException',
                            'short',
                            'LogicException: short',
                            "Bar.php:3\n",
                            null,
                            false,
                        ),
                        false,
                    ),
                    false,
                ),
            ),
        );

        $logger->finish(
            $this->invocationWithNothingOptional(),
            $this->outcome(Status::Completed, 2),
            $this->testResult(numberOfTests: 2),
            false,
        );

        /* @noinspection PhpPossiblePolymorphicInvocationInspection */
        $observations = $this->observationsOf($this->decode($output->buffer()));

        $this->assertSame('message th', $observations[0]['message']);
        $this->assertSame('diff that ', $observations[0]['diff']);
        $this->assertSame(['FooTest.php:1'], $observations[0]['trace']);
        $this->assertSame('FooTest.php', $observations[0]['file']);
        $this->assertSame(1, $observations[0]['line']);

        $this->assertSame(
            [
                'message' => 20,
                'diff'    => 17,
                'trace'   => 3,
            ],
            $observations[0]['truncated'],
        );

        $this->assertSame('äöüäöüäöüä', $observations[1]['message']);
        $this->assertSame(['FooTest.php:1'], $observations[1]['trace']);
        $this->assertSame(['message' => 12], $observations[1]['truncated']);

        $this->assertSame(
            [
                [
                    'class'     => 'LogicException',
                    'message'   => 'previous m',
                    'truncated' => ['message' => 29],
                ],
                [
                    'class'   => 'LogicException',
                    'message' => 'short',
                ],
            ],
            $this->sectionOf($observations[1], 'throwable')['previous'],
        );
    }

    public function testDoesNotRecordThatDetailsWereLimitedWhenTheyAreNotLongerThanTheLimit(): void
    {
        $output = $this->bufferingPrinter();
        $logger = new JsonLogger(new Facade, null, $output, new DetailsLimit(100), $this->failurePolicy());

        $logger->testFailed(
            new Failed(
                $this->telemetryInfo(),
                $this->testValueObject(),
                new Throwable(
                    'PHPUnit\\Framework\\ExpectationFailedException',
                    'message',
                    'message',
                    "FooTest.php:1\nFoo.php:2\n",
                    null,
                    false,
                ),
                new ComparisonFailure('expected', 'actual', 'diff'),
            ),
        );

        $logger->finish(
            $this->invocationWithNothingOptional(),
            $this->outcome(Status::Completed, 1),
            $this->testResult(numberOfTests: 1),
            false,
        );

        /* @noinspection PhpPossiblePolymorphicInvocationInspection */
        $observation = $this->observationsOf($this->decode($output->buffer()))[0];

        $this->assertSame('message', $observation['message']);
        $this->assertSame('diff', $observation['diff']);
        $this->assertSame(['FooTest.php:1', 'Foo.php:2'], $observation['trace']);
        $this->assertArrayNotHasKey('truncated', $observation);
    }

    public function testDoesNotLimitDetailsOfDocumentThatIsWrittenToLogfile(): void
    {
        $logfile = $this->bufferingPrinter();
        $output  = $this->bufferingPrinter();
        $logger  = new JsonLogger(new Facade, $logfile, $output, new DetailsLimit(10), $this->failurePolicy());

        $logger->testErrored(
            new Errored(
                $this->telemetryInfo(),
                $this->testValueObject(),
                new Throwable(
                    'RuntimeException',
                    'message that is long',
                    'RuntimeException: message that is long',
                    "FooTest.php:1\nFoo.php:2\n",
                    null,
                    false,
                ),
            ),
        );

        $logger->finish(
            $this->invocationWithNothingOptional(),
            $this->outcome(Status::Completed, 2),
            $this->testResult(numberOfTests: 1),
            false,
        );

        /* @noinspection PhpPossiblePolymorphicInvocationInspection */
        $complete = $this->observationsOf($this->decode($logfile->buffer()))[0];

        /* @noinspection PhpPossiblePolymorphicInvocationInspection */
        $limited = $this->observationsOf($this->decode($output->buffer()))[0];

        $this->assertSame('message that is long', $complete['message']);
        $this->assertSame(['FooTest.php:1', 'Foo.php:2'], $complete['trace']);
        $this->assertArrayNotHasKey('truncated', $complete);

        $this->assertSame('message th', $limited['message']);
        $this->assertSame(['FooTest.php:1'], $limited['trace']);
        $this->assertSame(['message' => 20, 'trace' => 2], $limited['truncated']);
    }

    public function testDoesNotLimitDetailsOfDocumentThatIsWrittenToOutputWhenThereIsNoLimit(): void
    {
        $output = $this->bufferingPrinter();
        $logger = new JsonLogger(new Facade, null, $output, null, $this->failurePolicy());

        $logger->finishForTestRunThatWasNotStarted(
            $this->invocationWithNothingOptional(),
            $this->outcomeOfTestRunThatWasNotStarted(),
            'message that is long',
            null,
        );

        /* @noinspection PhpPossiblePolymorphicInvocationInspection */
        $observation = $this->observationsOf($this->decode($output->buffer()))[0];

        $this->assertSame('message that is long', $observation['message']);
        $this->assertArrayNotHasKey('truncated', $observation);
    }

    public function testLimitsDetailsOfDocumentForTestRunThatWasNotStarted(): void
    {
        $output = $this->bufferingPrinter();
        $logger = new JsonLogger(new Facade, null, $output, new DetailsLimit(10), $this->failurePolicy());

        $logger->finishForTestRunThatWasNotStarted(
            $this->invocationWithNothingOptional(),
            $this->outcomeOfTestRunThatWasNotStarted(),
            'message that is long',
            null,
        );

        /* @noinspection PhpPossiblePolymorphicInvocationInspection */
        $observation = $this->observationsOf($this->decode($output->buffer()))[0];

        $this->assertSame('message th', $observation['message']);
        $this->assertSame(['message' => 20], $observation['truncated']);
    }

    public function testListsWhatIsObservedInTheSameWayForMoreThanOneTestOnce(): void
    {
        $output = $this->bufferingPrinter();
        $logger = new JsonLogger(new Facade, null, $output, null, $this->failurePolicy());

        $logger->testFailed($this->failed($this->testMethodWithDataSet('testOne', 0), 'message'));
        $logger->testFailed($this->failed($this->testMethodWithDataSet('testOne', 1), 'another message'));
        $logger->testFailed($this->failed($this->testMethodWithDataSet('testOne', 2), 'message'));
        $logger->testFailed($this->failed($this->testMethodWithDataSet('testTwo', 0), 'message'));
        $logger->testFailed($this->failed($this->testMethodWithDataSet('testOne', 'name'), 'message'));

        $logger->finish(
            $this->invocationWithNothingOptional(),
            $this->outcome(Status::Completed, 1),
            $this->testResult(numberOfTests: 5),
            false,
        );

        /* @noinspection PhpPossiblePolymorphicInvocationInspection */
        $observations = $this->observationsOf($this->decode($output->buffer()));

        $this->assertCount(2, $observations);

        $this->assertSame(
            [
                'kind'     => 'failure',
                'origin'   => 'test',
                'failsRun' => true,
                'test'     => [
                    'id'   => 'FooTest::testOne#0',
                    'file' => 'FooTest.php',
                    'line' => 1,
                ],
                'count' => 4,
                'tests' => [
                    'FooTest::testOne#0',
                    'FooTest::testOne#2',
                    'FooTest::testTwo#0',
                    'FooTest::testOne#name',
                ],
                'throwable' => [
                    'class' => 'PHPUnit\Framework\ExpectationFailedException',
                    'type'  => 'assertion',
                ],
                'message' => 'message',
                'file'    => 'FooTest.php',
                'line'    => 1,
                'trace'   => ['FooTest.php:1'],
            ],
            $observations[0],
        );

        $this->assertSame('FooTest::testOne#1', $this->sectionOf($observations[1], 'test')['id']);
        $this->assertSame('another message', $observations[1]['message']);
        $this->assertArrayNotHasKey('count', $observations[1]);
        $this->assertArrayNotHasKey('tests', $observations[1]);
    }

    public function testCountsWhatIsObservedInTheSameWayMoreThanOnceForTheSameTest(): void
    {
        $output = $this->bufferingPrinter();
        $logger = new JsonLogger(new Facade, null, $output, null, $this->failurePolicy());
        $test   = $this->testValueObject();

        $logger->testSkipped(new Skipped($this->telemetryInfo(), $test, 'message'));
        $logger->testSkipped(new Skipped($this->telemetryInfo(), $test, 'message'));

        $logger->finish(
            $this->invocationWithNothingOptional(),
            $this->outcome(Status::Completed, 0),
            $this->testResult(numberOfTests: 1),
            false,
        );

        /* @noinspection PhpPossiblePolymorphicInvocationInspection */
        $observations = $this->observationsOf($this->decode($output->buffer()));

        $this->assertCount(1, $observations);
        $this->assertSame(2, $observations[0]['count']);
        $this->assertSame(['FooTest::testBar'], $observations[0]['tests']);
    }

    public function testDoesNotListDifferentKindsOfObservationsForTestsOfTheSameTestMethodOnce(): void
    {
        $output = $this->bufferingPrinter();
        $logger = new JsonLogger(new Facade, null, $output, null, $this->failurePolicy());

        $logger->testFailed($this->failed($this->testMethodWithDataSet('testOne', 0), 'message'));
        $logger->testSkipped(new Skipped($this->telemetryInfo(), $this->testMethodWithDataSet('testOne', 1), 'message'));

        $logger->finish(
            $this->invocationWithNothingOptional(),
            $this->outcome(Status::Completed, 1),
            $this->testResult(numberOfTests: 2),
            false,
        );

        /* @noinspection PhpPossiblePolymorphicInvocationInspection */
        $observations = $this->observationsOf($this->decode($output->buffer()));

        $this->assertSame(['failure', 'skipped'], array_column($observations, 'kind'));
        $this->assertArrayNotHasKey('count', $observations[0]);
        $this->assertArrayNotHasKey('count', $observations[1]);
    }

    public function testListsWhatIsObservedInTheSameWayForTestsThatAreNotTestMethodsOnce(): void
    {
        $output = $this->bufferingPrinter();
        $logger = new JsonLogger(new Facade, null, $output, null, $this->failurePolicy());

        $logger->testFailed($this->failed(new Phpt('one.phpt'), 'message'));
        $logger->testFailed($this->failed(new Phpt('two.phpt'), 'message'));

        $logger->finish(
            $this->invocationWithNothingOptional(),
            $this->outcome(Status::Completed, 1),
            $this->testResult(numberOfTests: 2),
            false,
        );

        /* @noinspection PhpPossiblePolymorphicInvocationInspection */
        $observations = $this->observationsOf($this->decode($output->buffer()));

        $this->assertCount(1, $observations);
        $this->assertSame(['id' => 'one.phpt', 'file' => 'one.phpt'], $observations[0]['test']);
        $this->assertSame(2, $observations[0]['count']);
        $this->assertSame(['one.phpt', 'two.phpt'], $observations[0]['tests']);
    }

    public function testDoesNotListObservationsThatDifferInTheirStackTraceOnce(): void
    {
        $output = $this->bufferingPrinter();
        $logger = new JsonLogger(new Facade, null, $output, null, $this->failurePolicy());

        foreach (['FooTest.php:10', 'FooTest.php:20'] as $frame) {
            $logger->testFailed(
                new Failed(
                    $this->telemetryInfo(),
                    $this->testValueObject(),
                    new Throwable(
                        'PHPUnit\Framework\ExpectationFailedException',
                        'message',
                        'message',
                        $frame . "\n",
                        null,
                        false,
                    ),
                    null,
                ),
            );
        }

        $logger->finish(
            $this->invocationWithNothingOptional(),
            $this->outcome(Status::Completed, 1),
            $this->testResult(numberOfTests: 2),
            false,
        );

        /* @noinspection PhpPossiblePolymorphicInvocationInspection */
        $observations = $this->observationsOf($this->decode($output->buffer()));

        $this->assertCount(2, $observations);
        $this->assertArrayNotHasKey('count', $observations[0]);
        $this->assertArrayNotHasKey('count', $observations[1]);
    }

    public function testComparesDetailsBeforeTheyAreLimited(): void
    {
        $logfile = $this->bufferingPrinter();
        $output  = $this->bufferingPrinter();
        $logger  = new JsonLogger(new Facade, $logfile, $output, new DetailsLimit(10), $this->failurePolicy());

        $logger->testFailed($this->failed($this->testMethodWithDataSet('testOne', 0), 'message that is long'));
        $logger->testFailed($this->failed($this->testMethodWithDataSet('testOne', 1), 'message that is long'));
        $logger->testFailed($this->failed($this->testMethodWithDataSet('testOne', 2), 'message that is longer'));

        $logger->finish(
            $this->invocationWithNothingOptional(),
            $this->outcome(Status::Completed, 1),
            $this->testResult(numberOfTests: 3),
            false,
        );

        /* @noinspection PhpPossiblePolymorphicInvocationInspection */
        $complete = $this->observationsOf($this->decode($logfile->buffer()));

        /* @noinspection PhpPossiblePolymorphicInvocationInspection */
        $limited = $this->observationsOf($this->decode($output->buffer()));

        $this->assertCount(2, $complete);
        $this->assertSame(2, $complete[0]['count']);
        $this->assertSame('message that is long', $complete[0]['message']);
        $this->assertSame('message that is longer', $complete[1]['message']);

        $this->assertCount(2, $limited);
        $this->assertSame(2, $limited[0]['count']);
        $this->assertSame(['FooTest::testOne#0', 'FooTest::testOne#1'], $limited[0]['tests']);
        $this->assertSame('message th', $limited[0]['message']);
        $this->assertSame(['message' => 20], $limited[0]['truncated']);
        $this->assertSame('message th', $limited[1]['message']);
        $this->assertSame(['message' => 22], $limited[1]['truncated']);
        $this->assertArrayNotHasKey('count', $limited[1]);
    }

    public function testNamesClassThatDeclaresHookMethod(): void
    {
        $output = $this->bufferingPrinter();
        $logger = new JsonLogger(new Facade, null, $output, null, $this->failurePolicy());

        $logger->hookMethodForTestFailedOrErrored(
            'before-test-method',
            new BeforeTestMethodErrored(
                $this->telemetryInfo(),
                $this->testValueObject(),
                new ClassMethod(self::class, 'setUp'),
                ThrowableBuilder::from(new Exception('message')),
            ),
        );

        $logger->finish(
            $this->invocationWithNothingOptional(),
            $this->outcome(Status::Completed, 2),
            $this->testResult(numberOfTests: 1),
            false,
        );

        /* @noinspection PhpPossiblePolymorphicInvocationInspection */
        $observations = $this->observationsOf($this->decode($output->buffer()));

        $this->assertSame(TestCase::class . '::setUp', $observations[0]['hookMethod']);
    }

    public function testNamesHookMethodAsItWasReportedWhenItCannotBeFound(): void
    {
        $output = $this->bufferingPrinter();
        $logger = new JsonLogger(new Facade, null, $output, null, $this->failurePolicy());

        $logger->hookMethodForTestFailedOrErrored(
            'before-test-method',
            new BeforeTestMethodErrored(
                $this->telemetryInfo(),
                $this->testValueObject(),
                new ClassMethod('FooTest', 'setUp'),
                ThrowableBuilder::from(new Exception('message')),
            ),
        );

        $logger->finish(
            $this->invocationWithNothingOptional(),
            $this->outcome(Status::Completed, 2),
            $this->testResult(numberOfTests: 1),
            false,
        );

        /* @noinspection PhpPossiblePolymorphicInvocationInspection */
        $observations = $this->observationsOf($this->decode($output->buffer()));

        $this->assertSame('FooTest::setUp', $observations[0]['hookMethod']);
    }

    public function testListsExceptionThatInheritedHookMethodRaisesForTestsOfDifferentTestClassesOnce(): void
    {
        $output    = $this->bufferingPrinter();
        $logger    = new JsonLogger(new Facade, null, $output, null, $this->failurePolicy());
        $throwable = new Throwable('RuntimeException', 'message', 'RuntimeException: message', "TestCase.php:1\n", null, false);

        foreach (['FooTest', 'BarTest'] as $className) {
            $logger->hookMethodForTestFailedOrErrored(
                'before-test-method',
                new BeforeTestMethodErrored(
                    $this->telemetryInfo(),
                    new TestMethod(
                        $className,
                        'testOne',
                        $className . '.php',
                        1,
                        TestDoxBuilder::fromClassNameAndMethodName($className, 'testOne'),
                        MetadataCollection::fromArray([]),
                        TestDataCollection::fromArray([]),
                    ),
                    new ClassMethod(self::class, 'setUp'),
                    $throwable,
                ),
            );
        }

        $logger->finish(
            $this->invocationWithNothingOptional(),
            $this->outcome(Status::Completed, 2),
            $this->testResult(numberOfTests: 2),
            false,
        );

        /* @noinspection PhpPossiblePolymorphicInvocationInspection */
        $observations = $this->observationsOf($this->decode($output->buffer()));

        $this->assertCount(1, $observations);
        $this->assertSame(TestCase::class . '::setUp', $observations[0]['hookMethod']);
        $this->assertSame('FooTest::testOne', $this->sectionOf($observations[0], 'test')['id']);
        $this->assertSame(2, $observations[0]['count']);
        $this->assertSame(['FooTest::testOne', 'BarTest::testOne'], $observations[0]['tests']);
    }

    public function testListsWhatIsObservedInTheSameWayForMoreThanOneTestClassOnce(): void
    {
        $output    = $this->bufferingPrinter();
        $logger    = new JsonLogger(new Facade, null, $output, null, $this->failurePolicy());
        $throwable = new Throwable('RuntimeException', 'message', 'RuntimeException: message', "TestCase.php:1\n", null, false);

        foreach (['FooTest', 'BarTest', 'FooTest'] as $className) {
            $logger->hookMethodForTestClassFailedOrErrored(
                'before-first-test-method',
                new BeforeFirstTestMethodErrored(
                    $this->telemetryInfo(),
                    $className,
                    new ClassMethod(self::class, 'setUpBeforeClass'),
                    $throwable,
                ),
            );
        }

        $logger->finish(
            $this->invocationWithNothingOptional(),
            $this->outcome(Status::Completed, 2),
            $this->testResult(numberOfTests: 2),
            false,
        );

        /* @noinspection PhpPossiblePolymorphicInvocationInspection */
        $observations = $this->observationsOf($this->decode($output->buffer()));

        $this->assertSame(
            [
                [
                    'kind'        => 'error',
                    'origin'      => 'test',
                    'phase'       => 'before-first-test-method',
                    'hookMethod'  => TestCase::class . '::setUpBeforeClass',
                    'failsRun'    => true,
                    'testClass'   => 'FooTest',
                    'count'       => 3,
                    'testClasses' => ['FooTest', 'BarTest'],
                    'throwable'   => [
                        'class' => 'RuntimeException',
                        'type'  => 'exception',
                    ],
                    'message' => 'message',
                    'file'    => 'TestCase.php',
                    'line'    => 1,
                    'trace'   => ['TestCase.php:1'],
                ],
            ],
            $observations,
        );
    }

    public function testAddsUpNumberOfTestsOfTestClassesThatAreSkippedInTheSameWay(): void
    {
        $output = $this->bufferingPrinter();
        $logger = new JsonLogger(new Facade, null, $output, null, $this->failurePolicy());

        foreach (['FooTest' => 2, 'BarTest' => 3] as $className => $numberOfTests) {
            $logger->testSuiteSkipped(
                new TestSuiteSkipped(
                    $this->telemetryInfo(),
                    new TestSuiteForTestClass($className, $numberOfTests, TestCollection::fromArray([]), $className, $className . '.php', 1),
                    'message',
                ),
            );
        }

        $logger->testSuiteSkipped(
            new TestSuiteSkipped(
                $this->telemetryInfo(),
                new TestSuiteForTestClass('BazTest', 4, TestCollection::fromArray([]), 'BazTest', 'BazTest.php', 1),
                'another message',
            ),
        );

        $logger->finish(
            $this->invocationWithNothingOptional(),
            $this->outcome(Status::Completed, 0),
            $this->testResult(numberOfTests: 9),
            false,
        );

        /* @noinspection PhpPossiblePolymorphicInvocationInspection */
        $observations = $this->observationsOf($this->decode($output->buffer()));

        $this->assertSame(
            [
                [
                    'kind'          => 'skipped',
                    'origin'        => 'test',
                    'failsRun'      => false,
                    'testClass'     => 'FooTest',
                    'count'         => 2,
                    'testClasses'   => ['FooTest', 'BarTest'],
                    'numberOfTests' => 5,
                    'message'       => 'message',
                ],
                [
                    'kind'          => 'skipped',
                    'origin'        => 'test',
                    'failsRun'      => false,
                    'testClass'     => 'BazTest',
                    'numberOfTests' => 4,
                    'message'       => 'another message',
                ],
            ],
            $observations,
        );
    }

    public function testWritesDocumentForTestRunThatEndedPrematurelyWhileTestWasRunning(): void
    {
        $output = $this->bufferingPrinter();
        $logger = new JsonLogger(new Facade, null, $output, null, $this->failurePolicy());
        $test   = $this->testValueObject();

        $logger->testPreparationStarted(new PreparationStarted($this->telemetryInfo(), $test));
        $logger->testPrepared();

        $logger->finishForTestRunThatEndedPrematurely(
            $this->invocationWithNothingOptional(),
            new Outcome(
                new DateTimeImmutable('2026-12-04T11:00:02.654321+01:00'),
                Status::EndedPrematurely,
                2,
                0,
                0,
                0,
                0,
                0,
                0,
                0,
                new IssueCounts(0, 0, 0, 0, 0, 0, 0, 0),
                new IssueCounts(0, 0, 0, 0, 0, 0, 0, 0),
                null,
                0.0,
            ),
            $this->testResult(numberOfTests: 1),
            'Fatal error: Premature end of PHP process when running FooTest::testBar.',
            null,
            null,
        );

        /* @noinspection PhpPossiblePolymorphicInvocationInspection */
        $document = $this->decode($output->buffer());

        $this->assertSame('ended-prematurely', $this->sectionOf($document, 'outcome')['status']);
        $this->assertSame(2, $this->sectionOf($document, 'outcome')['shellExitCode']);

        $this->assertSame(
            [
                [
                    'kind'     => 'premature-end',
                    'origin'   => 'test',
                    'phase'    => 'test',
                    'failsRun' => true,
                    'test'     => [
                        'id'   => 'FooTest::testBar',
                        'file' => 'FooTest.php',
                        'line' => 1,
                    ],
                    'message' => 'Fatal error: Premature end of PHP process when running FooTest::testBar.',
                ],
            ],
            $this->observationsOf($document),
        );
    }

    public function testWritesDocumentForTestRunThatEndedPrematurelyWhileTestWasRunningThatNoEventNamed(): void
    {
        $output = $this->bufferingPrinter();
        $logger = new JsonLogger(new Facade, null, $output, null, $this->failurePolicy());

        $logger->finishForTestRunThatEndedPrematurely(
            $this->invocationWithNothingOptional(),
            $this->outcome(Status::EndedPrematurely, 2),
            $this->testResult(numberOfTests: 1),
            'Fatal error: Premature end of PHP process when running FooTest::testBar.',
            null,
            $this->testValueObject(),
        );

        /* @noinspection PhpPossiblePolymorphicInvocationInspection */
        $document = $this->decode($output->buffer());

        $this->assertSame(
            [
                [
                    'kind'     => 'premature-end',
                    'origin'   => 'test',
                    'phase'    => 'test',
                    'failsRun' => true,
                    'test'     => [
                        'id'   => 'FooTest::testBar',
                        'file' => 'FooTest.php',
                        'line' => 1,
                    ],
                    'message' => 'Fatal error: Premature end of PHP process when running FooTest::testBar.',
                ],
            ],
            $document['observations'],
        );
    }

    public function testNamesTestThatEventNamedForTestRunThatEndedPrematurely(): void
    {
        $output = $this->bufferingPrinter();
        $logger = new JsonLogger(new Facade, null, $output, null, $this->failurePolicy());

        $logger->testPreparationStarted(new PreparationStarted($this->telemetryInfo(), $this->testValueObject()));
        $logger->hookMethodCalled('before-test-method');

        $logger->finishForTestRunThatEndedPrematurely(
            $this->invocationWithNothingOptional(),
            $this->outcome(Status::EndedPrematurely, 2),
            $this->testResult(numberOfTests: 1),
            'Fatal error: Premature end of PHP process when running FooTest::testBar.',
            null,
            $this->testMethodWithDataSet('testBaz', 1),
        );

        /* @noinspection PhpPossiblePolymorphicInvocationInspection */
        $observation = $this->observationsOf($this->decode($output->buffer()))[0];

        $this->assertSame('before-test-method', $observation['phase']);

        $this->assertSame(
            [
                'id'   => 'FooTest::testBar',
                'file' => 'FooTest.php',
                'line' => 1,
            ],
            $observation['test'],
        );
    }

    public function testWritesDocumentForTestRunThatEndedPrematurelyWhileNoTestWasRunning(): void
    {
        $output = $this->bufferingPrinter();
        $logger = new JsonLogger(new Facade, null, $output, null, $this->failurePolicy());
        $test   = $this->testValueObject();

        $logger->testPreparationStarted(new PreparationStarted($this->telemetryInfo(), $test));
        $logger->testFinished();

        $logger->finishForTestRunThatEndedPrematurely(
            $this->invocationWithNothingOptional(),
            $this->outcome(Status::EndedPrematurely, 2),
            $this->testResult(numberOfTests: 1),
            'Fatal error: Premature end of PHP process.',
            null,
            null,
        );

        /* @noinspection PhpPossiblePolymorphicInvocationInspection */
        $document = $this->decode($output->buffer());

        $this->assertSame(
            [
                [
                    'kind'     => 'premature-end',
                    'origin'   => 'test-runner',
                    'failsRun' => true,
                    'message'  => 'Fatal error: Premature end of PHP process.',
                ],
            ],
            $this->observationsOf($document),
        );
    }

    public function testWritesDocumentForTestRunThatEndedPrematurelyBeforeItHadResult(): void
    {
        $output = $this->bufferingPrinter();
        $logger = new JsonLogger(new Facade, null, $output, null, $this->failurePolicy());

        $logger->finishForTestRunThatEndedPrematurely(
            $this->invocationWithNothingOptional(),
            (new OutcomeBuilder)->buildForTestRunThatDidNotReachItsEnd(Status::EndedPrematurely, null, 2, 0.0),
            null,
            'Fatal error: Premature end of PHP process while the bootstrap script was loaded.',
            'bootstrap',
            null,
        );

        /* @noinspection PhpPossiblePolymorphicInvocationInspection */
        $document = $this->decode($output->buffer());

        $this->assertSame('ended-prematurely', $this->sectionOf($document, 'outcome')['status']);
        $this->assertSame(2, $this->sectionOf($document, 'outcome')['shellExitCode']);
        $this->assertSame(0, $this->sectionOf($document, 'tests')['selected']);
        $this->assertSame(0, $this->sectionOf($document, 'tests')['run']);

        $this->assertSame(
            [
                [
                    'kind'     => 'premature-end',
                    'origin'   => 'test-runner',
                    'phase'    => 'bootstrap',
                    'failsRun' => true,
                    'message'  => 'Fatal error: Premature end of PHP process while the bootstrap script was loaded.',
                ],
            ],
            $this->observationsOf($document),
        );
    }

    public function testDoesNotObserveEmptyTestSuiteForTestRunThatEndedPrematurelyWhileTheTestSuiteWasLoaded(): void
    {
        $output = $this->bufferingPrinter();
        $logger = new JsonLogger(new Facade, null, $output, null, $this->failurePolicy());

        $logger->finishForTestRunThatEndedPrematurely(
            $this->invocationWithNothingOptional(),
            $this->outcome(Status::EndedPrematurely, 2),
            $this->testResult(),
            'Fatal error: Premature end of PHP process while the test suite was loaded.',
            'test-suite-loading',
            null,
        );

        /* @noinspection PhpPossiblePolymorphicInvocationInspection */
        $observations = $this->observationsOf($this->decode($output->buffer()));

        $this->assertSame(['premature-end'], array_column($observations, 'kind'));
        $this->assertSame('test-suite-loading', $observations[0]['phase']);
    }

    public function testWritesDocumentForTestRunThatCrashed(): void
    {
        $output    = $this->bufferingPrinter();
        $logger    = new JsonLogger(new Facade, null, $output, null, $this->failurePolicy());
        $throwable = new RuntimeException('message', 0, new LogicException('previous message'));

        $logger->finishForTestRunThatCrashed(
            $this->invocationWithNothingOptional(),
            (new OutcomeBuilder)->buildForTestRunThatDidNotReachItsEnd(Status::Crashed, null, 255, 0.0),
            null,
            $throwable,
        );

        /* @noinspection PhpPossiblePolymorphicInvocationInspection */
        $document = $this->decode($output->buffer());

        $this->assertSame('crashed', $this->sectionOf($document, 'outcome')['status']);
        $this->assertSame(255, $this->sectionOf($document, 'outcome')['shellExitCode']);
        $this->assertCount(1, $this->observationsOf($document));

        $observation = $this->observationsOf($document)[0];

        $this->assertSame('crash', $observation['kind']);
        $this->assertSame('test-runner', $observation['origin']);
        $this->assertTrue($observation['failsRun']);

        $this->assertSame(
            [
                'class'    => RuntimeException::class,
                'type'     => 'exception',
                'previous' => [
                    [
                        'class'   => LogicException::class,
                        'message' => 'previous message',
                    ],
                ],
            ],
            $observation['throwable'],
        );

        $this->assertSame('message', $observation['message']);
        $this->assertSame(__FILE__, $observation['file']);
        $this->assertSame($throwable->getLine(), $observation['line']);
        $this->assertNotEmpty($observation['trace']);
    }

    public function testWritesDocumentForTestRunThatCrashedBecauseOfErrorAndThatHasResult(): void
    {
        $output = $this->bufferingPrinter();
        $logger = new JsonLogger(new Facade, null, $output, null, $this->failurePolicy());

        $logger->finishForTestRunThatCrashed(
            $this->invocationWithNothingOptional(),
            $this->outcome(Status::Crashed, 255),
            $this->testResult(),
            new Error('message'),
        );

        /* @noinspection PhpPossiblePolymorphicInvocationInspection */
        $observations = $this->observationsOf($this->decode($output->buffer()));

        $this->assertSame(['crash'], array_column($observations, 'kind'));
        $this->assertSame('error', $this->sectionOf($observations[0], 'throwable')['type']);
        $this->assertArrayNotHasKey('previous', $observations[0]['throwable']);
    }

    public function testWritesDocumentForTestRunThatCrashedOnlyOnce(): void
    {
        $output = $this->bufferingPrinter();
        $logger = new JsonLogger(new Facade, null, $output, null, $this->failurePolicy());

        $logger->finish(
            $this->invocationWithNothingOptional(),
            $this->outcome(Status::Completed, 0),
            $this->testResult(),
            false,
        );

        $logger->finishForTestRunThatCrashed(
            $this->invocationWithNothingOptional(),
            $this->outcome(Status::Crashed, 255),
            $this->testResult(),
            new Error('message'),
        );

        /* @noinspection PhpPossiblePolymorphicInvocationInspection */
        $this->assertSame(1, substr_count($output->buffer(), "\n"));
    }

    public function testWritesDocumentForTestRunThatEndedPrematurelyOnlyOnce(): void
    {
        $output = $this->bufferingPrinter();
        $logger = new JsonLogger(new Facade, null, $output, null, $this->failurePolicy());

        $logger->finish(
            $this->invocationWithNothingOptional(),
            $this->outcome(Status::Completed, 0),
            $this->testResult(),
            false,
        );

        $logger->finishForTestRunThatEndedPrematurely(
            $this->invocationWithNothingOptional(),
            $this->outcome(Status::EndedPrematurely, 2),
            $this->testResult(),
            'Fatal error: Premature end of PHP process.',
            null,
            null,
        );

        /* @noinspection PhpPossiblePolymorphicInvocationInspection */
        $this->assertSame(1, substr_count($output->buffer(), "\n"));
    }

    public function testRecordsPathsInsideWorkingDirectoryRelativeToIt(): void
    {
        $output = $this->bufferingPrinter();
        $logger = new JsonLogger(new Facade, null, $output, null, $this->failurePolicy());

        $logger->testFailed(
            new Failed(
                $this->telemetryInfo(),
                new TestMethod(
                    'FooTest',
                    'testBar',
                    '/path/to/project/tests/FooTest.php',
                    1,
                    TestDoxBuilder::fromClassNameAndMethodName('Foo', 'bar'),
                    MetadataCollection::fromArray([]),
                    TestDataCollection::fromArray([]),
                ),
                new Throwable(
                    'PHPUnit\Framework\ExpectationFailedException',
                    'message',
                    'message',
                    "/path/to/project/src/Foo.php:20\n/path/to/project-two/src/Bar.php:30\n/path/to/project/tests/FooTest.php:10\n",
                    null,
                    false,
                ),
                null,
            ),
        );

        $logger->finish(
            $this->invocationWithNothingOptional(),
            $this->outcome(Status::Completed, 1),
            $this->testResult(numberOfTests: 1),
            false,
        );

        /* @noinspection PhpPossiblePolymorphicInvocationInspection */
        $document = $this->decode($output->buffer());

        $this->assertSame('/path/to/project', $this->sectionOf($document, 'invocation')['workingDirectory']);

        $observation = $this->observationsOf($document)[0];

        $this->assertSame('FooTest::testBar', $this->sectionOf($observation, 'test')['id']);
        $this->assertSame('tests/FooTest.php', $this->sectionOf($observation, 'test')['file']);
        $this->assertSame('src/Foo.php', $observation['file']);
        $this->assertSame(20, $observation['line']);

        $this->assertSame(
            [
                'src/Foo.php:20',
                '/path/to/project-two/src/Bar.php:30',
                'tests/FooTest.php:10',
            ],
            $observation['trace'],
        );
    }

    public function testRecordsLocationsFromWhichDeprecatedCodeWasCalled(): void
    {
        $test = $this->testValueObject();

        $deprecation = Issue::from('/path/to/library.php', 1, 'triggered by test', $test, null, IssueTrigger::from(Code::ThirdParty, Code::FirstParty, '/path/to/project/src/Foo.php', 2));
        $deprecation->triggeredBy($test, IssueTrigger::from(Code::ThirdParty, Code::FirstParty, '/path/to/project/src/Foo.php', 2));
        $deprecation->triggeredBy($test, IssueTrigger::from(Code::ThirdParty, Code::ThirdParty, '/path/to/another-library.php'));

        $this->logger([])->finish(
            $this->invocationWithNothingOptional(),
            $this->outcome(Status::Completed, 0),
            $this->testResult(
                testRunnerTriggeredIssueDeprecationEvents: [
                    new TestRunnerIssueDeprecationTriggered($this->telemetryInfo(), 'triggered outside of test', '/path/to/library.php', 1, false, false, false, IssueTrigger::from(Code::ThirdParty, Code::FirstParty, '/path/to/project/bootstrap.php', 3), ''),
                    new TestRunnerIssueDeprecationTriggered($this->telemetryInfo(), 'caller is not known', '/path/to/library.php', 1, false, false, false, IssueTrigger::from(Code::ThirdParty, null), ''),
                ],
                deprecations: [$deprecation],
                numberOfTests: 1,
            ),
            false,
        );

        $observations = $this->observations();

        $this->assertCount(3, $observations);

        $this->assertSame('/path/to/library.php', $observations[0]['file']);
        $this->assertSame(
            [
                ['file' => 'src/Foo.php', 'line' => 2, 'count' => 2],
                ['file' => '/path/to/another-library.php', 'count' => 1],
            ],
            $observations[0]['callers'],
        );

        $this->assertSame([['file' => 'bootstrap.php', 'line' => 3, 'count' => 1]], $observations[1]['callers']);
        $this->assertArrayNotHasKey('callers', $observations[2]);
    }

    public function testRecordsIdentifierOfTestThatIsPathAsItIs(): void
    {
        $output = $this->bufferingPrinter();
        $logger = new JsonLogger(new Facade, null, $output, null, $this->failurePolicy());

        $logger->testFailed($this->failed(new Phpt('/path/to/project/tests/example.phpt'), 'message'));

        $logger->finish(
            $this->invocationWithNothingOptional(),
            $this->outcome(Status::Completed, 1),
            $this->testResult(numberOfTests: 1),
            false,
        );

        /* @noinspection PhpPossiblePolymorphicInvocationInspection */
        $observation = $this->observationsOf($this->decode($output->buffer()))[0];

        $this->assertSame('/path/to/project/tests/example.phpt', $this->sectionOf($observation, 'test')['id']);
        $this->assertSame('tests/example.phpt', $this->sectionOf($observation, 'test')['file']);
    }

    /**
     * @return list<string>
     */
    private function kindsOfObservationsAfterFinishing(JsonLogger $logger): array
    {
        $logger->finish(
            $this->invocationWithNothingOptional(),
            $this->outcome(Status::Completed, 0),
            $this->testResult(),
            false,
        );

        $kinds = [];

        foreach ($this->observations() as $observation) {
            $this->assertArrayHasKey('kind', $observation);
            $this->assertIsString($observation['kind']);

            $kinds[] = $observation['kind'];
        }

        return $kinds;
    }

    private function failed(Test $test, string $message): Failed
    {
        return new Failed(
            $this->telemetryInfo(),
            $test,
            new Throwable(
                'PHPUnit\Framework\ExpectationFailedException',
                $message,
                $message,
                "FooTest.php:1\n",
                null,
                false,
            ),
            null,
        );
    }

    private function testMethodWithDataSet(string $methodName, int|string $dataSetName): TestMethod
    {
        return new TestMethod(
            'FooTest',
            $methodName,
            'FooTest.php',
            1,
            TestDoxBuilder::fromClassNameAndMethodName('Foo', $methodName),
            MetadataCollection::fromArray([]),
            TestDataCollection::fromArray([
                DataFromDataProvider::from($dataSetName, 'data', 'data'),
            ]),
        );
    }

    private function bufferingPrinter(): Printer
    {
        return new class implements Printer
        {
            private string $buffer = '';

            public function print(string $buffer): void
            {
                $this->buffer .= $buffer;
            }

            public function flush(): void
            {
            }

            public function buffer(): string
            {
                return $this->buffer;
            }
        };
    }

    private function failurePolicy(): FailurePolicy
    {
        $emitter = $this->createStub(Emitter::class);

        return FailurePolicy::from(
            new Merger($emitter)->merge(
                new CliBuilder($emitter)->fromParameters([]),
                DefaultConfiguration::create(),
            ),
        );
    }

    /**
     * @return array<mixed>
     */
    private function decode(string $line): array
    {
        $document = json_decode(substr($line, 0, -1), true, 512, JSON_THROW_ON_ERROR);

        $this->assertIsArray($document);

        return $document;
    }

    /**
     * @param array<mixed>     $document
     * @param non-empty-string $name
     *
     * @return array<mixed>
     */
    private function sectionOf(array $document, string $name): array
    {
        $this->assertArrayHasKey($name, $document);
        $this->assertIsArray($document[$name]);

        return $document[$name];
    }

    /**
     * @param array<mixed> $document
     *
     * @return list<array<mixed>>
     */
    private function observationsOf(array $document): array
    {
        $observations = $this->sectionOf($document, 'observations');

        $this->assertIsList($observations);
        $this->assertContainsOnlyArray($observations);

        return $observations;
    }

    /**
     * @param list<non-empty-string> $parameters
     */
    private function logger(array $parameters): JsonLogger
    {
        $printer = $this->createMock(Printer::class);

        $printer
            ->expects($this->once())
            ->method('print')
            ->willReturnCallback(
                function (string $buffer): void
                {
                    $this->output .= $buffer;
                },
            );

        $printer
            ->expects($this->once())
            ->method('flush');

        $emitter = $this->createStub(Emitter::class);

        return new JsonLogger(
            new Facade,
            $printer,
            null,
            null,
            FailurePolicy::from(
                new Merger($emitter)->merge(
                    new CliBuilder($emitter)->fromParameters($parameters),
                    DefaultConfiguration::create(),
                ),
            ),
        );
    }

    /**
     * @return array<mixed>
     */
    private function document(): array
    {
        return $this->decode($this->output);
    }

    /**
     * @param non-empty-string $name
     *
     * @return array<mixed>
     */
    private function section(string $name): array
    {
        return $this->sectionOf($this->document(), $name);
    }

    /**
     * @return list<array<mixed>>
     */
    private function observations(): array
    {
        return $this->observationsOf($this->document());
    }

    private function outcome(Status $status, int $shellExitCode, ?StopCondition $stopCondition = null, float $duration = 0.0): Outcome
    {
        return new Outcome(
            new DateTimeImmutable('2026-12-04T11:00:02.654321+01:00'),
            $status,
            $shellExitCode,
            12,
            30,
            2,
            3,
            4,
            5,
            6,
            new IssueCounts(0, 0, 0, 0, 0, 0, 0, 0),
            new IssueCounts(0, 0, 0, 0, 0, 0, 0, 0),
            $stopCondition,
            $duration,
        );
    }

    private function outcomeOfTestRunThatWasNotStarted(): Outcome
    {
        return new Outcome(
            new DateTimeImmutable('2026-12-04T11:00:02.654321+01:00'),
            Status::NotStarted,
            2,
            0,
            0,
            0,
            0,
            0,
            0,
            0,
            new IssueCounts(0, 0, 0, 0, 0, 0, 0, 0),
            new IssueCounts(0, 0, 0, 0, 0, 0, 0, 0),
            null,
            0.0,
        );
    }

    private function invocationWithEverythingOptional(): Invocation
    {
        return new Invocation(
            '13.5.0',
            '/path/to/phpunit.phar',
            str_repeat('a', 64),
            '8.5.0',
            ['--log-json', 'build/result.json'],
            '/path/to/project',
            '/path/to/project/phpunit.xml',
            str_repeat('b', 64),
            ['/path/to/project/tests/bootstrap.php'],
            ['Vendor\Extension\Bootstrap'],
            new DateTimeImmutable('2026-12-04T11:00:00.123456+01:00'),
        );
    }

    private function invocationWithNothingOptional(): Invocation
    {
        return new Invocation(
            '13.5.0',
            null,
            null,
            '8.5.0',
            [],
            '/path/to/project',
            null,
            null,
            [],
            [],
            new DateTimeImmutable('2026-12-04T11:00:00.123456+01:00'),
        );
    }

    /**
     * @param array<string, list<PhpunitDeprecationTriggered>> $testTriggeredPhpunitDeprecationEvents
     * @param array<string, list<PhpunitNoticeTriggered>>      $testTriggeredPhpunitNoticeEvents
     * @param list<TestRunnerDeprecationTriggered>             $testRunnerTriggeredDeprecationEvents
     * @param list<TestRunnerNoticeTriggered>                  $testRunnerTriggeredNoticeEvents
     * @param list<TestRunnerIssueDeprecationTriggered>        $testRunnerTriggeredIssueDeprecationEvents
     * @param list<TestRunnerIssueErrorTriggered>              $testRunnerTriggeredIssueErrorEvents
     * @param list<TestRunnerIssueNoticeTriggered>             $testRunnerTriggeredIssueNoticeEvents
     * @param list<TestRunnerIssuePhpDeprecationTriggered>     $testRunnerTriggeredIssuePhpDeprecationEvents
     * @param list<TestRunnerIssuePhpNoticeTriggered>          $testRunnerTriggeredIssuePhpNoticeEvents
     * @param list<TestRunnerIssuePhpWarningTriggered>         $testRunnerTriggeredIssuePhpWarningEvents
     * @param list<TestRunnerIssueWarningTriggered>            $testRunnerTriggeredIssueWarningEvents
     * @param list<Issue>                                      $deprecations
     * @param list<Issue>                                      $notices
     * @param list<Issue>                                      $warnings
     * @param list<Issue>                                      $phpNotices
     */
    private function testResult(array $testTriggeredPhpunitDeprecationEvents = [], array $testTriggeredPhpunitNoticeEvents = [], array $testRunnerTriggeredDeprecationEvents = [], array $testRunnerTriggeredNoticeEvents = [], array $testRunnerTriggeredIssueDeprecationEvents = [], array $testRunnerTriggeredIssueErrorEvents = [], array $testRunnerTriggeredIssueNoticeEvents = [], array $testRunnerTriggeredIssuePhpDeprecationEvents = [], array $testRunnerTriggeredIssuePhpNoticeEvents = [], array $testRunnerTriggeredIssuePhpWarningEvents = [], array $testRunnerTriggeredIssueWarningEvents = [], array $deprecations = [], array $notices = [], array $warnings = [], array $phpNotices = [], ?TimeLimitExceeded $timeLimitExceededEvent = null, int $numberOfTests = 0): TestResult
    {
        return new TestResult(
            $numberOfTests,
            $numberOfTests,
            0,
            [],
            [],
            [],
            [],
            [],
            [],
            $testTriggeredPhpunitDeprecationEvents,
            [],
            $testTriggeredPhpunitNoticeEvents,
            [],
            $testRunnerTriggeredDeprecationEvents,
            $testRunnerTriggeredNoticeEvents,
            [],
            $testRunnerTriggeredIssueDeprecationEvents,
            $testRunnerTriggeredIssueErrorEvents,
            $testRunnerTriggeredIssueNoticeEvents,
            $testRunnerTriggeredIssuePhpDeprecationEvents,
            $testRunnerTriggeredIssuePhpNoticeEvents,
            $testRunnerTriggeredIssuePhpWarningEvents,
            $testRunnerTriggeredIssueWarningEvents,
            [],
            $deprecations,
            $notices,
            $warnings,
            [],
            $phpNotices,
            [],
            0,
            [
                'self'     => 0,
                'direct'   => 0,
                'indirect' => 0,
                'unknown'  => 0,
            ],
            [],
            $timeLimitExceededEvent,
        );
    }
}
