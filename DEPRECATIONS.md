# Deprecations

## Soft Deprecations

This functionality is currently [soft-deprecated](https://phpunit.de/backward-compatibility.html#soft-deprecation):

### Writing Tests

#### Assertions, Constraints, and Expectations

| Issue                                                             | Description                                       | Since  | Replacement                                                             |
|-------------------------------------------------------------------|---------------------------------------------------|--------|-------------------------------------------------------------------------|
| [#6537](https://github.com/sebastianbergmann/phpunit/issues/6537) | `id()` and `after()` for mock object expectations | 13.1.0 |                                                                         |
| [#6560](https://github.com/sebastianbergmann/phpunit/issues/6560) | `expectExceptionMessage()`                        | 13.2.0 | `expectExceptionMessageIsOrContains()`                                  |
| [#6686](https://github.com/sebastianbergmann/phpunit/issues/6686) | `Constraint::failureDescriptionInContext()`       | 13.4.0 | Override `Constraint::negatedFailureDescription()` in your constraint   |
| [#6686](https://github.com/sebastianbergmann/phpunit/issues/6686) | `LogicalNot::negate()`                            | 13.4.0 | Override `Constraint::negatedToString()` in your constraint             |
| [#7217](https://github.com/sebastianbergmann/phpunit/issues/7217) | `expectNotToPerformAssertions()`                  | 13.5.2 | `#[DoesNotPerformAssertions]` attribute                                 |

#### Attributes

| Issue                                                             | Description                          | Since  | Replacement                                                                                                                   |
|-------------------------------------------------------------------|--------------------------------------|--------|-------------------------------------------------------------------------------------------------------------------------------|
| [#7296](https://github.com/sebastianbergmann/phpunit/issues/7296) | `#[BackupGlobals]`                   | 13.5.7 | Reset global variables in `setUp()` and `tearDown()`, use `#[WithEnvironmentVariable]`, or run the test in a separate process |
| [#7296](https://github.com/sebastianbergmann/phpunit/issues/7296) | `#[BackupStaticProperties]`          | 13.5.7 | Reset static properties in `setUp()` and `tearDown()`, or run the test in a separate process                                  |
| [#7296](https://github.com/sebastianbergmann/phpunit/issues/7296) | `#[ExcludeGlobalVariableFromBackup]` | 13.5.7 |                                                                                                                               |
| [#7296](https://github.com/sebastianbergmann/phpunit/issues/7296) | `#[ExcludeStaticPropertyFromBackup]` | 13.5.7 |                                                                                                                               |
| [#7296](https://github.com/sebastianbergmann/phpunit/issues/7296) | `#[PreserveGlobalState]`             | 13.5.7 | Set up what the test needs in the test, in the bootstrap script, or using `<php>` in the XML configuration file               |

### Extending PHPUnit

| Issue                                                             | Description                                                               | Since  | Replacement |
|-------------------------------------------------------------------|---------------------------------------------------------------------------|--------|-------------|
| [#7296](https://github.com/sebastianbergmann/phpunit/issues/7296) | `TextUI\Configuration\Configuration::backupGlobals()`                     | 13.5.7 |             |
| [#7296](https://github.com/sebastianbergmann/phpunit/issues/7296) | `TextUI\Configuration\Configuration::backupStaticProperties()`            | 13.5.7 |             |
| [#7296](https://github.com/sebastianbergmann/phpunit/issues/7296) | `TextUI\Configuration\Configuration::beStrictAboutChangesToGlobalState()` | 13.5.7 |             |
| [#7296](https://github.com/sebastianbergmann/phpunit/issues/7296) | `Metadata\BackupGlobals`                                                  | 13.5.7 |             |
| [#7296](https://github.com/sebastianbergmann/phpunit/issues/7296) | `Metadata\BackupStaticProperties`                                         | 13.5.7 |             |
| [#7296](https://github.com/sebastianbergmann/phpunit/issues/7296) | `Metadata\ExcludeGlobalVariableFromBackup`                                | 13.5.7 |             |
| [#7296](https://github.com/sebastianbergmann/phpunit/issues/7296) | `Metadata\ExcludeStaticPropertyFromBackup`                                | 13.5.7 |             |
| [#7296](https://github.com/sebastianbergmann/phpunit/issues/7296) | `Metadata\PreserveGlobalState`                                            | 13.5.7 |             |
| [#7296](https://github.com/sebastianbergmann/phpunit/issues/7296) | `Metadata\Metadata::isBackupGlobals()`                                    | 13.5.7 |             |
| [#7296](https://github.com/sebastianbergmann/phpunit/issues/7296) | `Metadata\Metadata::isBackupStaticProperties()`                           | 13.5.7 |             |
| [#7296](https://github.com/sebastianbergmann/phpunit/issues/7296) | `Metadata\Metadata::isExcludeGlobalVariableFromBackup()`                  | 13.5.7 |             |
| [#7296](https://github.com/sebastianbergmann/phpunit/issues/7296) | `Metadata\Metadata::isExcludeStaticPropertyFromBackup()`                  | 13.5.7 |             |
| [#7296](https://github.com/sebastianbergmann/phpunit/issues/7296) | `Metadata\Metadata::isPreserveGlobalState()`                              | 13.5.7 |             |
| [#7296](https://github.com/sebastianbergmann/phpunit/issues/7296) | `Metadata\MetadataCollection::isBackupGlobals()`                          | 13.5.7 |             |
| [#7296](https://github.com/sebastianbergmann/phpunit/issues/7296) | `Metadata\MetadataCollection::isBackupStaticProperties()`                 | 13.5.7 |             |
| [#7296](https://github.com/sebastianbergmann/phpunit/issues/7296) | `Metadata\MetadataCollection::isExcludeGlobalVariableFromBackup()`        | 13.5.7 |             |
| [#7296](https://github.com/sebastianbergmann/phpunit/issues/7296) | `Metadata\MetadataCollection::isExcludeStaticPropertyFromBackup()`        | 13.5.7 |             |
| [#7296](https://github.com/sebastianbergmann/phpunit/issues/7296) | `Metadata\MetadataCollection::isPreserveGlobalState()`                    | 13.5.7 |             |

## Hard Deprecations

This functionality is currently [hard-deprecated](https://phpunit.de/backward-compatibility.html#hard-deprecation):

### Writing Tests

#### Assertions, Constraints, and Expectations

| Issue                                                             | Description                                               | Since  | Replacement                                                                                                          |
|-------------------------------------------------------------------|-----------------------------------------------------------|--------|----------------------------------------------------------------------------------------------------------------------|
| [#6461](https://github.com/sebastianbergmann/phpunit/issues/6461) | `TestCase::any()`                                         | 12.5.5 | Use a test stub instead or configure a real invocation count expectation                                             |
| [#6505](https://github.com/sebastianbergmann/phpunit/issues/6505) | Calling `atLeast()` with an argument that is not positive | 13.0.2 | Use a positive argument instead                                                                                      |
| [#6507](https://github.com/sebastianbergmann/phpunit/issues/6507) | Support for using `with*()` without `expects()`           | 13.0.2 | Either configure an expected invocation count using `expects()`or use a test stub without the `with*()` call instead |

#### Miscellaneous

| Issue | Description                                                                                                       | Since  | Replacement |
|-------|-------------------------------------------------------------------------------------------------------------------|--------|-------------|
|       | Calling `markTestSkipped()` or `markTestIncomplete()` in an after-test method such as `tearDown()`                | 13.5.0 |             |
|       | Calling `markTestSkipped()` or `markTestIncomplete()` in an after-last-test method such as `tearDownAfterClass()` | 13.5.0 |             |

### Running Tests

| Issue                                                             | Description                                                   | Since  | Replacement                                                     |
|-------------------------------------------------------------------|---------------------------------------------------------------|--------|-----------------------------------------------------------------|
| [#6075](https://github.com/sebastianbergmann/phpunit/issues/6075) | `--order-by duration` CLI option                              | 13.2.0 | Use `--order-by duration-ascending` instead                     |
| [#6075](https://github.com/sebastianbergmann/phpunit/issues/6075) | `--order-by size` CLI option                                  | 13.2.0 | Use `--order-by size-ascending` instead                         |
| [#6075](https://github.com/sebastianbergmann/phpunit/issues/6075) | `executionOrder="duration"` XML configuration attribute value | 13.2.0 | Use `executionOrder="duration-ascending"` instead               |
| [#6075](https://github.com/sebastianbergmann/phpunit/issues/6075) | `executionOrder="size"` XML configuration attribute value     | 13.2.0 | Use `executionOrder="size-ascending"` instead                   |
| [#6515](https://github.com/sebastianbergmann/phpunit/issues/6515) | `--log-events-verbose-text <file>` CLI option                 | 13.1.0 | Use `--log-events-verbose-text <file> --with-telemetry` instead |
| [#6585](https://github.com/sebastianbergmann/phpunit/issues/6585) | `depends` for `--order-by` or `executionOrder`                 | 13.4.0 | Use `--resolve-dependencies` or `resolveDependencies="true"` instead |
| [#6585](https://github.com/sebastianbergmann/phpunit/issues/6585) | `no-depends` for `--order-by` or `executionOrder`              | 13.4.0 | Use `--ignore-dependencies` or `resolveDependencies="false"` instead |
| [#6585](https://github.com/sebastianbergmann/phpunit/issues/6585) | `defects` written before the order                            | 13.4.0 | Write the order first, for example `duration-ascending,defects` |
| [#6585](https://github.com/sebastianbergmann/phpunit/issues/6585) | More than one order for `--order-by` or `executionOrder`       | 13.4.0 | Configure exactly one order                                     |
| [#6585](https://github.com/sebastianbergmann/phpunit/issues/6585) | Unknown value for the `executionOrder` XML attribute           | 13.4.0 | Use a value the schema allows                                   |
| [#7049](https://github.com/sebastianbergmann/phpunit/issues/7049) | `--random-order-seed <N>` CLI option                          | 13.5.0 | Use `--random-seed <N>` instead                                 |
|                                                                   | `--cache-result` CLI option                                   | 13.3.0 | Use `--record-test-run-history` instead                         |
|                                                                   | `--do-not-cache-result` CLI option                            | 13.3.0 | Use `--do-not-record-test-run-history` instead                  |
|                                                                   | `cacheResult` XML configuration attribute                     | 13.3.0 | Use `recordTestRunHistory` instead                              |
|                                                                   | `extensionsDirectory` XML configuration attribute             | 13.5.0 | Use Composer or load the extension in the bootstrap script      |

### Extending PHPUnit

| Issue                                                             | Description                                                       | Since  | Replacement                                                     |
|-------------------------------------------------------------------|-------------------------------------------------------------------|--------|-----------------------------------------------------------------|
| [#7049](https://github.com/sebastianbergmann/phpunit/issues/7049) | `TextUI\Configuration\Configuration::randomOrderSeed()`           | 13.5.0 | Use `randomSeed()` instead                                      |
|                                                                   | `TextUI\Configuration\Configuration::cacheResult()`               | 13.3.0 | Use `recordTestRunHistory()` instead                            |
|                                                                   | `TextUI\Configuration\Configuration::testResultCacheFile()`       | 13.3.0 | Use `testRunHistoryFile()` instead                              |
|                                                                   | `TextUI\Configuration\Configuration::hasPharExtensionDirectory()` | 13.5.0 |                                                                 |
|                                                                   | `TextUI\Configuration\Configuration::pharExtensionDirectory()`    | 13.5.0 |                                                                 |
|                                                                   | `Event\TestRunner\ExtensionLoadedFromPhar`                        | 13.5.0 |                                                                 |
|                                                                   | `Event\TestRunner\ExtensionLoadedFromPharSubscriber`              | 13.5.0 |                                                                 |
