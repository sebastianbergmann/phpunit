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

use Humbug\PhpScoper\PhpParser\FunctionAliasSignatureFactory;
use Humbug\PhpScoper\PhpParser\NodeVisitor\AttributeAppender\IdentifierNameAppender;
use Humbug\PhpScoper\PhpParser\NodeVisitor\AttributeAppender\ParentNodeAppender;
use Humbug\PhpScoper\PhpParser\NodeVisitor\ClassAliasStmtAppender;
use Humbug\PhpScoper\PhpParser\NodeVisitor\ClassIdentifierRecorder;
use Humbug\PhpScoper\PhpParser\NodeVisitor\ConstStmtReplacer;
use Humbug\PhpScoper\PhpParser\NodeVisitor\EvalPrefixer;
use Humbug\PhpScoper\PhpParser\NodeVisitor\ExcludedFunctionExistsEnricher;
use Humbug\PhpScoper\PhpParser\NodeVisitor\ExcludedFunctionExistsStringNodeStack;
use Humbug\PhpScoper\PhpParser\NodeVisitor\FunctionIdentifierRecorder;
use Humbug\PhpScoper\PhpParser\NodeVisitor\MismatchingOriginalNodeRemover;
use Humbug\PhpScoper\PhpParser\NodeVisitor\MultiConstStmtReplacer;
use Humbug\PhpScoper\PhpParser\NodeVisitor\NameResolver;
use Humbug\PhpScoper\PhpParser\NodeVisitor\NamespaceStmt\NamespaceStmtCollection;
use Humbug\PhpScoper\PhpParser\NodeVisitor\NamespaceStmt\NamespaceStmtPrefixer;
use Humbug\PhpScoper\PhpParser\NodeVisitor\NameStmtPrefixer;
use Humbug\PhpScoper\PhpParser\NodeVisitor\NewdocPrefixer;
use Humbug\PhpScoper\PhpParser\NodeVisitor\Resolver\IdentifierResolver;
use Humbug\PhpScoper\PhpParser\NodeVisitor\StringScalarPrefixer;
use Humbug\PhpScoper\PhpParser\NodeVisitor\UseStmt\UseStmtCollection;
use Humbug\PhpScoper\PhpParser\NodeVisitor\UseStmt\UseStmtCollector;
use Humbug\PhpScoper\PhpParser\NodeVisitor\UseStmt\UseStmtPrefixer;
use Humbug\PhpScoper\PhpParser\StringNodePrefixer;
use Humbug\PhpScoper\Scoper\PhpScoper;
use Humbug\PhpScoper\Symbol\Reflector\SymbolReflector;
use Humbug\PhpScoper\Symbol\SymbolRecorder;
use PhpParser\NodeTraverserInterface;
use PhpParser\NodeVisitor as PhpParserNodeVisitor;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * @private
 */
class TraverserFactory
{
    public function __construct(
        private readonly SymbolReflector $reflector,
        private readonly string $prefix,
        private readonly SymbolRecorder $symbolRecorder,
        private readonly bool $cloneStatements,
        private readonly LoggerInterface $logger = new NullLogger(),
    ) {
    }

    public function create(PhpScoper $scoper, string $filePath): NodeTraverserInterface
    {
        return self::createTraverser(
            $this->cloneStatements,
            self::createNodeVisitors(
                $this->prefix,
                $this->reflector,
                $scoper,
                $this->symbolRecorder,
                $this->logger,
                $filePath,
            ),
        );
    }

    /**
     * @param PhpParserNodeVisitor[] $nodeVisitors
     */
    private static function createTraverser(
        bool $cloneStatements,
        array $nodeVisitors,
    ): NodeTraverserInterface {
        $traverser = new NormalizingNodeTraverser(
            SimpleNodeTraverser::create($nodeVisitors),
        );

        return $cloneStatements
            ? new CloningNodeTraverser($traverser)
            : $traverser;
    }

    /**
     * @return PhpParserNodeVisitor[]
     */
    private static function createNodeVisitors(
        string $prefix,
        SymbolReflector $reflector,
        PhpScoper $scoper,
        SymbolRecorder $symbolRecorder,
        LoggerInterface $logger,
        string $filePath,
    ): array {
        $namespaceStatements = new NamespaceStmtCollection();
        $useStatements = new UseStmtCollection();

        $nameResolver = new NameResolver(
            options: ['preserveOriginalNames' => true],
        );
        $identifierResolver = new IdentifierResolver($nameResolver);
        $stringNodePrefixer = new StringNodePrefixer(
            $scoper,
            $logger,
            $filePath,
        );

        $excludedFunctionExistsStringNodeStack = new ExcludedFunctionExistsStringNodeStack();

        return [
            $nameResolver,
            new ParentNodeAppender(),
            new IdentifierNameAppender($identifierResolver),

            new NamespaceStmtPrefixer(
                $prefix,
                $reflector,
                $namespaceStatements,
            ),

            new UseStmtCollector(
                $namespaceStatements,
                $useStatements,
            ),
            new UseStmtPrefixer(
                $prefix,
                $reflector,
            ),

            new FunctionIdentifierRecorder(
                $prefix,
                $identifierResolver,
                $symbolRecorder,
                $reflector,
                new FunctionAliasSignatureFactory(
                    $reflector,
                    $logger,
                    $filePath,
                ),
            ),
            new ClassIdentifierRecorder(
                $prefix,
                $identifierResolver,
                $symbolRecorder,
                $reflector,
            ),
            new NameStmtPrefixer(
                $prefix,
                $namespaceStatements,
                $useStatements,
                $reflector,
            ),
            new StringScalarPrefixer(
                $prefix,
                $reflector,
                $excludedFunctionExistsStringNodeStack,
            ),
            new NewdocPrefixer($stringNodePrefixer),
            new EvalPrefixer($stringNodePrefixer),

            new ClassAliasStmtAppender(
                $identifierResolver,
                $symbolRecorder,
            ),
            new ExcludedFunctionExistsEnricher(
                $prefix,
                $excludedFunctionExistsStringNodeStack,
            ),
            new MultiConstStmtReplacer(),
            new ConstStmtReplacer(
                $identifierResolver,
                $reflector,
                $logger,
                $filePath,
            ),
            new MismatchingOriginalNodeRemover(),
        ];
    }
}
