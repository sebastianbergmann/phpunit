<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\Runner\Parallel;

use function assert;
use PHPUnit\Event\TestSuite\TestSuite;

/**
 * What makes a unit of work a part of a test class whose tests are divided
 * among workers (see TestClassDivider).
 *
 * A worker runs a part the way it runs a whole test class, and emits the
 * events that start and finish the test suite of the test class, and those of
 * its data provider methods, for each part. The test suites are reported only
 * once, however, and with all of their tests. This is what the ResultAggregator
 * needs to know for that: the test suites as a whole, and which of them the
 * next part continues.
 *
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 */
final readonly class TestClassPart
{
    /**
     * The test suite of the test class and the test suites of its data
     * provider methods, by name.
     *
     * @var array<non-empty-string, TestSuite>
     */
    private array $testSuites;

    /**
     * The names of the test suites that have tests in this part, or in a part
     * before it, as well as in the next part.
     *
     * @var array<non-empty-string, true>
     */
    private array $continuedTestSuites;
    private bool $isFirst;
    private bool $isLast;

    /**
     * @param array<non-empty-string, TestSuite> $testSuites
     * @param array<non-empty-string, true>      $continuedTestSuites
     */
    public function __construct(array $testSuites, array $continuedTestSuites, bool $isFirst, bool $isLast)
    {
        $this->testSuites          = $testSuites;
        $this->continuedTestSuites = $continuedTestSuites;
        $this->isFirst             = $isFirst;
        $this->isLast              = $isLast;
    }

    public function isFirst(): bool
    {
        return $this->isFirst;
    }

    public function isLast(): bool
    {
        return $this->isLast;
    }

    /**
     * Whether the tests of the test suite of the given name can be in more
     * than one part. The test suites that aggregate the repetitions or the
     * attempts of a test, and the examples of a property, are never divided.
     */
    public function hasTestSuite(string $name): bool
    {
        return isset($this->testSuites[$name]);
    }

    /**
     * The test suite of the given name with all of its tests, and not only
     * those that are in this part.
     */
    public function testSuite(string $name): TestSuite
    {
        assert(isset($this->testSuites[$name]));

        return $this->testSuites[$name];
    }

    /**
     * Whether the test suite of the given name is not finished when this part
     * is, because the next part has tests of it as well.
     */
    public function isContinuedByNextPart(string $name): bool
    {
        return isset($this->continuedTestSuites[$name]);
    }
}
