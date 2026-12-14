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

namespace Humbug\PhpScoper\Scoper\Factory;

use Humbug\PhpScoper\Bridge\Bridge;
use Humbug\PhpScoper\Configuration\Configuration;
use Humbug\PhpScoper\Patcher\ScopingContext;
use Humbug\PhpScoper\PhpParser\Parser\ParserFactory;
use Humbug\PhpScoper\PhpParser\Printer\PrinterFactory;
use Humbug\PhpScoper\PhpParser\Traverser\TraverserFactory;
use Humbug\PhpScoper\Scoper\Composer\AutoloadPrefixer;
use Humbug\PhpScoper\Scoper\Composer\InstalledPackagesScoper;
use Humbug\PhpScoper\Scoper\Composer\JsonFileScoper;
use Humbug\PhpScoper\Scoper\NullScoper;
use Humbug\PhpScoper\Scoper\PatchScoper;
use Humbug\PhpScoper\Scoper\PhpScoper;
use Humbug\PhpScoper\Scoper\Scoper;
use Humbug\PhpScoper\Symbol\Reflector\ConfigurationSymbolReflectorFactory;
use Humbug\PhpScoper\Symbol\SymbolRecorder;
use PhpParser\PhpVersion;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * @internal
 */
final readonly class StandardScoperFactory implements ScoperFactory
{
    public function __construct(
        private ConfigurationSymbolReflectorFactory $symbolReflectorFactory,
        private ParserFactory $parserFactory,
        private PrinterFactory $printerFactory,
        private Bridge $bridge,
        private LoggerInterface $logger = new NullLogger(),
        private LoggerInterface $patcherLogger = new NullLogger(),
    ) {
    }

    public function createScoper(
        Configuration $configuration,
        SymbolRecorder $symbolRecorder,
        ?PhpVersion $phpVersion = null,
    ): Scoper {
        $prefix = $configuration->getPrefix();
        $symbolsConfiguration = $configuration->getSymbolsConfiguration();
        $symbolReflector = $this->symbolReflectorFactory->create($symbolsConfiguration);

        $preserveFormatting = $configuration->shouldPreserveFormatting();

        $parser = $this->parserFactory->createParser($phpVersion);
        $printer = $this->printerFactory->createPrinter($phpVersion, $preserveFormatting);

        $composerFileScopers = [
            new AutoloadPrefixer($prefix, $symbolReflector),
            ...$this->bridge->createComposerFileScopers($prefix, $symbolReflector),
        ];

        return new PatchScoper(
            new PhpScoper(
                $parser,
                new JsonFileScoper(
                    new InstalledPackagesScoper(
                        $this->bridge->createScoper(
                            new NullScoper(),
                            $prefix,
                            $symbolReflector,
                            $symbolRecorder,
                        ),
                        $composerFileScopers,
                    ),
                    $composerFileScopers,
                ),
                new TraverserFactory(
                    $symbolReflector,
                    $prefix,
                    $symbolRecorder,
                    cloneStatements: $preserveFormatting,
                    logger: $this->logger,
                ),
                $printer,
            ),
            $prefix,
            $configuration->getPatcher(),
            new ScopingContext(
                $phpVersion ?? PhpVersion::getHostVersion(),
                $preserveFormatting,
                $symbolsConfiguration,
                $symbolReflector,
                $this->patcherLogger,
            ),
        );
    }
}
