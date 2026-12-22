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

use function assert;
use function class_exists;
use function is_subclass_of;
use function sprintf;
use ReflectionClass;
use SebastianBergmann\CodeCoverage\Driver\Driver;
use SebastianBergmann\CodeCoverage\Driver\Granularity;
use SebastianBergmann\CodeCoverage\Driver\Selector;
use SebastianBergmann\CodeCoverage\Exception as CodeCoverageException;
use SebastianBergmann\CodeCoverage\Filter;

/**
 * Creates the code coverage driver that is configured, or selects one when none
 * is configured: in the test runner's process, in the child process of a test
 * that is run in a separate process, and in the process that runs a PHPT test.
 *
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 */
final readonly class CodeCoverageDriverFactory
{
    /**
     * @throws CodeCoverageDriverException
     * @throws CodeCoverageException
     *
     * @phpstan-ignore return.internalClass
     */
    public function create(Filter $filter, bool $branchCoverage, bool $pathCoverage, ?string $driverClass): Driver
    {
        $granularity = $this->granularity($branchCoverage, $pathCoverage);

        if ($driverClass !== null) {
            return $this->instantiateDriver($driverClass, $filter, $granularity);
        }

        return (new Selector)->select($filter, $granularity);
    }

    /**
     * @phpstan-ignore return.internalClass
     */
    private function instantiateDriver(string $driverClass, Filter $filter, Granularity $granularity): Driver
    {
        if (!class_exists($driverClass)) {
            throw new CodeCoverageDriverException(
                sprintf(
                    'Configured code coverage driver class "%s" does not exist',
                    $driverClass,
                ),
            );
        }

        /** @phpstan-ignore classConstant.internalClass */
        if (!is_subclass_of($driverClass, Driver::class)) {
            throw new CodeCoverageDriverException(
                sprintf(
                    'Configured code coverage driver class "%s" does not extend %s',
                    $driverClass,
                    /** @phpstan-ignore classConstant.internalClass */
                    Driver::class,
                ),
            );
        }

        $reflection = new ReflectionClass($driverClass);

        if (!$reflection->isInstantiable()) {
            throw new CodeCoverageDriverException(
                sprintf(
                    'Configured code coverage driver class "%s" is not instantiable',
                    $driverClass,
                ),
            );
        }

        $constructor = $reflection->getConstructor();

        if ($constructor !== null && $constructor->getNumberOfRequiredParameters() > 0) {
            $driver = $reflection->newInstance($filter);
        } else {
            $driver = $reflection->newInstance();
        }

        /** @phpstan-ignore instanceof.internalClass */
        assert($driver instanceof Driver);

        /** @phpstan-ignore method.internalClass */
        $driver->setGranularity($granularity);

        return $driver;
    }

    private function granularity(bool $branchCoverage, bool $pathCoverage): Granularity
    {
        if ($pathCoverage) {
            return Granularity::LineBranchAndPath;
        }

        if ($branchCoverage) {
            return Granularity::LineAndBranch;
        }

        return Granularity::Line;
    }
}
