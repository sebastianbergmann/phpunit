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

use Humbug\PhpScoper\PhpParser\Node\NameFactory;
use Humbug\PhpScoper\PhpParser\Node\NodeAttributes;
use PhpParser\Node;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Declare_;
use PhpParser\Node\Stmt\GroupUse;
use PhpParser\Node\Stmt\InlineHTML;
use PhpParser\Node\Stmt\Namespace_;
use PhpParser\Node\Stmt\Use_;
use PhpParser\Node\UseItem;
use PhpParser\NodeTraverserInterface;
use PhpParser\NodeVisitor;
use function array_map;
use function array_slice;
use function array_splice;
use function array_values;
use function count;
use function str_starts_with;

/**
 * Normalises the statements of a file before traversing them: wraps them in a
 * namespace when they have none and splits the group use statements. The node
 * visitors therefore only deal with namespaced statements and single use
 * statements.
 *
 * @private
 */
final readonly class NormalizingNodeTraverser implements NodeTraverserInterface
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
        $nodes = $this->wrapInNamespace($nodes);
        $nodes = $this->replaceGroupUseStatements($nodes);

        return $this->decoratedTraverser->traverse($nodes);
    }

    /**
     * Wrap the statements in a namespace when necessary:.
     *
     * ```php
     * #!/usr/bin/env php
     * <?php declare(strict_types=1);
     *
     * // A small comment
     *
     * if (\true) {
     *  echo "yo";
     * }
     * ```
     *
     * Will result in:
     *
     * ```php
     * #!/usr/bin/env php
     * <?php declare(strict_types=1);
     *
     * // A small comment
     *
     * namespace {
     *     if (\true) {
     *      echo "yo";
     *     }
     * }
     * ```
     *
     * @param Node[] $nodes
     *
     * @return Node[]
     */
    private function wrapInNamespace(array $nodes): array
    {
        if ([] === $nodes) {
            return $nodes;
        }

        $nodes = array_values($nodes);

        foreach ($nodes as $node) {
            if ($node instanceof Declare_ || $node instanceof InlineHTML) {
                continue;
            }

            if ($node instanceof Namespace_) {
                break;
            }

            $namespaceStartIndex = self::findNamespaceStartIndex($nodes);
            /** @var Stmt[] $wrappedStatements */
            $wrappedStatements = array_slice($nodes, $namespaceStartIndex);

            array_splice(
                $nodes,
                $namespaceStartIndex,
                count($wrappedStatements),
                [new Namespace_(stmts: $wrappedStatements)],
            );

            break;
        }

        return $nodes;
    }

    /**
     * @param list<Node> $nodes
     */
    private static function findNamespaceStartIndex(array $nodes): int
    {
        foreach ($nodes as $index => $node) {
            if ($node instanceof Declare_ || self::isShebang($index, $node)) {
                continue;
            }

            return $index;
        }

        return count($nodes);
    }

    private static function isShebang(int $index, Node $node): bool
    {
        return 0 === $index
            && $node instanceof InlineHTML
            && str_starts_with($node->value, '#!');
    }

    /**
     * @param Node[] $nodes
     *
     * @return Node[]
     */
    private function replaceGroupUseStatements(array $nodes): array
    {
        foreach ($nodes as $node) {
            if (!($node instanceof Namespace_)) {
                continue;
            }

            $statements = $node->stmts;

            $newStatements = [];

            foreach ($statements as $statement) {
                if ($statement instanceof GroupUse) {
                    $uses_ = $this->createUses_($statement);

                    array_splice(
                        $newStatements,
                        count($newStatements),
                        length: 0,
                        replacement: $uses_,
                    );
                } else {
                    $newStatements[] = $statement;
                }
            }

            $node->stmts = $newStatements;
        }

        return $nodes;
    }

    /**
     * @return Use_[]
     */
    private function createUses_(GroupUse $node): array
    {
        return array_map(
            static fn (UseItem $use): Use_ => self::createUseNode($use, $node),
            $node->uses,
        );
    }

    private static function createUseNode(UseItem $use, GroupUse $groupUse): Use_
    {
        $newUseItem = self::prefixName($use, $groupUse);

        return new Use_(
            [$newUseItem],
            $groupUse->type,
            $groupUse->getAttributes(),
        );
    }

    private static function prefixName(UseItem $use, GroupUse $groupUse): UseItem
    {
        $prefixedName = NameFactory::concat(
            $groupUse->prefix,
            $use->name,
        );

        return new UseItem(
            $prefixedName,
            $use->alias,
            $use->type,
            NodeAttributes::copyWithoutOriginalNode($use),
        );
    }
}
