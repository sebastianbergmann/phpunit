<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\Runner\Phpt;

use function array_keys;
use PHPUnit\Runner\CodeCoverageDriverException;
use PHPUnit\Runner\CodeCoverageDriverFactory;
use PHPUnit\TextUI\Configuration\Configuration;
use PHPUnit\TextUI\Configuration\SourceMapper;
use SebastianBergmann\CodeCoverage\CodeCoverage;
use SebastianBergmann\CodeCoverage\Exception;
use SebastianBergmann\CodeCoverage\Filter;

/**
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 *
 * @codeCoverageIgnore
 */
final readonly class CodeCoverageBootstrapper
{
    /**
     * Returns null when no code coverage driver is available. The main process
     * then emits a warning because no code coverage data has been collected.
     *
     * The configuration is only available when a code coverage driver is
     * configured. That driver is then used, and it is passed the files that are
     * subject to code coverage analysis. Otherwise, the main process filters
     * the data that is collected.
     *
     * @param ?non-empty-string $codeCoverageCacheDirectory
     */
    public static function bootstrap(?string $codeCoverageCacheDirectory, bool $branchCoverage, bool $pathCoverage, ?Configuration $configuration): ?CodeCoverage
    {
        $filter      = new Filter;
        $driverClass = null;

        if ($configuration !== null) {
            $filter->includeFiles(array_keys((new SourceMapper)->mapForCodeCoverage($configuration->source())));

            if ($configuration->hasCoverageDriver()) {
                $driverClass = $configuration->coverageDriver();
            }
        }

        try {
            $driver = (new CodeCoverageDriverFactory)->create($filter, $branchCoverage, $pathCoverage, $driverClass);
        } catch (CodeCoverageDriverException|Exception) {
            return null;
        }

        $coverage = new CodeCoverage($driver, $filter);

        if ($codeCoverageCacheDirectory !== null) {
            $coverage->cacheStaticAnalysis($codeCoverageCacheDirectory);
        }

        return $coverage;
    }
}
