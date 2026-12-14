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

use Humbug\PhpScoper\PhpParser\Framework\LeaveNodeVisitor;
use Humbug\PhpScoper\PhpParser\Node\ClassAliasFuncCall;
use Humbug\PhpScoper\PhpParser\Node\NodeAttributes;
use Humbug\PhpScoper\PhpParser\NodeVisitor\AttributeAppender\ParentNodeAppender;
use Humbug\PhpScoper\PhpParser\NodeVisitor\Resolver\IdentifierResolver;
use Humbug\PhpScoper\PhpParser\Throwable\UnexpectedParsingScenario;
use Humbug\PhpScoper\Symbol\SymbolRecorder;
use PhpParser\Node;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\Expression;
use PhpParser\NodeVisitorAbstract;
use function array_reduce;
use function in_array;

/**
 * Appends a `class_alias` statement to the exposed class-likes (classes,
 * interfaces, traits and enums).
 *
 * ```
 * namespace A;
 *
 * class Foo
 * {
 * }
 * ```
 *
 * =>
 *
 * ```
 * namespace Humbug\A;
 *
 * class Foo
 * {
 * }
 *
 * class_alias('Humbug\A\Foo', 'A\Foo', false);
 * ```
 *
 * @internal
 */
final class ClassAliasStmtAppender extends NodeVisitorAbstract implements LeaveNodeVisitor
{
    public function __construct(
        private readonly IdentifierResolver $identifierResolver,
        private readonly SymbolRecorder $symbolRecorder,
    ) {
    }

    public function leaveNode(Node $node): null
    {
        if ($node instanceof Closure || self::isStatementWithStatements($node)) {
            $node->stmts = array_reduce(
                $node->stmts,
                $this->appendClassAliasStmtIfApplicable(...),
                initial: [],
            );
        }

        return null;
    }

    /**
     * @phpstan-assert-if-true Stmt $node
     */
    private static function isStatementWithStatements(Node $node): bool
    {
        return $node instanceof Stmt
            && in_array('stmts', $node->getSubNodeNames(), true)
            && null !== $node->stmts;
    }

    /**
     * @param Stmt[] $stmts
     *
     * @return Stmt[]
     */
    private function appendClassAliasStmtIfApplicable(array $stmts, Stmt $stmt): array
    {
        $stmts[] = $stmt;

        if ($stmt instanceof ClassLike) {
            return $this->appendClassAliasStmtIfNecessary($stmts, $stmt);
        }

        return $stmts;
    }

    /**
     * @param Stmt[] $stmts
     *
     * @return Stmt[]
     */
    private function appendClassAliasStmtIfNecessary(array $stmts, ClassLike $stmt): array
    {
        $name = $stmt->name;

        if (null === $name) {
            throw UnexpectedParsingScenario::create();
        }

        $resolvedName = $this->identifierResolver->resolveIdentifier($name);

        if (!($resolvedName instanceof FullyQualified)) {
            return $stmts;
        }

        $record = $this->symbolRecorder->getRecordedClass((string) $resolvedName);

        if (null !== $record) {
            $stmts[] = self::createAliasStmt($record[0], $record[1], $stmt);
        }

        return $stmts;
    }

    private static function createAliasStmt(
        string $originalName,
        string $prefixedName,
        Node $stmt,
    ): Expression {
        $attributes = NodeAttributes::copyWithoutOriginalNode($stmt);

        $call = new ClassAliasFuncCall(
            new FullyQualified($prefixedName),
            new FullyQualified($originalName),
            $attributes,
        );

        $expression = new Expression(
            $call,
            $attributes,
        );

        ParentNodeAppender::setParent($call, $expression);

        return $expression;
    }
}
