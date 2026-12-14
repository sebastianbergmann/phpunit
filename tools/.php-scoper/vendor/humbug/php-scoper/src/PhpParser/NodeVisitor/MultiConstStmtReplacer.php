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

use Humbug\PhpScoper\PhpParser\Framework\EnterNodeVisitor;
use PhpParser\Node;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Const_;
use PhpParser\Node\Stmt\Namespace_;
use PhpParser\NodeVisitorAbstract;
use function array_map;
use function array_merge;

/**
 * Replaces multi-constants declarations into multiple single-constant
 * declarations.
 * This is to allow ConstStmtReplacer to do its job without having to worry
 * about this multi-constant declaration case which it cannot handle.
 *
 * ```
 * const FOO = 'foo', BAR = 'bar';
 * ```
 *
 * =>
 *
 * ```
 * const FOO = 'foo';
 * const BAR = 'bar';
 * ```
 *
 * Split the statements of the namespace (NormalizingNodeTraverser wraps every
 * file in one): do not return the new statements from enterNode() or
 * leaveNode(), as the visitors after this one would then not traverse them.
 *
 * @private
 */
final class MultiConstStmtReplacer extends NodeVisitorAbstract implements EnterNodeVisitor
{
    public static function getEnterNodeTypes(): array
    {
        return [Namespace_::class];
    }

    public function enterNode(Node $node): null
    {
        if ($node instanceof Namespace_) {
            $node->stmts = array_merge(
                ...array_map(
                    self::splitConstStmt(...),
                    $node->stmts,
                ),
            );
        }

        return null;
    }

    /**
     * @return Stmt[]
     */
    private static function splitConstStmt(Stmt $statement): array
    {
        if (!$statement instanceof Const_) {
            return [$statement];
        }

        // Tested by the specs, see CONTRIBUTING.md#mutation-testing.
        // @infection-ignore UnwrapArrayMap,CloneRemoval,ArrayItemRemoval
        return array_map(
            static function (Node\Const_ $const) use ($statement): Const_ {
                $newStatement = clone $statement;
                $newStatement->consts = [$const];

                return $newStatement;
            },
            $statement->consts,
        );
    }
}
