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
use Exception;
use PHPUnit\Event\AbstractEventTestCase;
use PHPUnit\Event\Code\IssueTrigger\Code;
use PHPUnit\Event\Code\IssueTrigger\IssueTrigger;
use PHPUnit\Event\Code\TestCollection;
use PHPUnit\Event\Code\ThrowableBuilder;
use PHPUnit\Event\Emitter;
use PHPUnit\Event\Facade;
use PHPUnit\Event\Test\Errored;
use PHPUnit\Event\Test\PhpunitDeprecationTriggered;
use PHPUnit\Event\Test\PhpunitNoticeTriggered;
use PHPUnit\Event\Test\PreparationStarted;
use PHPUnit\Event\Test\Skipped;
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
use PHPUnit\Event\TestSuite\TestSuiteWithName;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Medium;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Runner\Receipt\Invocation;
use PHPUnit\Runner\Receipt\IssueCounts;
use PHPUnit\Runner\Receipt\Outcome;
use PHPUnit\Runner\Receipt\Status;
use PHPUnit\Runner\Receipt\StopCondition;
use PHPUnit\TestRunner\TestResult\Issues\Issue;
use PHPUnit\TestRunner\TestResult\TestResult;
use PHPUnit\TextUI\CliArguments\Builder as CliBuilder;
use PHPUnit\TextUI\Configuration\Merger;
use PHPUnit\TextUI\FailurePolicy;
use PHPUnit\TextUI\Output\Printer;
use PHPUnit\TextUI\XmlConfiguration\DefaultConfiguration;

#[CoversClass(JsonLogger::class)]
#[UsesClass(FailurePolicy::class)]
#[UsesClass(Invocation::class)]
#[UsesClass(Outcome::class)]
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
                    'path'   => '/path/to/project/phpunit.xml',
                    'sha256' => str_repeat('b', 64),
                ],
                'bootstrap'  => ['/path/to/project/tests/bootstrap.php'],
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
        $this->assertSame(['path' => '/path/to/project/phpunit.xml'], $invocation['configurationFile']);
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
            2,
            'Cannot open bootstrap script "bootstrap.php"',
            'bootstrap',
        );

        $outcome = $this->section('outcome');

        $this->assertSame('not-started', $outcome['status']);
        $this->assertSame(2, $outcome['shellExitCode']);
        $this->assertSame(0, $this->section('tests')['selected']);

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
            2,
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
            2,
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
            [$printer],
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
        $document = json_decode(substr($this->output, 0, -1), true, 512, JSON_THROW_ON_ERROR);

        $this->assertIsArray($document);

        return $document;
    }

    /**
     * @param non-empty-string $name
     *
     * @return array<mixed>
     */
    private function section(string $name): array
    {
        $document = $this->document();

        $this->assertArrayHasKey($name, $document);
        $this->assertIsArray($document[$name]);

        return $document[$name];
    }

    /**
     * @return list<array<mixed>>
     */
    private function observations(): array
    {
        $observations = $this->section('observations');

        $this->assertIsList($observations);
        $this->assertContainsOnlyArray($observations);

        return $observations;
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
