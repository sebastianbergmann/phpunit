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

namespace Humbug\PhpScoper\PhpParser\Traverser;

use PhpParser\Node;
use PhpParser\NodeTraverser as PhpParserNodeTraverser;
use PhpParser\NodeTraverserInterface;
use PhpParser\NodeVisitor;
use PhpParser\NodeVisitor\CloningVisitor;

/**
 * Traverses a clone of the given nodes, leaving the original ones untouched,
 * e.g. for the format-preserving printer which needs the original statements.
 *
 * @private
 */
final readonly class CloningNodeTraverser implements NodeTraverserInterface
{
    public function __construct(private NodeTraverserInterface $decoratedTraverser)
    {
    }

    public function addVisitor(NodeVisitor $visitor): void
    {
        $this->decoratedTraverser->addVisitor($visitor);
    }

    public function removeVisitor(NodeVisitor $visitor): void
    {
        $this->decoratedTraverser->removeVisitor($visitor);
    }

    public function traverse(array $nodes): array
    {
        return $this->decoratedTraverser->traverse(
            self::cloneStatements($nodes),
        );
    }

    /**
     * @param Node[] $nodes
     *
     * @return Node[]
     */
    private static function cloneStatements(array $nodes): array
    {
        return (new PhpParserNodeTraverser(new CloningVisitor()))->traverse($nodes);
    }
}
