# Changes in PHPUnit 13.5

All notable changes of the PHPUnit 13.5 release series are documented in this file using the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## [13.5.7] - 2026-MM-DD

### Changed

* An XML configuration file that contains PHP code, or any other processing instruction except `<?xml-model ... ?>` and `<?xml-stylesheet ... ?>`, is now rejected: PHP executes such code when the XML configuration file is loaded as a PHP script, for instance because it is also configured as the bootstrap script

### Deprecated

* [#7296](https://github.com/sebastianbergmann/phpunit/issues/7296): Soft-deprecate the `#[BackupGlobals]`, `#[BackupStaticProperties]`, `#[ExcludeGlobalVariableFromBackup]`, `#[ExcludeStaticPropertyFromBackup]`, and `#[PreserveGlobalState]` attributes

### Fixed

* [#5993](https://github.com/sebastianbergmann/phpunit/issues/5993): The test runner waits forever for a child process that writes large amounts of output to stderr (regression introduced in PHPUnit 13.1.6)
* [#7299](https://github.com/sebastianbergmann/phpunit/pull/7299): An exception that is thrown while iterating over the generator returned by a closure used with `#[DataProviderClosure]` aborts the test run with "An error occurred inside PHPUnit" instead of being reported as an error for the test that uses the data provider
* The notice `fwrite(): Write of ... bytes failed with errno=32 Broken pipe` is printed when a PHPT test with a large `--STDIN--` section ends before it has read all of its input
* The number of PHPUnit warnings in the summary is too high when the same test runner warning is triggered more than once, for instance for a test method that uses a data provider and has an incomplete version requirement
* The class name and stack trace of an exception that is thrown by a data provider are missing from the error that is reported for the test
* When a test that preserves global state is run in a separate process and the name of a constant, the name of a global variable, or a key of a superglobal variable such as `$_SERVER` contains a single quote or ends with a backslash, the test errors with `PHP Parse error: syntax error` or code that is contained in the name is executed
* When a value that contains a line break is substituted for `{ENV:...}`, `{PWD}`, or `{TMP}` in the `--INI--` section of a PHPT test, what follows the line break is used as another PHP setting, for instance `auto_prepend_file`, or the test run is aborted: the test now errors instead

## [13.5.6] - 2026-12-25

### Fixed

* [#7277](https://github.com/sebastianbergmann/phpunit/issues/7277): Wildcard in `<source>` directory excludes all files when the project is located below a hidden directory
* The stack trace of an exception that is thrown while a class is loaded contains the class loader of Composer when the PHAR of PHPUnit is used
* When `backupStaticProperties="true"` is configured, the class loader of Composer is replaced with a copy after a test: `vendor/autoload.php` and `Composer\Autoload\ClassLoader::getRegisteredLoaders()` then return an object that is not registered as an autoloader, and a test that looks for a class that does not exist, for instance using `class_exists()`, is considered risky when `beStrictAboutChangesToGlobalState="true"` is configured, too
* When `beStrictAboutChangesToGlobalState="true"` is configured, a test that does not modify global state is considered risky when a global variable or static property that is backed up references an object: when static properties are backed up and the autoloader of Composer is used, this is the case for every test
* When `backupStaticProperties="true"` and `beStrictAboutChangesToGlobalState="true"` are configured, a test is considered risky when a class that has static properties is loaded while the test is running, even when these static properties still have their default values
* When `backupStaticProperties="true"` and `beStrictAboutChangesToGlobalState="true"` are configured, every test that uses `Composer\InstalledVersions` is considered risky
* A deprecation that is triggered by third-party code when Composer's class loader loads a class is always considered to be indirect, and is therefore not reported when `ignoreIndirectDeprecations="true"` is configured, even when the class is used by first-party code or test code

## [13.5.5] - 2026-12-22

### Added

* The `PHPUNIT_CHILD_PROCESS` constant is defined in the child process of a test that is run in a separate process, and in the process that runs a PHPT test when code coverage is collected, before the bootstrap script is loaded. It is not defined when a PHPT test is run without collecting code coverage

### Fixed

* The configuration is not available to the bootstrap script in the child process of a test for which global state is preserved (`#[PreserveGlobalState(true)]`): it was loaded only after the files that the test runner's process has included, the bootstrap script among them, were included
* The configured code coverage driver (`<coverage driver="...">`) is not used for PHPT tests

## [13.5.4] - 2026-12-16

### Fixed

* [#7252](https://github.com/sebastianbergmann/phpunit/issues/7252): JUnit logger writes invalid UTF-8 bytes from data-set names
* The message and stack trace of an error or failure, as well as unexpected output, are missing from the JUnit XML logfile when they contain certain byte sequences that are not valid UTF-8, for instance `\xC0\x80`
* The JUnit XML logfile is not well-formed when the name of a data set contains characters that are not allowed in XML, for instance the noncharacter `U+FFFE`
* The XML document written by `--list-tests-xml` is not well-formed when the name of a data set or the name of a test group contains bytes that are not valid UTF-8 or characters that are not allowed in XML
* A baseline cannot be read after it was generated when the message of an issue contains bytes that are not valid UTF-8 or characters that are not allowed in XML, and an issue is not ignored by the baseline when its message contains `\r\n` or `\r`
* A baseline cannot be read after it was generated when the message of an issue contains `]]>`
* The test run history is not updated, and the tests of the next test run can therefore not be ordered correctly by defects or duration, when the name of a data set contains bytes that are not valid UTF-8
* The Open Test Reporting XML logfile is not well-formed when the name of the current Git branch contains bytes that are not valid UTF-8 and `--include-git-information` is used

## [13.5.3] - 2026-12-16

### Changed

* [#7223](https://github.com/sebastianbergmann/phpunit/issues/7223): When an attribute is used on a method although it can only be used on a class, or on a class although it can only be used on a method, the message that reports this now says so, for instance `This attribute can only be used on a class, not on a method`, instead of passing on PHP's `Attribute "PHPUnit\Framework\Attributes\CoversFunction" cannot target method (allowed targets: class)`
* The result of the test run in JSON format (`--json`, `--log-json`) now lists the locations from which the code that triggered an `E_USER_DEPRECATED` issue was called, and how often it was called from each of them, as `callers`: until now, only the location of the deprecated code was recorded, but not that of the code that uses it
* PHPUnit no longer depends on `myclabs/deep-copy`: the value that is passed to a test that uses `#[DependsUsingDeepClone]` or `#[DependsExternalUsingDeepClone]` is now deep-cloned by PHPUnit itself

### Fixed

* The test runner crashes (`An error occurred inside PHPUnit.`) when a test uses `#[DependsUsingDeepClone]`, `#[DependsExternalUsingDeepClone]`, `#[DependsUsingShallowClone]`, or `#[DependsExternalUsingShallowClone]` and the value returned by the test it depends on cannot be cloned: the depending test is now reported as errored
* The test runner crashes (`An error occurred inside PHPUnit.`) when a test uses `#[DependsUsingDeepClone]` or `#[DependsExternalUsingDeepClone]` and the value returned by the test it depends on references an object that has a virtual property without a set hook
* PHP deprecations (`Creation of dynamic property DateInterval::$days is deprecated`, for instance) are triggered when a test uses `#[DependsUsingDeepClone]` or `#[DependsExternalUsingDeepClone]` and the value returned by the test it depends on references a `DateInterval` object
* The value that is passed to a test that uses `#[DependsUsingDeepClone]` or `#[DependsExternalUsingDeepClone]` is not cloned correctly: an object in a private property of a parent class is not cloned when a child class declares a property of the same name, an object in a property that is declared by a class that extends `DateTime` or `DateTimeImmutable` is not cloned, an object that is referenced more than once is cloned more than once when the value references an `ArrayObject`, and an array element that is a reference is replaced with its clone in the value returned by the depended-upon test
* Code coverage is not collected correctly for PHPT tests when both PCOV and Xdebug are loaded and PCOV is disabled (`pcov.enabled=0`): PCOV was enabled in the child process and then used there instead of Xdebug

## [13.5.2] - 2026-12-08

### Changed

* [#7213](https://github.com/sebastianbergmann/phpunit/pull/7213): A PHPUnit notice is now emitted when `expectNotToPerformAssertions()` is called in a test that is already expected not to perform assertions, for instance because it has the `#[DoesNotPerformAssertions]` attribute or because `expectNotToPerformAssertions()` was already called

### Deprecated

* [#7217](https://github.com/sebastianbergmann/phpunit/issues/7217): Soft-deprecate `expectNotToPerformAssertions()`, use the `#[DoesNotPerformAssertions]` attribute instead

### Fixed

* [#7220](https://github.com/sebastianbergmann/phpunit/pull/7220): The test runner crashes (`An error occurred inside PHPUnit.`) when the TestDox HTML report (`--testdox-html`) is generated for a test method whose prettified name is numeric, for instance `test404()`

## [13.5.1] - 2026-12-04

### Changed

* The `Test\BeforeFirstTestMethodCalled`, `Test\BeforeTestMethodCalled`, `Test\PreConditionCalled`, `Test\PostConditionCalled`, `Test\AfterTestMethodCalled`, and `Test\AfterLastTestMethodCalled` events are now emitted before the hook method is invoked, not after it has returned: events that are emitted while a hook method is running, for instance for an issue that it triggers, now follow the event for that hook method

### Fixed

* Deprecations, notices, and warnings that are suppressed using the `@` operator, or that are ignored by the baseline, are reported, and can make the test runner exit with a shell exit code that indicates failure, when they are triggered outside of tests, for instance when a test file is loaded
* The test runner crashes (`An error occurred inside PHPUnit.`) when the socket that is configured as the target of `--log-json`, `--log-junit`, `--log-teamcity`, `--testdox-html`, or `--testdox-text` (or of their counterparts in the XML configuration file) cannot be opened: a test runner warning is now triggered and the logfile is not written
* When `--all` is used and a default test suite is configured using the `defaultTestSuite` attribute in the XML configuration file, the bootstrap scripts that are configured for the other test suites are not loaded although the tests of these test suites are run
* The schema for the XML configuration file (`phpunit.xsd`) states `0` as the default value of the `defaultTimeLimit` attribute although the default value is `1`
* The logfile in Open Test Reporting XML format does not finish the test suites that were running when a test run is stopped because it did not end after its time limit (`--timeout`) was exceeded: these test suites are now reported as aborted, together with the reason why the test run was stopped
* The message that a test run was interrupted by a signal, or that its time limit (`--timeout`) was exceeded, is not separated from the output that follows it when no test was run
* `--warm-coverage-cache` always caches the result of the static analysis that determines the executable lines of a file from its syntax, also when a test run with the same configuration determines them from the bytecode of the file: the first test run then performs and caches the static analysis again
* The schema for the XML configuration file (`phpunit.xsd`) states `var(--bs-gray-200)` and `var(--bs-gray-800)` as the default values of the `colorBreadcrumbs` and `colorBreadcrumbsDark` attributes although the default values are `#eef1f5` and `#22272e`
* The `phase` of the observation in the result of the test run in JSON format is wrong or missing when the PHP process ends while a before-test method, a pre-condition method, a post-condition method, or an after-test method is running
* The `phase` of the observation in the result of the test run in JSON format is `post-condition` instead of `test` when an expectation for the output of a test is not met and the test class has a post-condition method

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
* The compact output (`--compact`) now prints the path of a file inside the working directory relative to the working directory, which the receipt of the test run names, in the frames of a stack trace, in the header of the record for an issue, and in the location of a test that triggered an issue: the path to the project is no longer repeated in each of them, and a file outside the working directory stands out
* The summary line of the compact output (`--compact`) no longer begins with `OK` when no test failed or errored but the test run was cut short: it begins with `STOPPED` when a `--stop-on-*` option ended the test run, with `INTERRUPTED` when a signal did, and with `TIME LIMIT EXCEEDED` when the time limit configured using `--timeout` was exceeded
* The compact output (`--compact`) now prints that the test run was interrupted by a signal as a record of its own, after the summary line
* The summary of the default output no longer says `OK` when no test failed or errored but the test run was cut short: it says `STOPPED!` when a `--stop-on-*` option ended the test run, `INTERRUPTED!` when a signal did, and `TIME LIMIT EXCEEDED!` when the time limit configured using `--timeout` was exceeded, followed by the numbers of tests and assertions
* The default output now says which `--stop-on-*` option stopped the test run, in a line of its own before the result is printed, for instance `The test run was stopped by --stop-on-failure.`: a test run that was stopped after a test failed or errored was reported exactly like a test run that ran every selected test
* A test run for which a time limit is configured using `--timeout` is no longer started when the time limit cannot be enforced because the pcntl extension is not available: the test runner then exits with an error message and shell exit code `2`, instead of only checking the time limit between two tests
* A test run is no longer started when the cache directory that is configured using `--cache-directory` or the `cacheDirectory` attribute cannot be created or cannot be written to: the test runner then exits with an error message that names the directory and with shell exit code `2`, before the bootstrap script, the extensions, or the tests are loaded. This does not depend on whether the test run would write to the cache directory, and it also applies to `--warm-coverage-cache`. Until now, such a test run recorded its history elsewhere, or not at all, without saying so, or crashed when code coverage was collected
* A cache directory configured using `--cache-directory` that cannot be created is no longer replaced, without saying so, by the cache directory that is configured in the XML configuration file
* A PHP process that ends before the test run did and while no test is running, for instance because a bootstrap script, an extension, a data provider, or a before-first-test method calls `exit()`, or because PHP raises an error that ends the process while a code coverage report is written, is now reported as a premature end, as it already is when a test is running: a message such as `Fatal error: Premature end of PHP process while the bootstrap script was loaded.` is printed and the shell exit code is `2`, also when `exit(0)` was called
* The compact output (`--compact`) and the result of the test run in JSON format (`--json`, `--log-json`) now record a test run that did not reach its end because the PHP process ended while a bootstrap script, an extension, or the test suite was loaded, while tests were executed, or while the result of the test run was reported: the receipt and the JSON document are written with the status `ended-prematurely`
* The Open Test Reporting XML logfile (`--log-otr`) of a test run that did not reach its end, because the PHP process ended although the test runner did not end it, because the test runner crashed, or because a second interrupt signal (`SIGINT`) ended the test run at once, is now a complete document: the test and the test suites that were not finished are reported as aborted, and the `phpunit:outcome` element is written with the status `ended-prematurely`, `crashed`, or `interrupted` and says why the test run did not reach its end in its `phpunit:reason` element
* The compact output (`--compact`) and the result of the test run in JSON format (`--json`, `--log-json`) now record a test run during which the test runner crashed, with the status `crashed`, and a test run that a second interrupt signal (`SIGINT`) ended at once, with the status `interrupted`
* The compact output (`--compact`) now records a test run that is not started, for instance because the cache directory cannot be written to, because the bootstrap script or a test file cannot be loaded, or because the time limit configured using `--timeout` cannot be enforced: the reason is printed as a `NOT STARTED` record, followed by the receipt of the test run with the status `not-started` and the shell exit code, instead of as a line of text without a receipt
* The Open Test Reporting XML logfile (`--log-otr`) of a test run that is not started, for instance because the cache directory cannot be written to or because the bootstrap script or a test file cannot be loaded, is now a complete document: the `phpunit:outcome` element is written with the status `not-started` and says why the test run was not started in its `phpunit:reason` element, instead of the logfile ending after the event that starts the test run, without its root element being closed
* The `Application\Finished` event is now also emitted for a test run that is not started after the extensions were loaded, for instance because a test file cannot be loaded or because the file configured using `--test-id-filter-file` does not exist: the outcome that the event carries then has the status `not-started`. A subscriber that does something when the test run has ended, for instance writing a report, is now also notified in these cases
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
* A test run history that cannot be written, for instance because the directory of the XML configuration file is read-only and no cache directory is configured, leads to a PHP warning that is printed as it is (`fopen(): Failed to open stream: Permission denied`) instead of a test runner warning
* The test runner crashes (`An error occurred inside PHPUnit.`) when code coverage is collected and the directory in which the result of the static analysis is cached cannot be created: a test runner warning is now triggered and the result of the static analysis is not cached, and `--warm-coverage-cache` reports the directory it cannot use

[13.5.7]: https://github.com/sebastianbergmann/phpunit/compare/13.5.6...13.5
[13.5.6]: https://github.com/sebastianbergmann/phpunit/compare/13.5.5...13.5.6
[13.5.5]: https://github.com/sebastianbergmann/phpunit/compare/13.5.4...13.5.5
[13.5.4]: https://github.com/sebastianbergmann/phpunit/compare/13.5.3...13.5.4
[13.5.3]: https://github.com/sebastianbergmann/phpunit/compare/13.5.2...13.5.3
[13.5.2]: https://github.com/sebastianbergmann/phpunit/compare/13.5.1...13.5.2
[13.5.1]: https://github.com/sebastianbergmann/phpunit/compare/13.5.0...13.5.1
[13.5.0]: https://github.com/sebastianbergmann/phpunit/compare/13.4.8...13.5.0
