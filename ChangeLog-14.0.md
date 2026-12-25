# Changes in PHPUnit 14.0

All notable changes of the PHPUnit 14.0 release series are documented in this file using the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## [14.0.0] - 2027-02-05

### Added

* [#6784](https://github.com/sebastianbergmann/phpunit/pull/6784): [Parallel test execution](https://docs.phpunit.de/en/14.0/parallel-test-execution.html)
* [#6919](https://github.com/sebastianbergmann/phpunit/pull/6919): [Test Impact Analysis](https://docs.phpunit.de/en/14.0/test-impact-analysis.html)
* [#7052](https://github.com/sebastianbergmann/phpunit/pull/7052): [Property-Based Testing](https://docs.phpunit.de/en/14.0/property-based-testing.html)
* [#7278](https://github.com/sebastianbergmann/phpunit/issues/7278): `#[RunTestsInParallel]` attribute for test classes whose tests may be divided among worker processes when tests are run in parallel
* `#[DoNotRunInParallel]` attribute for test classes and test methods that must not be run in parallel: such a test class is run alone, before all other tests of its test suite
* An [estimate of how long running the tests will take](https://docs.phpunit.de/en/14.0/textui.html#textui-output-runtime-estimate) is printed before the first test is run

### Changed

* [#6498](https://github.com/sebastianbergmann/phpunit/issues/6498): Do not depend on `expects()` for test stub implementation
* [#6580](https://github.com/sebastianbergmann/phpunit/issues/6580): Move/Rename events for issues triggered outside of tests
* [#6956](https://github.com/sebastianbergmann/phpunit/issues/6956): Redesign the test reordering subsystem
* [#6998](https://github.com/sebastianbergmann/phpunit/issues/6998): Inherit class-level `#[Group]`, `#[Ticket]`, `#[Small]`, `#[Medium]`, and `#[Large]` from parent classes of test classes
* [#7004](https://github.com/sebastianbergmann/phpunit/issues/7004): Guarantee that tests, test suites, and hook methods are bracketed by events
* [#7259](https://github.com/sebastianbergmann/phpunit/pull/7259): Store the test run history in an SQLite database
* [#7294](https://github.com/sebastianbergmann/phpunit/pull/7294): Create events only when something receives them
* A test that runs another test, for instance by calling `run()` on a `TestCase` object, now errors
* `default` in the value of the `--order-by` CLI option or the `executionOrder` XML configuration attribute no longer turns the resolution of dependencies between tests back on: `--ignore-dependencies` and `resolveDependencies="false"` now take effect regardless of `default`
* The duration of a test that is recorded in the test run history, and that is used for ordering tests by duration, now includes the time that is spent in before-test methods, for instance `setUp()`
* Random order now uses the Xoshiro256** random number generator instead of Mt19937: the same `--random-seed` results in a different order of tests than with PHPUnit 13.5
* The seeds that PHPUnit derives from `--random-seed` for each test, and uses to seed `mt_rand()` and `shuffle()` for instance, are now derived differently: the same `--random-seed` results in different seeds, and therefore in different random numbers, than with PHPUnit 13.5

### Deprecated

* [#6538](https://github.com/sebastianbergmann/phpunit/issues/6538): `id()` and `after()` for mock object expectations
* [#6561](https://github.com/sebastianbergmann/phpunit/issues/6561): `expectExceptionMessage()`
* [#7218](https://github.com/sebastianbergmann/phpunit/issues/7218): `expectNotToPerformAssertions()`
* [#7297](https://github.com/sebastianbergmann/phpunit/issues/7297): `#[BackupGlobals]`, `#[BackupStaticProperties]`, `#[ExcludeGlobalVariableFromBackup]`, `#[ExcludeStaticPropertyFromBackup]`, and `#[PreserveGlobalState]` attributes, `--globals-backup`, `--static-backup`, and `--strict-global-state` CLI options, and `backupGlobals`, `backupStaticProperties`, and `beStrictAboutChangesToGlobalState` XML configuration attributes

### Removed

* [#6462](https://github.com/sebastianbergmann/phpunit/issues/6462): `any()` matcher
* [#6491](https://github.com/sebastianbergmann/phpunit/issues/6491): Support for PHP 8.4
* [#6508](https://github.com/sebastianbergmann/phpunit/issues/6508): Support for using `with()` without `expects()`
* [#6516](https://github.com/sebastianbergmann/phpunit/issues/6516): `--log-events-verbose-text <file>` CLI option
* [#6951](https://github.com/sebastianbergmann/phpunit/pull/6951): `LogicalNot::negate()` and `Constraint::failureDescriptionInContext()`
* [#7050](https://github.com/sebastianbergmann/phpunit/issues/7050): `--random-order-seed <N>` CLI option
* `--cache-result` CLI option, use `--record-test-run-history` instead
* `--do-not-cache-result` CLI option, use `--do-not-record-test-run-history` instead
* `cacheResult` XML configuration attribute, use `recordTestRunHistory` instead
* `PHPUnit\TextUI\Configuration\Configuration::cacheResult()`, use `PHPUnit\TextUI\Configuration\Configuration::recordTestRunHistory()` instead
* `PHPUnit\TextUI\Configuration\Configuration::testResultCacheFile()`, use `PHPUnit\TextUI\Configuration\Configuration::testRunHistoryFile()` instead
* `PHPUnit\TextUI\Configuration\Configuration::stopOnDefect()`, `stopOnDeprecation()`, `stopOnError()`, `stopOnFailure()`, `stopOnIncomplete()`, `stopOnNotice()`, `stopOnRisky()`, `stopOnSkipped()`, and `stopOnWarning()`, use `stopOnDefectThreshold()`, `stopOnDeprecationThreshold()`, `stopOnErrorThreshold()`, `stopOnFailureThreshold()`, `stopOnIncompleteThreshold()`, `stopOnNoticeThreshold()`, `stopOnRiskyThreshold()`, `stopOnSkippedThreshold()`, and `stopOnWarningThreshold()` instead
* Support for calling `markTestSkipped()` or `markTestIncomplete()` in an after-test method, for instance `tearDown()`, or in an after-last-test method, for instance `tearDownAfterClass()`
* Support for loading test runner extensions from PHARs (`extensionsDirectory` XML configuration attribute)

### Fixed

* A test that is skipped in a before-test method and errors in an after-test method is counted twice
* Output that a test printed before it was skipped in a before-test method is missing from the JUnit XML logfile

[14.0.0]: https://github.com/sebastianbergmann/phpunit/compare/13.5...main
