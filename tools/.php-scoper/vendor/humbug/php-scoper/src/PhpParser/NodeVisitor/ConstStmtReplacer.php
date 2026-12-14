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
use Humbug\PhpScoper\PhpParser\NodeVisitor\Resolver\IdentifierResolver;
use Humbug\PhpScoper\Symbol\Reflector\SymbolReflector;
use LogicException;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Const_;
use PhpParser\Node\Stmt\Expression;
use PhpParser\NodeVisitorAbstract;
use Psr\Log\LoggerInterface;
use function count;
use function sprintf;

/**
 * Replaces constants `const` declarations by `define` for exposed constants.
 *
 * ```
 * const DUMMY_CONST = 'foo';
 * ```
 *
 * =>
 *
 * ```
 * define('DUMMY_CONST', 'foo');
 * ```
 *
 * @private
 */
final class ConstStmtReplacer extends NodeVisitorAbstract implements EnterNodeVisitor
{
    public function __construct(
        private readonly IdentifierResolver $identifierResolver,
        private readonly SymbolReflector $symbolReflector,
        private readonly LoggerInterface $logger,
        private readonly string $filePath,
    ) {
    }

    public static function getEnterNodeTypes(): array
    {
        return [Const_::class];
    }

    public function enterNode(Node $node): ?Node
    {
        if (!$node instanceof Const_) {
            return null;
        }

        self::assertDeclaresSingleConstant($node);

        $constant = $node->consts[0];

        $resolvedConstantName = (string) $this->identifierResolver->resolveIdentifier(
            $constant->name,
        );

        if (!$this->symbolReflector->isExposedConstant($resolvedConstantName)) {
            return null;
        }

        if ([] !== $node->attrGroups) {
            $this->warnOfDroppedAttributes(
                $resolvedConstantName,
                $node->getStartLine(),
            );
        }

        return self::createConstDefineNode(
            $resolvedConstantName,
            $constant->value,
        );
    }

    private static function assertDeclaresSingleConstant(Const_ $statement): void
    {
        if (1 !== count($statement->consts)) {
            throw new LogicException(
                sprintf(
                    'Expected the constant statement to declare a single constant. The visitor "%s" should have split it.',
                    MultiConstStmtReplacer::class,
                ),
            );
        }
    }

    private function warnOfDroppedAttributes(string $constantName, int $line): void
    {
        $this->logger->warning(
            sprintf(
                'The attributes of the exposed constant "%s" (%s:%d) are dropped: it is declared with define(), which cannot carry attributes.',
                $constantName,
                $this->filePath,
                $line,
            ),
            [
                'constant' => $constantName,
                'file' => $this->filePath,
                'line' => $line,
            ],
        );
    }

    private static function createConstDefineNode(string $name, Expr $value): Node
    {
        return new Expression(
            new FuncCall(
                new FullyQualified('define'),
                [
                    new Arg(
                        new String_($name),
                    ),
                    new Arg($value),
                ],
            ),
        );
    }
}
