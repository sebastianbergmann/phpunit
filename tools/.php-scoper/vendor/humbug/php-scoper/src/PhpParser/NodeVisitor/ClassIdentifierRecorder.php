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
use Humbug\PhpScoper\PhpParser\Node\FullyQualifiedFactory;
use Humbug\PhpScoper\PhpParser\NodeVisitor\AttributeAppender\ParentNodeAppender;
use Humbug\PhpScoper\PhpParser\NodeVisitor\Resolver\IdentifierResolver;
use Humbug\PhpScoper\PhpParser\Throwable\UnexpectedParsingScenario;
use Humbug\PhpScoper\Symbol\Reflector\SymbolReflector;
use Humbug\PhpScoper\Symbol\SymbolRecorder;
use PhpParser\Node;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\NodeVisitorAbstract;

/**
 * Records the class-likes (classes, interfaces, traits and enums) that need
 * to be aliased.
 *
 * @private
 */
final class ClassIdentifierRecorder extends NodeVisitorAbstract implements EnterNodeVisitor
{
    public function __construct(
        private readonly string $prefix,
        private readonly IdentifierResolver $identifierResolver,
        private readonly SymbolRecorder $symbolRecorder,
        private readonly SymbolReflector $symbolReflector,
    ) {
    }

    public static function getEnterNodeTypes(): array
    {
        return [Identifier::class];
    }

    public function enterNode(Node $node): null
    {
        if (!($node instanceof Identifier) || !ParentNodeAppender::hasParent($node)) {
            return null;
        }

        $parent = ParentNodeAppender::getParent($node);

        if (!($parent instanceof ClassLike)) {
            return null;
        }

        if (null === $parent->name) {
            throw UnexpectedParsingScenario::create();
        }

        if ($parent->name !== $node) {
            return null;
        }

        $resolvedName = $this->identifierResolver->resolveIdentifier($node);

        if (!($resolvedName instanceof FullyQualified)) {
            throw UnexpectedParsingScenario::create();
        }

        if ($this->shouldBeAliased($resolvedName->toString())) {
            $this->symbolRecorder->recordClass(
                $resolvedName,
                FullyQualifiedFactory::concat($this->prefix, $resolvedName),
            );
        }

        return null;
    }

    private function shouldBeAliased(string $resolvedName): bool
    {
        if ($this->symbolReflector->isExposedClass($resolvedName)) {
            return true;
        }

        // Excluded classes (for which we found a declaration), e.g. an internal
        // class declared by a polyfill, need to be aliased since otherwise any
        // usage will not point to the prefixed version (since it's an alias)
        // but the declaration will now declare a prefixed version (due to the
        // namespace). A class of an excluded namespace is the exception: its
        // declaration is not prefixed.
        return $this->symbolReflector->isClassExcluded($resolvedName)
            && !$this->symbolReflector->belongsToExcludedNamespace($resolvedName);
    }
}
