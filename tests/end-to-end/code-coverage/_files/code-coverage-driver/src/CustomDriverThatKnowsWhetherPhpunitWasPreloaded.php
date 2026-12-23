<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TestFixture\CodeCoverageDriver;

use function class_exists;
use SebastianBergmann\CodeCoverage\Data\RawCodeCoverageData;
use SebastianBergmann\CodeCoverage\Driver\Driver;
use SebastianBergmann\CodeCoverage\Report\Clover;

final class CustomDriverThatKnowsWhetherPhpunitWasPreloaded extends Driver
{
    private readonly bool $phpunitWasPreloaded;

    public function __construct()
    {
        // This class is not loaded before the code of PHPUnit and of its
        // dependencies is preloaded
        $this->phpunitWasPreloaded = class_exists(Clover::class, false);
    }

    public function name(): string
    {
        if ($this->phpunitWasPreloaded) {
            return 'driver created after preloading';
        }

        return 'driver created before preloading';
    }

    public function version(): string
    {
        return '1.0.0';
    }

    public function start(): void
    {
    }

    public function stop(): RawCodeCoverageData
    {
        return RawCodeCoverageData::fromLineCoverage([]);
    }
}
