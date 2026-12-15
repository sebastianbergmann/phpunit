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

use function get_parent_class;
use PHPUnit\Framework\TestCase;
use PHPUnit\Metadata\Parser\Registry as MetadataRegistry;

/**
 * Decides whether a test must not be run alongside other tests.
 *
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 */
final class Exclusivity
{
    /**
     * @var array<class-string, bool>
     */
    private array $classes = [];

    /**
     * A test requests not to be run alongside other tests when its test
     * method, its test class, or one of the ancestors of its test class is
     * attributed with #[DoNotRunInParallel].
     *
     * The tests of a test class are never divided, so a single test that
     * requests this affects all tests of its test class.
     */
    public function isRequestedFor(TestCase $test): bool
    {
        if ($this->isRequestedForClass($test::class)) {
            return true;
        }

        return MetadataRegistry::parser()->forMethod($test::class, $test->name())->isDoNotRunInParallel()->isNotEmpty();
    }

    /**
     * @param class-string $className
     */
    private function isRequestedForClass(string $className): bool
    {
        if (isset($this->classes[$className])) {
            return $this->classes[$className];
        }

        $isRequested = false;
        $class       = $className;

        do {
            if (MetadataRegistry::parser()->forClass($class)->isDoNotRunInParallel()->isNotEmpty()) {
                $isRequested = true;

                break;
            }
        } while (($class = get_parent_class($class)) !== false);

        $this->classes[$className] = $isRequested;

        return $isRequested;
    }
}
