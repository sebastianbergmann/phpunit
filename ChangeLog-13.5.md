# Changes in PHPUnit 13.5

All notable changes of the PHPUnit 13.5 release series are documented in this file using the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## [13.5.0] - 2026-12-04

### Added

* [#7038](https://github.com/sebastianbergmann/phpunit/issues/7038): `--show-effective-configuration` CLI option to show what a configuration will execute, without executing it
* [#7039](https://github.com/sebastianbergmann/phpunit/issues/7039): `TestCase::suspendOutputBuffering()` and `TestCase::resumeOutputBuffering()` methods for capturing the output of a test method that `TestCase::invokeTestMethod()` runs in a coroutine with its own output buffers
* [#7049](https://github.com/sebastianbergmann/phpunit/issues/7049): `--random-seed <N>` CLI option
* [#7086](https://github.com/sebastianbergmann/phpunit/pull/7086): `--triggering-tests-limit` CLI option and `triggeringTestsLimit` XML attribute to group and limit the tests listed for each issue
* [#7146](https://github.com/sebastianbergmann/phpunit/issues/7146): Run receipt that records what was run and how the run ended in Open Test Reporting logfile and the compact output
* [#7198](https://github.com/sebastianbergmann/phpunit/pull/7198): Result of the test run in JSON format (`--json`, `--log-json`)
* [phpunit/php-code-coverage #1056](https://github.com/sebastianbergmann/php-code-coverage/issues/1056): The code coverage report in XML format includes branch and path coverage
* [phpunit/php-code-coverage 14.6](https://github.com/sebastianbergmann/php-code-coverage/blob/14.6.0/ChangeLog-14.6.md): The code coverage report in HTML format shows, next to a line that is covered, how many tests cover it or, when the code coverage driver collects hit counts, how often the line was executed
* [phpunit/php-code-coverage 14.6](https://github.com/sebastianbergmann/php-code-coverage/blob/14.6.0/ChangeLog-14.6.md): The code coverage report in HTML format has navigation between the pieces of code that are not covered: the `n` and `p` keys, and two buttons, jump to the next and to the previous one
* `--gaps-only` CLI option and `gapsOnly` attribute for the `<jsonl>` element of the XML configuration file to limit the code coverage report in JSONL format to what is not covered: `coverage.jsonl` then has no record for a file that has nothing that is not covered, and no record for a method or function that is covered
* `--details-limit <n>` CLI option to limit each message, each stack trace, and the output of each test that the compact output (`--compact`) prints, and each message, diff, and stack trace of the result of the test run in JSON format that is the output of `--json`, to `<n>` characters
* `exitCode()` and `signal()` methods on the `TestRunner\ChildProcessFinished` and `TestRunner\ChildProcessErrored` events for the exit code of a child process and the signal that terminated it
* `outcome()` method on the `Application\Finished` event for how the test run ended, as the run receipt records it: its status, the numbers of tests by outcome, and the numbers of the issues triggered by tests and by the test runner

### Changed

* [#7049](https://github.com/sebastianbergmann/phpunit/issues/7049): Renamed `phpunit:randomOrderSeed` to `phpunit:randomSeed` in Open Test Reporting XML logfiles
* [#7051](https://github.com/sebastianbergmann/phpunit/issues/7051): Seed random number generators using `--random-seed <N>`, regardless of whether PHPUnit needs random number generation
* [phpunit/php-code-coverage #1407](https://github.com/sebastianbergmann/php-code-coverage/pull/1407): The line of the right operand of a `&&` (or `and`) that spans multiple lines is no longer reported as covered when it was not executed, as this operand is not evaluated when the left operand is false
* [phpunit/php-code-coverage 14.6](https://github.com/sebastianbergmann/php-code-coverage/blob/14.6.0/ChangeLog-14.6.md): The line of the right operand of a `||` (or `or`) that spans multiple lines, and the lines of a method call or property fetch after `?->` that starts on a line of its own, are no longer reported as covered when they were not executed
* [phpunit/php-code-coverage 14.6](https://github.com/sebastianbergmann/php-code-coverage/blob/14.6.0/ChangeLog-14.6.md): On PHP 8.6 and later, the executable lines of a file are determined from its bytecode instead of from its syntax when OPcache is enabled, compiles the code without optimizations (`opcache.optimization_level=0`), and does not skip recently modified files (`opcache.file_update_protection=0`): lines that PHP attributes no code to, such as the continuation lines of a multi-line function call, are then no longer counted as executable
* [phpunit/php-code-coverage 14.6](https://github.com/sebastianbergmann/php-code-coverage/blob/14.6.0/ChangeLog-14.6.md): Processing the code coverage data of a test, and merging the code coverage data of tests that are run in separate processes, is faster
* [phpunit/php-code-coverage 14.6](https://github.com/sebastianbergmann/php-code-coverage/blob/14.6.0/ChangeLog-14.6.md): The code coverage report in HTML format lists a directory that contains nothing but another directory, or nothing but a single file, together with what it contains instead of requiring a click for each level
* [phpunit/php-code-coverage 14.6](https://github.com/sebastianbergmann/php-code-coverage/blob/14.6.0/ChangeLog-14.6.md): The view for branch coverage of the code coverage report in HTML format shows, next to a line that a branch with more than one successor ends on, which of the edges out of that branch were taken
* The lines below the header of a record of the compact output (`--compact`) are now indented by two spaces: a message, a diff, a stack trace, and the output of a test can no longer be mistaken for the header of a record, the summary line, or the receipt of the test run, which begin in the first column
* The summary line of the compact output (`--compact`) no longer begins with `OK` when no test failed or errored but the test run was cut short: it begins with `STOPPED` when a `--stop-on-*` option ended the test run, with `INTERRUPTED` when a signal did, and with `TIME LIMIT EXCEEDED` when the time limit configured using `--timeout` was exceeded
* The compact output (`--compact`) now prints that the test run was interrupted by a signal as a record of its own, after the summary line
* The summary of the default output no longer says `OK` when no test failed or errored but the test run was cut short: it says `STOPPED!` when a `--stop-on-*` option ended the test run, `INTERRUPTED!` when a signal did, and `TIME LIMIT EXCEEDED!` when the time limit configured using `--timeout` was exceeded, followed by the numbers of tests and assertions
* A test run for which a time limit is configured using `--timeout` is no longer started when the time limit cannot be enforced because the pcntl extension is not available: the test runner then exits with an error message and shell exit code `2`, instead of only checking the time limit between two tests
* A PHP process that ends while tests are executed and no test is running, for instance because a before-first-test method calls `exit()`, is now reported as a premature end, as it already is when a test is running: `Fatal error: Premature end of PHP process.` is printed and the shell exit code is `2`
* The compact output (`--compact`) and the result of the test run in JSON format (`--json`, `--log-json`) now record a test run that did not reach its end because the PHP process ended while tests were executed: the receipt and the JSON document are written with the status `ended-prematurely`
* A test run that was interrupted by a signal (`SIGINT`) now ends with shell exit code `130`, no matter whether the tests that were run until then passed, instead of the shell exit code of a test run that ran every selected test
* Before-first-test and after-last-test methods of a test class whose tests all run in separate processes are no longer called in the test runner's process
* A test that is run in a separate process and a PHPT test are now aborted when the time limit for the test run configured using `--timeout` is exceeded while they are running: the child process is terminated and the test is reported as an error, instead of the test run being stopped only after such a test has finished
* A before-first-test method, an after-last-test method, a data provider, and a `SKIPIF` section of a PHPT test that is not run in a separate process are now aborted, as a test already is, when they are running in the test runner's process when the time limit for the test run configured using `--timeout` is exceeded (this requires the `pcntl` extension)
* An exceeded time limit for the test run is now also noticed, and reported using shell exit code `124`, when no test is started or finished after the time limit was exceeded, for instance because it was exceeded by an after-last-test method
* A test with a time limit of its own (`--enforce-time-limit`) is now aborted when the time limit for the test run is exceeded before the time limit for the test
* A test run whose tests have not ended two seconds after the time limit for the test run configured using `--timeout` was exceeded, for instance because a test catches the exception it is aborted with or because the bootstrap script does not end, is now stopped: the test that was running is reported as an error, the result is printed, and the test runner exits with shell exit code `124` (this requires the `pcntl` extension)
* A process that keeps the test runner from noticing that the time limit for the test run configured using `--timeout` was exceeded, for instance one that a test started using `exec()` and waits for, is now terminated one second after the time limit was exceeded, and the test runner itself is terminated when it has not ended the test run five seconds after the time limit was exceeded, for instance because the `pcntl` extension is not available and a test does not end (this requires the `posix` extension and is not available on Windows)
* When a before-first-test method, for instance `setUpBeforeClass()`, of a test class whose tests all run in separate processes calls `markTestSkipped()` or `markTestIncomplete()`, fails, or errors, then a separate process is now started for each test of the class and each test is reported as skipped, failed, or errored, instead of the test class being reported once as skipped, failed, or errored
* Version requirements of `#[RequiresPhp]`, `#[RequiresPhpExtension]`, and `#[RequiresPhpunit]` are handled using [sebastian/version-requirement](https://github.com/sebastianbergmann/version-requirement): a test errors when its version requirement is neither a version constraint such as `^8.5` nor a version comparison such as `>= 8.5.0`, for instance `8.5.0RC1`, `8.5-dev`, or `>=8.3 <8.5`, which were previously interpreted as `>= 8.5.0RC1`, `8.5.*`, and `< 8.5`, respectively

### Deprecated

* [#7049](https://github.com/sebastianbergmann/phpunit/issues/7049): `--random-order-seed <N>` CLI option
* Calling `markTestSkipped()` or `markTestIncomplete()` in an after-test method, for instance `tearDown()`, or in an after-last-test method, for instance `tearDownAfterClass()`
* Support for loading test runner extensions from PHARs using the `extensionsDirectory` XML configuration attribute

### Fixed

* `assertFinite()` does not tell PHPStan that the value is a finite `float` or an `int`, so the type of the value is not narrowed when test code is analysed with PHPStan (this requires PHPStan 2.3.6 or newer)
* The process that runs a PHPT test with an `--ENV--` section is started with an environment that is built from `$_SERVER` instead of the environment of the test runner's process: environment variables that were set using `putenv()`, for instance those configured using `<env>` in the XML configuration file, are missing, and elements of `$_SERVER` that are not environment variables, for instance those configured using `<server>` in the XML configuration file, are exported as environment variables

[13.5.0]: https://github.com/sebastianbergmann/phpunit/compare/13.4...main
