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

use Humbug\PhpScoper\PhpParser\Framework\AfterTraverseVisitor;
use Humbug\PhpScoper\PhpParser\Framework\BeforeTraverseVisitor;
use Humbug\PhpScoper\PhpParser\Framework\EnterNodeVisitor;
use Humbug\PhpScoper\PhpParser\Framework\LeaveNodeVisitor;
use InvalidArgumentException;
use LogicException;
use PhpParser\Node;
use PhpParser\NodeTraverserInterface;
use PhpParser\NodeVisitor;
use function array_map;
use function array_reverse;
use function implode;
use function is_a;
use function is_array;
use function sprintf;

/**
 * @private
 */
final class SimpleNodeTraverser implements NodeTraverserInterface
{
    /**
     * @var array<string, array<class-string<Node>, list<int>>>
     */
    private static array $enterNodeVisitorPositionsByKey = [];

    /**
     * @var array<class-string<Node>, array<int, EnterNodeVisitor>>
     */
    private array $enterNodeVisitorsByNodeClass = [];

    /**
     * @param list<BeforeTraverseVisitor> $beforeTraverseVisitors
     * @param list<EnterNodeVisitor>      $enterNodeVisitors
     * @param list<LeaveNodeVisitor>      $reversedLeaveNodeVisitors
     * @param list<AfterTraverseVisitor>  $reversedAfterTraverseVisitors
     */
    public function __construct(
        private readonly array $beforeTraverseVisitors,
        private readonly array $enterNodeVisitors,
        private readonly string $enterNodeVisitorsKey,
        private readonly array $reversedLeaveNodeVisitors,
        private readonly array $reversedAfterTraverseVisitors,
    ) {
    }

    /**
     * @param array<NodeVisitor> $visitors
     */
    public static function create(array $visitors): self
    {
        $beforeTraverseVisitors = [];
        $enterNodeVisitors = [];
        $leaveNodeVisitors = [];
        $afterTraverseVisitors = [];

        foreach ($visitors as $visitor) {
            self::assertImplementsAVisitorInterface($visitor);

            if ($visitor instanceof BeforeTraverseVisitor) {
                $beforeTraverseVisitors[] = $visitor;
            }

            if ($visitor instanceof EnterNodeVisitor) {
                $enterNodeVisitors[] = $visitor;
            }

            if ($visitor instanceof LeaveNodeVisitor) {
                $leaveNodeVisitors[] = $visitor;
            }

            if ($visitor instanceof AfterTraverseVisitor) {
                $afterTraverseVisitors[] = $visitor;
            }
        }

        return new self(
            $beforeTraverseVisitors,
            $enterNodeVisitors,
            implode(
                ',',
                array_map(
                    static fn (EnterNodeVisitor $visitor) => $visitor::class,
                    $enterNodeVisitors,
                ),
            ),
            array_reverse($leaveNodeVisitors),
            array_reverse($afterTraverseVisitors),
        );
    }

    public function addVisitor(NodeVisitor $visitor): never
    {
        throw new LogicException('The visitors are set at the creation of the traverser.');
    }

    public function removeVisitor(NodeVisitor $visitor): never
    {
        throw new LogicException('The visitors are set at the creation of the traverser.');
    }

    public function traverse(array $nodes): array
    {
        foreach ($this->beforeTraverseVisitors as $visitor) {
            $nodes = $visitor->beforeTraverse($nodes) ?? $nodes;
        }

        /** @var Node[] $nodes */
        $nodes = $this->traverseArray($nodes);

        foreach ($this->reversedAfterTraverseVisitors as $visitor) {
            $nodes = $visitor->afterTraverse($nodes) ?? $nodes;
        }

        return $nodes;
    }

    /**
     * @param array<mixed> $nodes
     *
     * @return array<mixed>
     */
    private function traverseArray(array $nodes): array
    {
        foreach ($nodes as $index => $node) {
            if (!($node instanceof Node)) {
                continue;
            }

            $replacement = $this->enterNode($node);

            if (null !== $replacement) {
                $nodes[$index] = $node = $replacement;
            }

            $this->traverseChildren($node);

            $replacement = $this->leaveNode($node);

            if (null !== $replacement) {
                $nodes[$index] = $replacement;
            }
        }

        return $nodes;
    }

    private function traverseChildren(Node $node): void
    {
        foreach ($node->getSubNodeNames() as $name) {
            $subNode = $node->{$name};

            if (is_array($subNode)) {
                $node->{$name} = $this->traverseArray($subNode);

                continue;
            }

            if (!($subNode instanceof Node)) {
                continue;
            }

            $replacement = $this->enterNode($subNode);

            if (null !== $replacement) {
                $subNode = $node->{$name} = $replacement;
            }

            $this->traverseChildren($subNode);

            $replacement = $this->leaveNode($subNode);

            if (null !== $replacement) {
                $node->{$name} = $replacement;
            }
        }
    }

    private function enterNode(Node $node): ?Node
    {
        // A cache: not caching gives the same result.
        // @infection-ignore AssignCoalesce
        $visitors = $this->enterNodeVisitorsByNodeClass[$node::class] ??= $this->findEnterNodeVisitors($node::class);

        foreach ($visitors as $position => $visitor) {
            $result = $visitor->enterNode($node);

            if (null !== $result) {
                // Only a node is supported: the other values PHP-Parser allows,
                // e.g. NodeVisitor::REMOVE_NODE, are not handled.
                return $this->enterReplacedNode($result, $position);
            }
        }

        return null;
    }

    private function leaveNode(Node $node): ?Node
    {
        $replacement = null;

        foreach ($this->reversedLeaveNodeVisitors as $visitor) {
            $result = $visitor->leaveNode($node);

            if (null !== $result) {
                // Only a node is supported: the other values PHP-Parser allows,
                // e.g. NodeVisitor::REMOVE_NODE, are not handled.
                $node = $replacement = $result;
            }
        }

        return $replacement;
    }

    private function enterReplacedNode(Node $node, int $replacedAt): Node
    {
        // A cache: not caching gives the same result.
        // @infection-ignore AssignCoalesce
        $visitors = $this->enterNodeVisitorsByNodeClass[$node::class] ??= $this->findEnterNodeVisitors($node::class);

        foreach ($visitors as $position => $visitor) {
            if ($position <= $replacedAt) {
                continue;
            }

            $result = $visitor->enterNode($node);

            if (null !== $result) {
                return $this->enterReplacedNode($result, $position);
            }
        }

        return $node;
    }

    /**
     * @param class-string<Node> $nodeClass
     *
     * @return array<int, EnterNodeVisitor>
     */
    private function findEnterNodeVisitors(string $nodeClass): array
    {
        // A cache: not caching gives the same result.
        // @infection-ignore AssignCoalesce
        $positions = self::$enterNodeVisitorPositionsByKey[$this->enterNodeVisitorsKey][$nodeClass]
            ??= self::findEnterNodeVisitorPositions($this->enterNodeVisitors, $nodeClass);

        $visitors = [];

        foreach ($positions as $position) {
            $visitors[$position] = $this->enterNodeVisitors[$position];
        }

        return $visitors;
    }

    /**
     * @param list<EnterNodeVisitor> $visitors
     * @param class-string<Node>     $nodeClass
     *
     * @return list<int>
     */
    private static function findEnterNodeVisitorPositions(array $visitors, string $nodeClass): array
    {
        $positions = [];

        foreach ($visitors as $position => $visitor) {
            if (self::entersNodeClass($visitor, $nodeClass)) {
                $positions[] = $position;
            }
        }

        return $positions;
    }

    /**
     * @param class-string<Node> $nodeClass
     */
    private static function entersNodeClass(EnterNodeVisitor $visitor, string $nodeClass): bool
    {
        foreach ($visitor::getEnterNodeTypes() as $nodeType) {
            if (is_a($nodeClass, $nodeType, true)) {
                return true;
            }
        }

        return false;
    }

    private static function assertImplementsAVisitorInterface(object $visitor): void
    {
        if (
            $visitor instanceof BeforeTraverseVisitor
            || $visitor instanceof EnterNodeVisitor
            || $visitor instanceof LeaveNodeVisitor
            || $visitor instanceof AfterTraverseVisitor
        ) {
            return;
        }

        throw new InvalidArgumentException(
            sprintf(
                'The visitor "%s" must implement at least one of "%s", "%s", "%s" or "%s".',
                $visitor::class,
                BeforeTraverseVisitor::class,
                EnterNodeVisitor::class,
                LeaveNodeVisitor::class,
                AfterTraverseVisitor::class,
            ),
        );
    }
}
