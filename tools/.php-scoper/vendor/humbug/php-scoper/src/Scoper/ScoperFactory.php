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

namespace Humbug\PhpScoper\Scoper;

use Humbug\PhpScoper\Bridge\BridgeChain;
use Humbug\PhpScoper\Configuration\Configuration;
use Humbug\PhpScoper\Patcher\ScopingContext;
use Humbug\PhpScoper\PhpParser\Printer\Printer;
use Humbug\PhpScoper\PhpParser\Traverser\TraverserFactory;
use Humbug\PhpScoper\Scoper\Composer\AutoloadPrefixer;
use Humbug\PhpScoper\Scoper\Composer\InstalledPackagesScoper;
use Humbug\PhpScoper\Scoper\Composer\JsonFileScoper;
use Humbug\PhpScoper\Symbol\Reflector\ConfigurationSymbolReflectorFactory;
use Humbug\PhpScoper\Symbol\SymbolRecorder;
use PhpParser\Parser;
use PhpParser\PhpVersion;
use Psr\Log\NullLogger;

/**
 * @final
 *
 * @deprecated Deprecated in favour of \Humbug\PhpScoper\Scoper\Factory\ScoperFactory
 */
class ScoperFactory
{
    public function __construct(
        private readonly Parser $parser,
        private readonly ConfigurationSymbolReflectorFactory $symbolReflectorFactory,
        private readonly Printer $printer,
    ) {
    }

    public function createScoper(
        Configuration $configuration,
        SymbolRecorder $symbolRecorder,
    ): Scoper {
        $prefix = $configuration->getPrefix();
        $symbolsConfiguration = $configuration->getSymbolsConfiguration();
        $symbolReflector = $this->symbolReflectorFactory->create($symbolsConfiguration);

        $bridge = BridgeChain::createWithBuiltInBridges();
        $composerFileScopers = [
            new AutoloadPrefixer($prefix, $symbolReflector),
            ...$bridge->createComposerFileScopers($prefix, $symbolReflector),
        ];

        return new PatchScoper(
            new PhpScoper(
                $this->parser,
                new JsonFileScoper(
                    new InstalledPackagesScoper(
                        $bridge->createScoper(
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
                    cloneStatements: false,
                ),
                $this->printer,
            ),
            $prefix,
            $configuration->getPatcher(),
            new ScopingContext(
                PhpVersion::getHostVersion(),
                false,
                $symbolsConfiguration,
                $symbolReflector,
                new NullLogger(),
            ),
        );
    }
}
