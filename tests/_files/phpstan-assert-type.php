<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPStan\Testing;

use function function_exists;

/*
 * No-op stand-in for PHPStan's assertType() so that tests that use it to
 * verify type narrowing during static analysis can also be run by PHPUnit.
 *
 * The function is only declared when PHPStan's own implementation has not
 * already been loaded.
 */
if (!function_exists('PHPStan\Testing\assertType')) {
    /**
     * Asserts the static type of a value.
     *
     * @phpstan-pure
     *
     * @throws void
     */
    // the parameters are consumed by the analyser, not by the function body
    // @phpstan-ignore function.unusedParameter, function.unusedParameter
    function assertType(string $type, mixed $value): mixed
    {
        return null;
    }
}
