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

namespace Humbug\PhpScoper\PhpParser\NodeVisitor\AttributeAppender;

use Humbug\PhpScoper\PhpParser\Framework\BeforeTraverseVisitor;
use Humbug\PhpScoper\PhpParser\Framework\EnterNodeVisitor;
use Humbug\PhpScoper\PhpParser\Framework\LeaveNodeVisitor;
use PhpParser\Node;
use PhpParser\NodeVisitorAbstract;
use function array_pop;
use function count;

/**
 * Appends the parent node as an attribute to each node. This allows to have
 * more context in the other visitors when inspecting a node.
 *
 * @private
 */
final class ParentNodeAppender extends NodeVisitorAbstract implements BeforeTraverseVisitor, EnterNodeVisitor, LeaveNodeVisitor
{
    private const PARENT_ATTRIBUTE = 'parent';

    /**
     * @var Node[]
     */
    private array $stack;

    public static function setParent(Node $node, Node $parent): void
    {
        $node->setAttribute(self::PARENT_ATTRIBUTE, $parent);
    }

    public static function hasParent(Node $node): bool
    {
        return $node->hasAttribute(self::PARENT_ATTRIBUTE);
    }

    public static function getParent(Node $node): Node
    {
        return $node->getAttribute(self::PARENT_ATTRIBUTE);
    }

    public static function findParent(Node $node): ?Node
    {
        return $node->hasAttribute(self::PARENT_ATTRIBUTE)
            ? $node->getAttribute(self::PARENT_ATTRIBUTE)
            : null;
    }

    /**
     * @param Node[] $nodes
     *
     * @return Node[]
     */
    public function beforeTraverse(array $nodes): array
    {
        $this->stack = [];

        return $nodes;
    }

    public static function getEnterNodeTypes(): array
    {
        return [Node::class];
    }

    public function enterNode(Node $node): null
    {
        if ([] !== $this->stack) {
            self::setParent($node, $this->stack[count($this->stack) - 1]);

            // In some cases, e.g. to replace a node content, we need to access
            // the child nodes early (i.e. before NodeVisitor::enterNode()) in
            // which case without the following they cannot be accessed to
            // with their parent node
            if ($node instanceof Node\Stmt\Const_) {
                foreach ($node->consts as $const) {
                    self::setParent($const, $node);
                    self::setParent($const->name, $const);
                }
            }

            if ($node instanceof Node\Stmt\ClassLike) {
                $name = $node->name;

                if (null !== $name) {
                    self::setParent($name, $node);
                }
            }
        }

        $this->stack[] = $node;

        return null;
    }

    public function leaveNode(Node $node): null
    {
        array_pop($this->stack);

        return null;
    }
}
