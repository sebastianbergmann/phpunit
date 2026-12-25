# Deprecations

## Soft Deprecations

This functionality is currently [soft-deprecated](https://phpunit.de/backward-compatibility.html#soft-deprecation):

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
| [#6537](https://github.com/sebastianbergmann/phpunit/issues/6537) | `id()` and `after()` for mock object expectations         | 13.1.0 |                                                                                                                      |
| [#6560](https://github.com/sebastianbergmann/phpunit/issues/6560) | `expectExceptionMessage()`                                | 13.2.0 | `expectExceptionMessageIsOrContains()`                                                                               |
| [#7217](https://github.com/sebastianbergmann/phpunit/issues/7217) | `expectNotToPerformAssertions()`                          | 13.5.2 | `#[DoesNotPerformAssertions]` attribute                                                                              |

#### Attributes

| Issue                                                             | Description                          | Since  | Replacement                                                                                                                   |
|-------------------------------------------------------------------|--------------------------------------|--------|-------------------------------------------------------------------------------------------------------------------------------|
| [#7297](https://github.com/sebastianbergmann/phpunit/issues/7297) | `#[BackupGlobals]`                   | 14.0.0 | Reset global variables in `setUp()` and `tearDown()`, use `#[WithEnvironmentVariable]`, or run the test in a separate process |
| [#7297](https://github.com/sebastianbergmann/phpunit/issues/7297) | `#[BackupStaticProperties]`          | 14.0.0 | Reset static properties in `setUp()` and `tearDown()`, or run the test in a separate process                                  |
| [#7297](https://github.com/sebastianbergmann/phpunit/issues/7297) | `#[ExcludeGlobalVariableFromBackup]` | 14.0.0 |                                                                                                                               |
| [#7297](https://github.com/sebastianbergmann/phpunit/issues/7297) | `#[ExcludeStaticPropertyFromBackup]` | 14.0.0 |                                                                                                                               |
| [#7297](https://github.com/sebastianbergmann/phpunit/issues/7297) | `#[PreserveGlobalState]`             | 14.0.0 | Set up what the test needs in the test, in the bootstrap script, or using `<php>` in the XML configuration file               |

### Running Tests

| Issue                                                             | Description                                                     | Since  | Replacement                                                                                                                   |
|-------------------------------------------------------------------|-----------------------------------------------------------------|--------|-------------------------------------------------------------------------------------------------------------------------------|
| [#7297](https://github.com/sebastianbergmann/phpunit/issues/7297) | `--globals-backup` CLI option                                   | 14.0.0 | Reset global variables in `setUp()` and `tearDown()`, use `#[WithEnvironmentVariable]`, or run the test in a separate process |
| [#7297](https://github.com/sebastianbergmann/phpunit/issues/7297) | `--static-backup` CLI option                                    | 14.0.0 | Reset static properties in `setUp()` and `tearDown()`, or run the test in a separate process                                  |
| [#7297](https://github.com/sebastianbergmann/phpunit/issues/7297) | `--strict-global-state` CLI option                              | 14.0.0 |                                                                                                                               |
| [#7297](https://github.com/sebastianbergmann/phpunit/issues/7297) | `backupGlobals` XML configuration attribute                     | 14.0.0 | Reset global variables in `setUp()` and `tearDown()`, use `#[WithEnvironmentVariable]`, or run the test in a separate process |
| [#7297](https://github.com/sebastianbergmann/phpunit/issues/7297) | `backupStaticProperties` XML configuration attribute            | 14.0.0 | Reset static properties in `setUp()` and `tearDown()`, or run the test in a separate process                                  |
| [#7297](https://github.com/sebastianbergmann/phpunit/issues/7297) | `beStrictAboutChangesToGlobalState` XML configuration attribute | 14.0.0 |                                                                                                                               |
