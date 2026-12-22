<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TestFixture\PhptConfiguredCodeCoverageDriver;

use function defined;
use SebastianBergmann\CodeCoverage\Data\RawCodeCoverageData;
use SebastianBergmann\CodeCoverage\Driver\Driver;
use SebastianBergmann\CodeCoverage\Filter;

/**
 * Reports line 16 of each file of the filter as executed, but only in a child
 * process.
 */
final class DriverThatReportsFilesOfFilter extends Driver
{
    private readonly Filter $filter;

    public function __construct(Filter $filter)
    {
        $this->filter = $filter;
    }

    public function name(): string
    {
        return 'DriverThatReportsFilesOfFilter';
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
        $data = [];

        if (defined('PHPUNIT_CHILD_PROCESS')) {
            foreach ($this->filter->files() as $file) {
                $data[$file] = [16 => self::LINE_EXECUTED];
            }
        }

        return RawCodeCoverageData::fromLineCoverage($data);
    }
}
