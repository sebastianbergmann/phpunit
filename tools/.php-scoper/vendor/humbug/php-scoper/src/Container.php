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

namespace Humbug\PhpScoper;

use Humbug\PhpScoper\Bridge\Bridge;
use Humbug\PhpScoper\Bridge\BridgeChain;
use Humbug\PhpScoper\Configuration\ConfigurationFactory;
use Humbug\PhpScoper\Configuration\RegexChecker;
use Humbug\PhpScoper\Configuration\SymbolsConfigurationFactory;
use Humbug\PhpScoper\Logger\SwitchableLogger;
use Humbug\PhpScoper\Patcher\StandardPatcherFactory;
use Humbug\PhpScoper\PhpParser\Parser\ParserFactory;
use Humbug\PhpScoper\PhpParser\Parser\StandardParserFactory;
use Humbug\PhpScoper\PhpParser\Printer\Printer;
use Humbug\PhpScoper\PhpParser\Printer\PrinterFactory;
use Humbug\PhpScoper\PhpParser\Printer\StandardPrinter;
use Humbug\PhpScoper\PhpParser\Printer\StandardPrinterFactory;
use Humbug\PhpScoper\Scoper\Factory\ScoperFactory;
use Humbug\PhpScoper\Scoper\Factory\StandardScoperFactory;
use Humbug\PhpScoper\Symbol\Reflector\ConfigurationSymbolReflectorFactory;
use Humbug\PhpScoper\Symbol\Reflector\InternalSymbolReflector;
use PhpParser\Parser;
use PhpParser\PhpVersion;
use PhpParser\PrettyPrinter\Standard;
use Symfony\Component\Filesystem\Filesystem;
use Webmozart\Assert\Assert;

/**
 * Creates the services of the application on first use. They are wired by hand,
 * there is no dependency injection framework.
 */
final class Container
{
    private Filesystem $filesystem;
    private ConfigurationFactory $configFactory;
    private ParserFactory $parserFactory;
    private Parser $parser;
    private ?PhpVersion $parserPhpVersion = null;
    private ?PhpVersion $printerPhpVersion = null;
    private InternalSymbolReflector $reflector;
    private Bridge $bridge;
    private ScoperFactory $scoperFactory;
    private ConfigurationSymbolReflectorFactory $symbolReflectorFactory;
    private PrinterFactory $printerFactory;
    private Printer $printer;
    private SwitchableLogger $logger;
    private SwitchableLogger $patcherLogger;

    /**
     * @internal
     */
    public function getFileSystem(): Filesystem
    {
        if (!isset($this->filesystem)) {
            $this->filesystem = new Filesystem();
        }

        return $this->filesystem;
    }

    public function getConfigurationFactory(): ConfigurationFactory
    {
        if (!isset($this->configFactory)) {
            $this->configFactory = new ConfigurationFactory(
                $this->getFileSystem(),
                new SymbolsConfigurationFactory(
                    new RegexChecker(),
                ),
                new StandardPatcherFactory($this->getBridge()),
            );
        }

        return $this->configFactory;
    }

    /**
     * @internal
     */
    public function getBridge(): Bridge
    {
        if (!isset($this->bridge)) {
            $this->bridge = BridgeChain::createWithBuiltInBridges();
        }

        return $this->bridge;
    }

    public function getScoperFactory(): ScoperFactory
    {
        if (!isset($this->scoperFactory)) {
            $this->scoperFactory = new StandardScoperFactory(
                $this->getConfigurationSymbolReflectorFactory(),
                $this->getParserFactory(),
                $this->getPrinterFactory(),
                $this->getBridge(),
                $this->getLogger(),
                $this->getPatcherLogger(),
            );
        }

        return $this->scoperFactory;
    }

    /**
     * @internal
     */
    public function getLogger(): SwitchableLogger
    {
        if (!isset($this->logger)) {
            $this->logger = new SwitchableLogger();
        }

        return $this->logger;
    }

    /**
     * @internal
     */
    public function getPatcherLogger(): SwitchableLogger
    {
        if (!isset($this->patcherLogger)) {
            $this->patcherLogger = new SwitchableLogger();
        }

        return $this->patcherLogger;
    }

    /**
     * @deprecated Use ::getParserFactory() instead.
     *
     * @internal
     */
    public function getParser(?PhpVersion $phpVersion = null): Parser
    {
        if (!isset($this->parser)) {
            $this->parserPhpVersion = $phpVersion;
            $this->parser = $this->getParserFactory()->createParser($phpVersion);
        }

        self::checkSamePhpVersion($this->parserPhpVersion, $phpVersion);

        return $this->parser;
    }

    /**
     * @internal
     */
    public function getParserFactory(): ParserFactory
    {
        if (!isset($this->parserFactory)) {
            $this->parserFactory = new StandardParserFactory();
        }

        return $this->parserFactory;
    }

    /**
     * @internal
     */
    public function getReflector(): InternalSymbolReflector
    {
        if (!isset($this->reflector)) {
            $this->reflector = InternalSymbolReflector::createWithPhpStormStubs();
        }

        return $this->reflector;
    }

    /**
     * @internal
     */
    public function getConfigurationSymbolReflectorFactory(): ConfigurationSymbolReflectorFactory
    {
        if (!isset($this->symbolReflectorFactory)) {
            $this->symbolReflectorFactory = new ConfigurationSymbolReflectorFactory(
                $this->getReflector(),
            );
        }

        return $this->symbolReflectorFactory;
    }

    /**
     * @deprecated use ::getPrinterFactory() instead.
     *
     * @internal
     */
    public function getPrinter(?PhpVersion $phpVersion = null): Printer
    {
        if (!isset($this->printer)) {
            $this->printerPhpVersion = $phpVersion;
            $this->printer = new StandardPrinter(
                new Standard([
                    'phpVersion' => $phpVersion,
                ]),
            );
        }

        self::checkSamePhpVersion($this->printerPhpVersion, $phpVersion);

        return $this->printer;
    }

    /**
     * @internal
     */
    public function getPrinterFactory(): PrinterFactory
    {
        if (!isset($this->printerFactory)) {
            $this->printerFactory = new StandardPrinterFactory();
        }

        return $this->printerFactory;
    }

    private static function checkSamePhpVersion(
        ?PhpVersion $versionUsed,
        ?PhpVersion $versionRequest,
    ): void {
        $parserMessage = 'Cannot use the existing parser: its PHP version is different than the one requested.';

        if (null === $versionUsed) {
            Assert::null($versionRequest, $parserMessage);
        } else {
            Assert::notNull($versionRequest, $parserMessage);
            Assert::true($versionUsed->equals($versionRequest), $parserMessage);
        }
    }
}
