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

namespace Humbug\PhpScoper\Bridge;

use Humbug\PhpScoper\Bridge\Laravel\LaravelBridge;
use Humbug\PhpScoper\Bridge\Symfony\SymfonyBridge;
use Humbug\PhpScoper\Scoper\Scoper;
use Humbug\PhpScoper\Symbol\Reflector\SymbolReflector;
use Humbug\PhpScoper\Symbol\SymbolRecorder;
use function array_map;
use function array_merge;
use function array_reduce;
use function array_reverse;

/**
 * @internal
 */
final readonly class BridgeChain implements Bridge
{
    /**
     * @param list<Bridge> $bridges
     */
    public function __construct(private array $bridges)
    {
    }

    public static function createWithBuiltInBridges(): self
    {
        return new self([
            new SymfonyBridge(),
            new LaravelBridge(),
        ]);
    }

    public function createPatchers(): array
    {
        return array_merge(
            ...array_map(
                static fn (Bridge $bridge) => $bridge->createPatchers(),
                $this->bridges,
            ),
        );
    }

    public function createScoper(
        Scoper $decoratedScoper,
        string $prefix,
        SymbolReflector $symbolReflector,
        SymbolRecorder $symbolRecorder,
    ): Scoper {
        return array_reduce(
            array_reverse($this->bridges),
            static fn (Scoper $scoper, Bridge $bridge) => $bridge->createScoper(
                $scoper,
                $prefix,
                $symbolReflector,
                $symbolRecorder,
            ),
            $decoratedScoper,
        );
    }

    public function createComposerFileScopers(
        string $prefix,
        SymbolReflector $symbolReflector,
    ): array {
        return array_merge(
            ...array_map(
                static fn (Bridge $bridge) => $bridge->createComposerFileScopers($prefix, $symbolReflector),
                $this->bridges,
            ),
        );
    }
}
