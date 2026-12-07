<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\Framework\MockObject;

use function str_contains;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Small;
use PHPUnit\Framework\Attributes\Ticket;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

#[CoversNothing]
#[Small]
#[Group('test-doubles')]
#[Ticket('https://github.com/sebastianbergmann/phpunit/issues/7221')]
final class InvocationMockerTest extends TestCase
{
    /**
     * @return array<non-empty-string, array{non-empty-string}>
     */
    public static function provideNamesOfMethodsOtherThanWith(): array
    {
        $data = [];

        foreach (new ReflectionClass(InvocationMocker::class)->getMethods() as $method) {
            if ($method->getDeclaringClass()->getName() !== InvocationMocker::class) {
                continue;
            }

            if ($method->getName() === 'with') {
                continue;
            }

            $data[$method->getName()] = [$method->getName()];
        }

        return $data;
    }

    public function testDoesNotForbidNamedArgumentsForAllOfItsMethods(): void
    {
        $this->assertFalse(
            $this->forbidsNamedArguments(
                new ReflectionClass(InvocationMocker::class)->getDocComment(),
            ),
        );
    }

    public function testDoesNotForbidNamedArgumentsForWith(): void
    {
        $this->assertFalse(
            $this->forbidsNamedArguments(
                new ReflectionMethod(InvocationMocker::class, 'with')->getDocComment(),
            ),
        );
    }

    /**
     * @param non-empty-string $methodName
     */
    #[DataProvider('provideNamesOfMethodsOtherThanWith')]
    public function testForbidsNamedArgumentsForMethodOtherThanWith(string $methodName): void
    {
        $this->assertTrue(
            $this->forbidsNamedArguments(
                new ReflectionMethod(InvocationMocker::class, $methodName)->getDocComment(),
            ),
        );
    }

    private function forbidsNamedArguments(false|string $docComment): bool
    {
        if ($docComment === false) {
            return false;
        }

        return str_contains($docComment, '@no-named-arguments');
    }
}
