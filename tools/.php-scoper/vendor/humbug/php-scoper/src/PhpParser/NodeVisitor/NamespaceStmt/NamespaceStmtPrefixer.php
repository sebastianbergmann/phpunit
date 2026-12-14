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

namespace Humbug\PhpScoper\PhpParser\NodeVisitor\NamespaceStmt;

use Humbug\PhpScoper\PhpParser\Framework\EnterNodeVisitor;
use Humbug\PhpScoper\PhpParser\NamePrefix;
use Humbug\PhpScoper\Symbol\Reflector\SymbolReflector;
use PhpParser\Node;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\Namespace_;
use PhpParser\NodeVisitorAbstract;

/**
 * Prefixes the relevant namespaces.
 *
 * ```
 * namespace Foo;
 * ```
 *
 * =>
 *
 * ```
 * namespace Humbug\Foo;
 * ```
 *
 * @private
 */
final class NamespaceStmtPrefixer extends NodeVisitorAbstract implements EnterNodeVisitor
{
    public function __construct(
        private readonly string $prefix,
        private readonly SymbolReflector $symbolReflector,
        private readonly NamespaceStmtCollection $namespaceStatements,
    ) {
    }

    public static function getEnterNodeTypes(): array
    {
        return [Namespace_::class];
    }

    public function enterNode(Node $node): ?Node
    {
        return ($node instanceof Namespace_)
            ? $this->prefixNamespaceStmt($node)
            : null;
    }

    private function prefixNamespaceStmt(Namespace_ $namespace): Node
    {
        if ($this->shouldPrefixStmt($namespace)) {
            self::prefixStmt($namespace, $this->prefix);
        }

        $this->namespaceStatements->add($namespace);

        return $namespace;
    }

    private function shouldPrefixStmt(Namespace_ $namespace): bool
    {
        $name = $namespace->name;

        if ($this->symbolReflector->isExcludedNamespace((string) $name)) {
            return false;
        }

        return !NamePrefix::isPrefixed($name, $this->prefix);
    }

    private static function prefixStmt(Namespace_ $namespace, string $prefix): void
    {
        $originalName = $namespace->name;

        $namespace->name = Name::concat($prefix, $originalName);

        NamespaceManipulator::setOriginalName($namespace, $originalName);
    }
}
