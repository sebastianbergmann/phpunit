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
use PHPUnit\Metadata\Parser\Registry as MetadataRegistry;

/**
 * Decides whether the tests of a test class may be divided among workers.
 *
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 */
final class Divisibility
{
    /**
     * @var array<class-string, bool>
     */
    private array $classes = [];

    /**
     * A test class requests that its tests are divided among workers when it,
     * or one of its ancestors, is attributed with #[RunTestsInParallel].
     *
     * @param class-string $className
     */
    public function isRequestedFor(string $className): bool
    {
        if (isset($this->classes[$className])) {
            return $this->classes[$className];
        }

        $isRequested = false;
        $class       = $className;

        do {
            if (MetadataRegistry::parser()->forClass($class)->isRunTestsInParallel()->isNotEmpty()) {
                $isRequested = true;

                break;
            }
        } while (($class = get_parent_class($class)) !== false);

        $this->classes[$className] = $isRequested;

        return $isRequested;
    }
}
