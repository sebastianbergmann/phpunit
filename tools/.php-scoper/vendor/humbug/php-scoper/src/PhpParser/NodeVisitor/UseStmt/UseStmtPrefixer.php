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

namespace Humbug\PhpScoper\PhpParser\NodeVisitor\UseStmt;

use Humbug\PhpScoper\PhpParser\Framework\EnterNodeVisitor;
use Humbug\PhpScoper\PhpParser\NamePrefix;
use Humbug\PhpScoper\PhpParser\NodeVisitor\AttributeAppender\ParentNodeAppender;
use Humbug\PhpScoper\PhpParser\Throwable\UnexpectedParsingScenario;
use Humbug\PhpScoper\Symbol\Reflector\SymbolReflector;
use PhpParser\Node;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\Use_;
use PhpParser\Node\Stmt\UseUse;
use PhpParser\NodeVisitorAbstract;

/**
 * Prefixes the use statements.
 *
 * @private
 */
final class UseStmtPrefixer extends NodeVisitorAbstract implements EnterNodeVisitor
{
    public function __construct(
        private readonly string $prefix,
        private readonly SymbolReflector $symbolReflector,
    ) {
    }

    public static function getEnterNodeTypes(): array
    {
        return [UseUse::class];
    }

    public function enterNode(Node $node): null
    {
        if ($node instanceof UseUse && $this->shouldPrefixUseStmt($node)) {
            self::prefixStmt($node, $this->prefix);
        }

        return null;
    }

    private function shouldPrefixUseStmt(UseUse $use): bool
    {
        $useType = self::findUseType($use);
        $nameString = $use->name->toString();

        if (NamePrefix::isPrefixed($use->name, $this->prefix)) {
            return false;
        }

        if ($this->symbolReflector->belongsToExcludedNamespace($nameString)) {
            return false;
        }

        if (Use_::TYPE_FUNCTION === $useType) {
            return !$this->symbolReflector->isFunctionInternal($nameString);
        }

        if (Use_::TYPE_CONSTANT === $useType) {
            return !$this->symbolReflector->isExposedConstant($nameString);
        }

        return Use_::TYPE_NORMAL !== $useType
            || (
                !$this->symbolReflector->isClassInternal($nameString)
                && !$this->symbolReflector->isExcludedNamespace($nameString)
            );
    }

    private static function prefixStmt(UseUse $use, string $prefix): void
    {
        $previousName = $use->name;

        $prefixedName = Name::concat(
            $prefix,
            $use->name,
            $use->name->getAttributes(),
        );

        if (null === $prefixedName) {
            throw UnexpectedParsingScenario::create();
        }

        // Unlike the new (prefixed name), the previous name will not be
        // traversed hence we need to manually set its parent attribute
        ParentNodeAppender::setParent($previousName, $use);
        UseStmtManipulator::setOriginalName($use, $previousName);

        $use->name = $prefixedName;
    }

    /**
     * Finds the type of the use statement.
     *
     * @return int See \PhpParser\Node\Stmt\Use_ type constants.
     */
    private static function findUseType(UseUse $use): int
    {
        if (Use_::TYPE_UNKNOWN === $use->type) {
            /** @var Use_ $parentNode */
            $parentNode = ParentNodeAppender::getParent($use);

            return $parentNode->type;
        }

        return $use->type;
    }
}
