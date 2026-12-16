<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\Runner\TestRunHistory;

use PHPUnit\Event\Code\Test;
use PHPUnit\Framework\Reorderable;
use PHPUnit\Framework\TestCase;
use PHPUnit\Util\Sanitizer;

/**
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 */
final readonly class TestRunHistoryId
{
    private string $id;

    public static function fromTest(Test $test): self
    {
        return new self($test->sortId());
    }

    public static function fromReorderable(Reorderable $reorderable): self
    {
        return new self($reorderable->sortId());
    }

    /**
     * Identifies what is recorded for a test class itself and not for one of
     * its tests: the time that was spent in its before-first-test methods and
     * in its after-last-test methods.
     *
     * @param class-string<TestCase> $testClass
     */
    public static function fromTestClass(string $testClass): self
    {
        return new self($testClass);
    }

    /**
     * For use in PHPUnit tests only!
     *
     * @param class-string<TestCase> $class
     */
    public static function fromTestClassAndMethodName(string $class, string $methodName): self
    {
        return new self($class . '::' . $methodName);
    }

    private function __construct(string $id)
    {
        /*
         * The test run history is stored as JSON, which cannot represent a
         * string that is not valid UTF-8, for instance because of the name of
         * a data set.
         */
        $this->id = Sanitizer::escapeInvalidUtf8($id);
    }

    public function asString(): string
    {
        return $this->id;
    }
}
