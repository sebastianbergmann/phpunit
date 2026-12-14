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

namespace Humbug\PhpScoper\PhpParser\NodeVisitor;

use Humbug\PhpScoper\PhpParser\Framework\AfterTraverseVisitor;
use Humbug\PhpScoper\PhpParser\Node\NodeAttributes;
use Humbug\PhpScoper\PhpParser\NodeVisitor\AttributeAppender\ParentNodeAppender;
use Humbug\PhpScoper\PhpParser\Throwable\UnexpectedParsingScenario;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\BinaryOp;
use PhpParser\Node\Expr\BinaryOp\BooleanAnd;
use PhpParser\Node\Expr\BinaryOp\BooleanOr;
use PhpParser\Node\Expr\BinaryOp\Equal;
use PhpParser\Node\Expr\BinaryOp\Identical;
use PhpParser\Node\Expr\BinaryOp\LogicalAnd;
use PhpParser\Node\Expr\BinaryOp\LogicalOr;
use PhpParser\Node\Expr\BinaryOp\NotEqual;
use PhpParser\Node\Expr\BinaryOp\NotIdentical;
use PhpParser\Node\Expr\BooleanNot;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\ElseIf_;
use PhpParser\Node\Stmt\If_;
use PhpParser\NodeFinder;
use PhpParser\NodeVisitorAbstract;
use function ltrim;
use function strtolower;

/**
 * Ensures that when a `function_exists` function call for an excluded function within an if
 * statement is found, it adds another `function_exists` call to the if statement.
 *
 * This is to ensure function declaration polyfills work fine even if several declarations
 * can be found.
 *
 * For example:
 *
 * ```
 * if (!function_exists('str_replace')) {
 *     function str_replace() { ... }
 * }
 * ```
 *
 * Will be changed to:
 *
 * ```
 * if (!function_exists('str_replace') && !function_exists('Humbug\str_replace')) {
 *     function str_replace() { ... }
 * }
 * ```
 *
 * @internal
 */
final class ExcludedFunctionExistsEnricher extends NodeVisitorAbstract implements AfterTraverseVisitor
{
    public function __construct(
        private readonly string $prefix,
        private readonly ExcludedFunctionExistsStringNodeStack $excludedFunctionExistsStringNodeStack,
    ) {
    }

    /**
     * @param Node[] $nodes
     */
    public function afterTraverse(array $nodes): null
    {
        $strings = $this->excludedFunctionExistsStringNodeStack->fetch();

        foreach ($strings as $string) {
            $this->addScopedFunctionExistsCondition($string);
        }

        return null;
    }

    private function addScopedFunctionExistsCondition(String_ $string): void
    {
        $funcCall = self::findFunctionExistsCall($string);

        if (null === $funcCall) {
            return;
        }

        $nonExistenceCheck = self::findNonExistenceCheck($funcCall);

        if (null === $nonExistenceCheck) {
            return;
        }

        $ifStmt = self::findParentIfStmt($nonExistenceCheck);

        if (null === $ifStmt) {
            return;
        }

        $scopedFunctionName = (string) FullyQualified::concat(
            $this->prefix,
            ltrim($string->value, '\\'),
        );

        if (self::containsFunctionExistsCall($ifStmt->cond, $scopedFunctionName)) {
            return;
        }

        $scopedNonExistenceCheck = new BooleanNot(
            self::createNewFuncCall(
                $funcCall,
                new String_($scopedFunctionName, $string->getAttributes()),
            ),
            NodeAttributes::copyWithoutOriginalNode($nonExistenceCheck),
        );

        self::replaceNode(
            ParentNodeAppender::getParent($nonExistenceCheck),
            $nonExistenceCheck,
            new BooleanAnd($nonExistenceCheck, $scopedNonExistenceCheck),
        );
    }

    private static function findFunctionExistsCall(String_ $string): ?FuncCall
    {
        $funcCallArg = ParentNodeAppender::findParent($string);

        if (!($funcCallArg instanceof Arg)) {
            return null;
        }

        $funcCall = ParentNodeAppender::findParent($funcCallArg);

        return self::isFunctionExistsCall($funcCall) ? $funcCall : null;
    }

    /**
     * @phpstan-assert-if-true FuncCall $node
     */
    private static function isFunctionExistsCall(?Node $node): bool
    {
        return $node instanceof FuncCall
            && $node->name instanceof FullyQualified
            && 'function_exists' === (string) $node->name;
    }

    private static function findNonExistenceCheck(FuncCall $funcCall): ?Expr
    {
        $parent = ParentNodeAppender::findParent($funcCall);

        if ($parent instanceof BooleanNot) {
            return $parent;
        }

        if ($parent instanceof Identical || $parent instanceof Equal) {
            return self::isComparedTo($parent, $funcCall, 'false') ? $parent : null;
        }

        if ($parent instanceof NotIdentical || $parent instanceof NotEqual) {
            return self::isComparedTo($parent, $funcCall, 'true') ? $parent : null;
        }

        return null;
    }

    private static function isComparedTo(BinaryOp $comparison, FuncCall $funcCall, string $constant): bool
    {
        $otherOperand = $comparison->left === $funcCall
            ? $comparison->right
            : $comparison->left;

        return $otherOperand instanceof ConstFetch
            && $constant === strtolower($otherOperand->name->toString());
    }

    private static function findParentIfStmt(Expr $nonExistenceCheck): If_|ElseIf_|null
    {
        $node = $nonExistenceCheck;

        while (true) {
            $parent = ParentNodeAppender::findParent($node);

            if ($parent instanceof If_ || $parent instanceof ElseIf_) {
                return $parent;
            }

            if (!self::isLogicalOperation($parent)) {
                return null;
            }

            $node = $parent;
        }
    }

    /**
     * @phpstan-assert-if-true BooleanAnd|BooleanOr|LogicalAnd|LogicalOr $node
     */
    private static function isLogicalOperation(?Node $node): bool
    {
        return $node instanceof BooleanAnd
            || $node instanceof BooleanOr
            || $node instanceof LogicalAnd
            || $node instanceof LogicalOr;
    }

    private static function containsFunctionExistsCall(Expr $condition, string $functionName): bool
    {
        $normalizedFunctionName = strtolower($functionName);

        $funcCall = (new NodeFinder())->findFirst(
            $condition,
            static fn (Node $node) => self::isFunctionExistsCall($node)
                && ($node->args[0] ?? null) instanceof Arg
                && $node->args[0]->value instanceof String_
                && $normalizedFunctionName === strtolower($node->args[0]->value->value),
        );

        return null !== $funcCall;
    }

    private static function replaceNode(Node $parent, Expr $previous, Expr $new): void
    {
        if ($parent instanceof If_ || $parent instanceof ElseIf_) {
            $parent->cond = $new;

            return;
        }

        if (!self::isLogicalOperation($parent)) {
            throw UnexpectedParsingScenario::create();
        }

        if ($parent->left === $previous) {
            $parent->left = $new;
        } else {
            $parent->right = $new;
        }
    }

    private static function createNewFuncCall(FuncCall $previous, String_ $string): FuncCall
    {
        $previousArg = $previous->args[0];

        if (!($previousArg instanceof Arg)) {
            throw UnexpectedParsingScenario::create();
        }

        $newFuncCall = clone $previous;
        $newFuncCall->args = [self::createNewArgument($previousArg, $string)];

        return $newFuncCall;
    }

    private static function createNewArgument(Arg $previous, String_ $string): Arg
    {
        $newArg = clone $previous;
        $newArg->value = $string;

        return $newArg;
    }
}
