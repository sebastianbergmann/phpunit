<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\Framework\TestCase;

use function array_diff;
use function array_key_exists;
use function array_keys;
use function array_reverse;
use function count;
use function defined;
use function implode;
use function in_array;
use function is_string;
use function restore_exception_handler;
use function serialize;
use function set_exception_handler;
use function str_starts_with;
use Composer\InstalledVersions;
use PHPUnit\Event;
use PHPUnit\Framework\TestCase;
use PHPUnit\Runner\ErrorHandler;
use PHPUnit\TextUI\Configuration\Registry as ConfigurationRegistry;
use PHPUnit\Util\GlobalStateChanges;
use ReflectionClass;
use SebastianBergmann\Comparator\Factory as ComparatorFactory;
use SebastianBergmann\GlobalState\ExcludeList as GlobalStateExcludeList;
use SebastianBergmann\GlobalState\Restorer;
use SebastianBergmann\GlobalState\Snapshot;
use Throwable;

/**
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 */
final class GlobalStateCapture
{
    private ?bool $backupGlobals = null;

    /**
     * @var list<string>
     */
    private array $backupGlobalsExcludeList = [];
    private ?bool $backupStaticProperties   = null;

    /**
     * @var array<class-string, list<non-empty-string>>
     */
    private array $backupStaticPropertiesExcludeList = [];
    private ?Snapshot $snapshot                      = null;

    /**
     * @var null|list<callable>
     */
    private ?array $backupGlobalExceptionHandlers = null;

    public function setBackupGlobals(bool $backupGlobals): void
    {
        $this->backupGlobals = $backupGlobals;
    }

    /**
     * @param list<string> $backupGlobalsExcludeList
     */
    public function setBackupGlobalsExcludeList(array $backupGlobalsExcludeList): void
    {
        $this->backupGlobalsExcludeList = $backupGlobalsExcludeList;
    }

    public function setBackupStaticProperties(bool $backupStaticProperties): void
    {
        $this->backupStaticProperties = $backupStaticProperties;
    }

    /**
     * @param array<class-string, list<non-empty-string>> $backupStaticPropertiesExcludeList
     */
    public function setBackupStaticPropertiesExcludeList(array $backupStaticPropertiesExcludeList): void
    {
        $this->backupStaticPropertiesExcludeList = $backupStaticPropertiesExcludeList;
    }

    /**
     * @throws Throwable
     */
    public function snapshotGlobals(TestCase $test, Event\Emitter $emitter, bool $inIsolation, ?bool $runTestInSeparateProcess): void
    {
        if ($runTestInSeparateProcess === true || $inIsolation ||
            ($this->backupGlobals !== true && $this->backupStaticProperties !== true)) {
            return;
        }

        $this->snapshot = $this->createSnapshot($test, $emitter, $this->backupGlobals === true);
    }

    /**
     * @throws Throwable
     */
    public function restoreGlobals(TestCase $test, Event\Emitter $emitter): void
    {
        $snapshot = $this->snapshot;

        if (!$snapshot instanceof Snapshot) {
            return;
        }

        if (ConfigurationRegistry::get()->beStrictAboutChangesToGlobalState()) {
            $this->compareSnapshots(
                $test,
                $emitter,
                $snapshot,
                $this->createSnapshot($test, $emitter, $this->backupGlobals === true),
            );
        }

        $restorer = new Restorer;

        if ($this->backupGlobals === true) {
            $restorer->restoreGlobalVariables($snapshot);
        }

        if ($this->backupStaticProperties === true) {
            $restorer->restoreStaticProperties($snapshot);
        }

        $this->snapshot = null;
    }

    public function snapshotErrorHandlers(TestCase $test, Event\Emitter $emitter): void
    {
        foreach (ErrorHandler::instance()->snapshotErrorHandlers() as $message) {
            $emitter->testConsideredRisky(
                $test->valueObjectForEvents(),
                $message,
            );
        }

        $this->backupGlobalExceptionHandlers = self::activeExceptionHandlers();
    }

    public function restoreErrorHandlers(TestCase $test, Event\Emitter $emitter, bool $inIsolation): void
    {
        foreach (ErrorHandler::instance()->restoreErrorHandlers($inIsolation) as $message) {
            $emitter->testConsideredRisky(
                $test->valueObjectForEvents(),
                $message,
            );
        }

        $activeExceptionHandlers = self::activeExceptionHandlers();

        $message = null;

        $backupGlobalExceptionHandlers = $this->backupGlobalExceptionHandlers;

        if ($backupGlobalExceptionHandlers !== null && $activeExceptionHandlers !== $backupGlobalExceptionHandlers) {
            if (count($activeExceptionHandlers) > count($backupGlobalExceptionHandlers)) {
                if (!$inIsolation) {
                    $message = 'Test code or tested code did not remove its own exception handlers';
                }
            } else {
                $message = 'Test code or tested code removed exception handlers other than its own';
            }

            $numberOfActiveExceptionHandlers = count($activeExceptionHandlers);

            for ($i = 0; $i < $numberOfActiveExceptionHandlers; $i++) {
                restore_exception_handler();
            }

            foreach ($backupGlobalExceptionHandlers as $handler) {
                set_exception_handler($handler);
            }
        }

        $this->backupGlobalExceptionHandlers = null;

        if ($message !== null) {
            $emitter->testConsideredRisky(
                $test->valueObjectForEvents(),
                $message,
            );
        }
    }

    /**
     * @throws Throwable
     */
    public function createSnapshot(TestCase $test, Event\Emitter $emitter, bool $backupGlobals): Snapshot
    {
        $excludeList = new GlobalStateExcludeList;

        $excludeList->addClassNamePrefix('Composer\Autoload');
        $excludeList->addClassNamePrefix('ComposerAutoloaderInit');

        foreach ($this->backupGlobalsExcludeList as $globalVariable) {
            if ($globalVariable !== '') {
                $excludeList->addGlobalVariable($globalVariable);
            }
        }

        foreach ($this->backupStaticPropertiesExcludeList as $class => $properties) {
            foreach ($properties as $property) {
                $excludeList->addStaticProperty($class, $property);
            }
        }

        if (!defined('PHPUNIT_TESTSUITE')) {
            $excludeList->addClassNamePrefix('PHPUnit');
            $excludeList->addClassNamePrefix('SebastianBergmann\CodeCoverage');
            $excludeList->addClassNamePrefix('SebastianBergmann\FileIterator');
            $excludeList->addClassNamePrefix('SebastianBergmann\Invoker');
            $excludeList->addClassNamePrefix('SebastianBergmann\ObjectReflector');
            $excludeList->addClassNamePrefix('SebastianBergmann\Template');
            $excludeList->addClassNamePrefix('SebastianBergmann\Timer');

            foreach (array_keys($GLOBALS) as $key) {
                if (is_string($key) && str_starts_with($key, '__phpunit_')) {
                    $excludeList->addGlobalVariable($key);
                }
            }

            $excludeList->addStaticProperty(ComparatorFactory::class, 'instance');
        }

        try {
            return new Snapshot(
                $excludeList,
                $backupGlobals,
                (bool) $this->backupStaticProperties,
                false,
                false,
                false,
                false,
                false,
                false,
                false,
            );
        } catch (Throwable $t) {
            $emitter->testPreparationFailed(
                $test->valueObjectForEvents(),
                Event\Code\ThrowableBuilder::from($t),
            );

            $emitter->testErrored(
                $test->valueObjectForEvents(),
                Event\Code\ThrowableBuilder::from($t),
            );

            throw $t;
        }
    }

    private function compareSnapshots(TestCase $test, Event\Emitter $emitter, Snapshot $before, Snapshot $after): void
    {
        $backupGlobals = $this->backupGlobals === null || $this->backupGlobals;

        if ($backupGlobals) {
            self::compareSnapshotPart(
                $test,
                $emitter,
                $before->globalVariables(),
                $after->globalVariables(),
                "--- Global variables before the test\n+++ Global variables after the test\n",
            );

            $superGlobalVariablesBefore = $before->superGlobalVariables();
            $superGlobalVariablesAfter  = $after->superGlobalVariables();

            self::compareEnvironment($test, $emitter, $superGlobalVariablesBefore, $superGlobalVariablesAfter);

            unset(
                $superGlobalVariablesBefore['_ENV'],
                $superGlobalVariablesBefore['_SERVER'],
                $superGlobalVariablesAfter['_ENV'],
                $superGlobalVariablesAfter['_SERVER'],
            );

            self::compareSnapshotPart(
                $test,
                $emitter,
                $superGlobalVariablesBefore,
                $superGlobalVariablesAfter,
                "--- Super-global variables before the test\n+++ Super-global variables after the test\n",
            );
        }

        if ($this->backupStaticProperties === true) {
            $staticPropertiesBefore = $before->staticProperties();
            $staticPropertiesAfter  = self::staticPropertiesWithoutUnmodifiedNewClasses($before, $after);

            // This class uses static properties to cache the data that it has read
            unset(
                $staticPropertiesBefore[InstalledVersions::class],
                $staticPropertiesAfter[InstalledVersions::class],
            );

            self::compareSnapshotPart(
                $test,
                $emitter,
                $staticPropertiesBefore,
                $staticPropertiesAfter,
                "--- Static properties before the test\n+++ Static properties after the test\n",
            );
        }
    }

    /**
     * $_ENV and $_SERVER contain the environment variables, and these can be
     * secrets. This is why only the names of the elements that were changed are
     * reported, but not their values.
     *
     * @param array<string, array<string, mixed>> $before
     * @param array<string, array<string, mixed>> $after
     */
    private static function compareEnvironment(TestCase $test, Event\Emitter $emitter, array $before, array $after): void
    {
        $changes = [];

        foreach (['_ENV', '_SERVER'] as $variable) {
            if (!isset($before[$variable], $after[$variable]) ||
                self::isSameGlobalState($before[$variable], $after[$variable])) {
                continue;
            }

            foreach (GlobalStateChanges::asListOfNames('$' . $variable, $before[$variable], $after[$variable]) as $change) {
                $changes[] = '* ' . $change;
            }
        }

        if ($changes === []) {
            return;
        }

        $emitter->testConsideredRisky(
            $test->valueObjectForEvents(),
            "This test modified global state but was not expected to do so\n" .
            "Values are not shown because they can be secrets\n" .
            implode("\n", $changes),
        );
    }

    /**
     * @param array<mixed>     $before
     * @param array<mixed>     $after
     * @param non-empty-string $header
     */
    private static function compareSnapshotPart(TestCase $test, Event\Emitter $emitter, array $before, array $after, string $header): void
    {
        if (self::isSameGlobalState($before, $after)) {
            return;
        }

        $emitter->testConsideredRisky(
            $test->valueObjectForEvents(),
            "This test modified global state but was not expected to do so\n" .
            GlobalStateChanges::asDiff($before, $after, $header),
        );
    }

    /**
     * A class that was loaded while the test was running is only part of the
     * second snapshot. Its static properties are only considered to be modified
     * when they do not have their default value.
     *
     * @return array<string, array<string, mixed>>
     */
    private static function staticPropertiesWithoutUnmodifiedNewClasses(Snapshot $before, Snapshot $after): array
    {
        $staticProperties = [];
        $newClasses       = array_diff($after->classes(), $before->classes());

        foreach ($after->staticProperties() as $className => $properties) {
            if (in_array($className, $newClasses, true)) {
                $properties = self::withoutUnmodifiedStaticProperties($className, $properties);
            }

            if ($properties !== []) {
                $staticProperties[$className] = $properties;
            }
        }

        return $staticProperties;
    }

    /**
     * Inherited static properties are compared for the class that declares them.
     *
     * @param class-string         $className
     * @param array<string, mixed> $properties
     *
     * @return array<string, mixed>
     */
    private static function withoutUnmodifiedStaticProperties(string $className, array $properties): array
    {
        $class    = new ReflectionClass($className);
        $defaults = $class->getDefaultProperties();

        foreach ($properties as $name => $value) {
            $isInherited     = $class->getProperty($name)->getDeclaringClass()->getName() !== $className;
            $hasDefaultValue = array_key_exists($name, $defaults) && $value === $defaults[$name];

            if ($isInherited || $hasDefaultValue) {
                unset($properties[$name]);
            }
        }

        return $properties;
    }

    /**
     * A snapshot holds copies of objects, and two copies of an object are never
     * identical. This is why the serialized representations are compared.
     *
     * @param array<mixed> $before
     * @param array<mixed> $after
     */
    private static function isSameGlobalState(array $before, array $after): bool
    {
        if ($before === $after) {
            return true;
        }

        try {
            return serialize($before) === serialize($after);
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @return list<callable>
     */
    private static function activeExceptionHandlers(): array
    {
        $res = [];

        while (true) {
            $previousHandler = set_exception_handler(static fn (): null => null);
            restore_exception_handler();

            if ($previousHandler === null) {
                break;
            }
            $res[] = $previousHandler;
            restore_exception_handler();
        }
        $res = array_reverse($res);

        foreach ($res as $handler) {
            set_exception_handler($handler);
        }

        return $res;
    }
}
