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

namespace Humbug\PhpScoper\Patcher;

use Humbug\PhpScoper\Configuration\SymbolsConfiguration;
use Humbug\PhpScoper\Symbol\Reflector\SymbolReflector;
use PhpParser\PhpVersion;
use Psr\Log\LoggerInterface;

/**
 * What a patcher can know about the scoping in progress. It describes the
 * configuration only, not the symbols recorded while scoping.
 */
final readonly class ScopingContext
{
    /**
     * @internal
     */
    public function __construct(
        private PhpVersion $phpVersion,
        private bool $preserveFormatting,
        private SymbolsConfiguration $symbolsConfiguration,
        private SymbolReflector $symbolReflector,
        private LoggerInterface $logger,
    ) {
    }

    public function getPhpVersion(): PhpVersion
    {
        return $this->phpVersion;
    }

    public function shouldPreserveFormatting(): bool
    {
        return $this->preserveFormatting;
    }

    public function getSymbolsConfiguration(): SymbolsConfiguration
    {
        return $this->symbolsConfiguration;
    }

    public function getSymbolReflector(): SymbolReflector
    {
        return $this->symbolReflector;
    }

    public function getLogger(): LoggerInterface
    {
        return $this->logger;
    }
}
