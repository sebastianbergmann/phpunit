<?php

declare(strict_types=1);

/*
 * This file is part of the humbug/php-scoper package.
 *
 * Copyright (c) 2017 Théo FIDRY <theo.fidry@gmail.com>,
 *                    Pádraic Brady <padraic.brady@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Humbug\PhpScoper\Symbol\Reflector;

/**
 * Tells how a class, function or constant is scoped.
 *
 * A symbol is internal when PHP or one of its extensions provides it, excluded
 * when it is not prefixed (internal symbols included), and exposed when it is
 * prefixed but can still be used under its original name.
 */
interface SymbolReflector
{
    /**
     * Whether the namespace of the given symbol is excluded.
     */
    public function belongsToExcludedNamespace(string $name): bool;

    public function isFunctionInternal(string $name): bool;

    public function isFunctionExcluded(string $name): bool;

    public function isClassInternal(string $name): bool;

    public function isClassExcluded(string $name): bool;

    public function isConstantInternal(string $name): bool;

    public function isExposedFunction(string $resolvedName): bool;

    /**
     * Whether the function is exposed by the "expose-global-functions" setting,
     * ignoring the other exposure settings.
     */
    public function isExposedFunctionFromGlobalNamespace(string $resolvedName): bool;

    public function isExposedClass(string $resolvedName): bool;

    /**
     * Whether the class is exposed by the "expose-global-classes" setting,
     * ignoring the other exposure settings.
     */
    public function isExposedClassFromGlobalNamespace(string $resolvedName): bool;

    public function isExposedConstant(string $name): bool;

    /**
     * Whether the constant is listed by name in the exposed or excluded
     * constants. Regexes and namespaces are not checked.
     */
    public function isConstantExposedOrExcludedByName(string $name): bool;

    /**
     * Whether the constant is exposed by the "expose-global-constants" setting,
     * ignoring the other exposure settings.
     */
    public function isExposedConstantFromGlobalNamespace(string $constantName): bool;

    /**
     * Whether the given namespace or one of its parent namespaces, is excluded.
     */
    public function isExcludedNamespace(string $name): bool;

    public function belongsToGlobalNamespace(string $symbolName): bool;
}
