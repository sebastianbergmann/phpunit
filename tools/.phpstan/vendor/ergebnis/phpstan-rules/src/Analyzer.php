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

use Doctrine\ORM;
use PhpParser\Node;
use PHPStan\PhpDoc;
use PHPStan\PhpDocParser;
use PHPStan\Reflection;

/**
 * @internal
 */
final class Analyzer
{
    private const DOCTRINE_ANNOTATION_NAMES = [
        '@Doctrine\\ORM\\Mapping\\Entity',
        '@Doctrine\\ORM\\Mapping\\MappedSuperclass',
        '@Entity',
        '@MappedSuperclass',
        '@ORM\\Entity',
        '@ORM\\MappedSuperclass',
        '@ORM\\Mapping\\Entity',
        '@ORM\\Mapping\\MappedSuperclass',
    ];
    private const DOCTRINE_ATTRIBUTE_NAMES = [
        ORM\Mapping\Entity::class,
        ORM\Mapping\MappedSuperclass::class,
    ];

    public function hasNullDefaultValue(Node\Param $parameter): bool
    {
        if (!$parameter->default instanceof Node\Expr\ConstFetch) {
            return false;
        }

        return 'null' === $parameter->default->name->toLowerString();
    }

    /**
     * @param null|Node\ComplexType|Node\Identifier|Node\Name $typeDeclaration
     */
    public function isNullableTypeDeclaration($typeDeclaration): bool
    {
        if ($typeDeclaration instanceof Node\NullableType) {
            return true;
        }

        if ($typeDeclaration instanceof Node\UnionType) {
            foreach ($typeDeclaration->types as $type) {
                if (
                    $type instanceof Node\Identifier
                    && 'null' === $type->toLowerString()
                ) {
                    return true;
                }

                if (
                    $type instanceof Node\Name\FullyQualified
                    && $type->hasAttribute('originalName')
                ) {
                    $originalName = $type->getAttribute('originalName');

                    if (
                        $originalName instanceof Node\Name
                        && 'null' === $originalName->toLowerString()
                    ) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /**
     * @param list<string> $interfacesImplementedByContainers
     */
    public function isContainer(
        Reflection\ClassReflection $classReflection,
        array $interfacesImplementedByContainers
    ): bool {
        foreach ($interfacesImplementedByContainers as $interfaceImplementedByContainer) {
            if ($classReflection->isInterface()) {
                if ($classReflection->getName() === $interfaceImplementedByContainer) {
                    return true;
                }

                if ($classReflection->getNativeReflection()->isSubclassOf($interfaceImplementedByContainer)) {
                    return true;
                }
            }

            if ($classReflection->getNativeReflection()->implementsInterface($interfaceImplementedByContainer)) {
                return true;
            }
        }

        return false;
    }

    public function isDoctrineEntityOrMappedSuperclass(Reflection\ClassReflection $classReflection): bool
    {
        foreach ($classReflection->getNativeReflection()->getAttributes() as $attribute) {
            if (\in_array($attribute->getName(), self::DOCTRINE_ATTRIBUTE_NAMES, true)) {
                return true;
            }
        }

        $resolvedPhpDocBlock = $classReflection->getResolvedPhpDoc();

        if (!$resolvedPhpDocBlock instanceof PhpDoc\ResolvedPhpDocBlock) {
            return false;
        }

        foreach ($resolvedPhpDocBlock->getPhpDocNodes() as $phpDocNode) {
            foreach ($phpDocNode->children as $child) {
                if (!$child instanceof PhpDocParser\Ast\PhpDoc\PhpDocTagNode) {
                    continue;
                }

                if (\in_array($child->name, self::DOCTRINE_ANNOTATION_NAMES, true)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param null|Node\ComplexType|Node\Identifier|Node\Name $typeDeclaration
     *
     * @return list<Node\Name>
     */
    public function namesInTypeDeclaration($typeDeclaration): array
    {
        if ($typeDeclaration instanceof Node\Name) {
            return [
                $typeDeclaration,
            ];
        }

        if ($typeDeclaration instanceof Node\NullableType) {
            return $this->namesInTypeDeclaration($typeDeclaration->type);
        }

        if (
            $typeDeclaration instanceof Node\UnionType
            || $typeDeclaration instanceof Node\IntersectionType
        ) {
            $names = [];

            foreach ($typeDeclaration->types as $type) {
                $names = \array_merge(
                    $names,
                    $this->namesInTypeDeclaration($type),
                );
            }

            return $names;
        }

        return [];
    }
}
