<?php

declare(strict_types=1);

/**
 * Copyright (c) 2018-2026 Andreas Möller
 *
 * For the full copyright and license information, please view
 * the LICENSE.md file that was distributed with this source code.
 *
 * @see https://github.com/ergebnis/phpstan-rules
 */

namespace Ergebnis\PHPStan\Rules;

use PhpParser\Node;
use PhpParser\NodeFinder;
use PHPStan\Parser;
use PHPStan\Reflection;

/**
 * @internal
 */
final class ParentClassAccessAnalyzer
{
    private Parser\Parser $parser;

    /**
     * @var array<string, list<Node>>
     */
    private array $accessNodesByClassName = [];

    public function __construct(Parser\Parser $parser)
    {
        $this->parser = $parser;
    }

    public function isConstantAccessedByParentClass(
        Reflection\ClassReflection $classReflection,
        string $constantName
    ): bool {
        foreach ($classReflection->getParents() as $parentClassReflection) {
            foreach ($this->accessNodesInScopeOf($parentClassReflection) as $node) {
                if (
                    $node instanceof Node\Expr\ClassConstFetch
                    && $node->name instanceof Node\Identifier
                    && $node->name->toString() === $constantName
                    && self::canReferToClass($node->class, $classReflection)
                ) {
                    return true;
                }
            }
        }

        return false;
    }

    public function isMethodAccessedByParentClass(
        Reflection\ClassReflection $classReflection,
        string $methodName
    ): bool {
        $lowercasedMethodName = \strtolower($methodName);

        foreach ($classReflection->getParents() as $parentClassReflection) {
            $parentClassDeclaresPrivateMethod = self::declaresPrivateMethod(
                $parentClassReflection,
                $methodName,
            );

            foreach ($this->accessNodesInScopeOf($parentClassReflection) as $node) {
                if ($node instanceof Node\Expr\New_) {
                    if (
                        '__construct' === $lowercasedMethodName
                        && self::canReferToClass($node->class, $classReflection)
                    ) {
                        return true;
                    }

                    continue;
                }

                if ($node instanceof Node\Expr\Clone_) {
                    if ('__clone' === $lowercasedMethodName) {
                        return true;
                    }

                    continue;
                }

                if ($node instanceof Node\Expr\StaticCall) {
                    if (
                        $node->name instanceof Node\Identifier
                        && $node->name->toLowerString() === $lowercasedMethodName
                        && self::canReferToClass($node->class, $classReflection)
                    ) {
                        return true;
                    }

                    continue;
                }

                /**
                 * PHP prefers a private method of the calling class over a method of a child class.
                 */
                if ($parentClassDeclaresPrivateMethod) {
                    continue;
                }

                if (
                    (
                        $node instanceof Node\Expr\MethodCall
                        || $node instanceof Node\Expr\NullsafeMethodCall
                    )
                    && $node->name instanceof Node\Identifier
                    && $node->name->toLowerString() === $lowercasedMethodName
                ) {
                    return true;
                }
            }
        }

        return false;
    }

    public function isPropertyAccessedByParentClass(
        Reflection\ClassReflection $classReflection,
        string $propertyName
    ): bool {
        foreach ($classReflection->getParents() as $parentClassReflection) {
            $parentClassDeclaresPrivateProperty = self::declaresPrivateProperty(
                $parentClassReflection,
                $propertyName,
            );

            foreach ($this->accessNodesInScopeOf($parentClassReflection) as $node) {
                if ($node instanceof Node\Expr\StaticPropertyFetch) {
                    if (
                        $node->name instanceof Node\Identifier
                        && $node->name->toString() === $propertyName
                        && self::canReferToClass($node->class, $classReflection)
                    ) {
                        return true;
                    }

                    continue;
                }

                /**
                 * PHP prefers a private property of the accessing class over a property of a child class.
                 */
                if ($parentClassDeclaresPrivateProperty) {
                    continue;
                }

                if (
                    (
                        $node instanceof Node\Expr\PropertyFetch
                        || $node instanceof Node\Expr\NullsafePropertyFetch
                    )
                    && $node->name instanceof Node\Identifier
                    && $node->name->toString() === $propertyName
                ) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @return list<Node>
     */
    private function accessNodesInScopeOf(Reflection\ClassReflection $classReflection): array
    {
        $accessNodes = $this->accessNodesIn($classReflection);

        foreach ($classReflection->getTraits(true) as $traitReflection) {
            $accessNodes = \array_merge(
                $accessNodes,
                $this->accessNodesIn($traitReflection),
            );
        }

        return $accessNodes;
    }

    /**
     * @return list<Node>
     */
    private function accessNodesIn(Reflection\ClassReflection $classReflection): array
    {
        $className = $classReflection->getName();

        if (!\array_key_exists($className, $this->accessNodesByClassName)) {
            $this->accessNodesByClassName[$className] = $this->findAccessNodesIn($classReflection);
        }

        return $this->accessNodesByClassName[$className];
    }

    /**
     * @return list<Node>
     */
    private function findAccessNodesIn(Reflection\ClassReflection $classReflection): array
    {
        $fileName = $classReflection->getFileName();

        if (
            $classReflection->isBuiltin()
            || !\is_string($fileName)
        ) {
            return [];
        }

        $nodeFinder = new NodeFinder();

        $className = $classReflection->getName();

        $classLikes = $nodeFinder->find($this->parser->parseFile($fileName), static function (Node $node) use ($className): bool {
            return $node instanceof Node\Stmt\ClassLike
                && $node->namespacedName instanceof Node\Name
                && $node->namespacedName->toString() === $className;
        });

        $isAccessNode = static function (Node $node): bool {
            return $node instanceof Node\Expr\ClassConstFetch
                || $node instanceof Node\Expr\Clone_
                || $node instanceof Node\Expr\MethodCall
                || $node instanceof Node\Expr\New_
                || $node instanceof Node\Expr\NullsafeMethodCall
                || $node instanceof Node\Expr\NullsafePropertyFetch
                || $node instanceof Node\Expr\PropertyFetch
                || $node instanceof Node\Expr\StaticCall
                || $node instanceof Node\Expr\StaticPropertyFetch;
        };

        $anonymousClasses = $nodeFinder->find($classLikes, static function (Node $node): bool {
            return $node instanceof Node\Stmt\Class_
                && $node->isAnonymous();
        });

        $accessNodesInAnonymousClasses = $nodeFinder->find(
            $anonymousClasses,
            $isAccessNode,
        );

        return \array_values(\array_filter(
            $nodeFinder->find(
                $classLikes,
                $isAccessNode,
            ),
            static function (Node $node) use ($accessNodesInAnonymousClasses): bool {
                return !\in_array(
                    $node,
                    $accessNodesInAnonymousClasses,
                    true,
                );
            },
        ));
    }

    private static function canReferToClass(
        Node $class,
        Reflection\ClassReflection $classReflection
    ): bool {
        if ($class instanceof Node\Name) {
            return 'static' === $class->toLowerString()
                || \strtolower($classReflection->getName()) === $class->toLowerString();
        }

        return $class instanceof Node\Expr;
    }

    private static function declaresPrivateMethod(
        Reflection\ClassReflection $classReflection,
        string $methodName
    ): bool {
        $nativeReflection = $classReflection->getNativeReflection();

        if (!$nativeReflection->hasMethod($methodName)) {
            return false;
        }

        $method = $nativeReflection->getMethod($methodName);

        return $method->isPrivate()
            && $method->getDeclaringClass()->getName() === $classReflection->getName();
    }

    private static function declaresPrivateProperty(
        Reflection\ClassReflection $classReflection,
        string $propertyName
    ): bool {
        $nativeReflection = $classReflection->getNativeReflection();

        if (!$nativeReflection->hasProperty($propertyName)) {
            return false;
        }

        $property = $nativeReflection->getProperty($propertyName);

        return $property->isPrivate()
            && $property->getDeclaringClass()->getName() === $classReflection->getName();
    }
}
