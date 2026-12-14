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

namespace Humbug\PhpScoper\Bridge\Symfony;

use Humbug\PhpScoper\Bridge\Bridge;
use Humbug\PhpScoper\Bridge\Symfony\Patcher\SymfonyParentTraitPatcher;
use Humbug\PhpScoper\Bridge\Symfony\Patcher\SymfonyPatcher;
use Humbug\PhpScoper\Bridge\Symfony\Scoper\SymfonyScoper;
use Humbug\PhpScoper\Scoper\Scoper;
use Humbug\PhpScoper\Symbol\Reflector\SymbolReflector;
use Humbug\PhpScoper\Symbol\SymbolRecorder;

/**
 * @see https://symfony.com
 *
 * @internal
 */
final readonly class SymfonyBridge implements Bridge
{
    public function createPatchers(): array
    {
        return [
            new SymfonyParentTraitPatcher(),
            new SymfonyPatcher(),
        ];
    }

    public function createScoper(
        Scoper $decoratedScoper,
        string $prefix,
        SymbolReflector $symbolReflector,
        SymbolRecorder $symbolRecorder,
    ): Scoper {
        return new SymfonyScoper(
            $decoratedScoper,
            $prefix,
            $symbolReflector,
            $symbolRecorder,
        );
    }

    public function createComposerFileScopers(
        string $prefix,
        SymbolReflector $symbolReflector,
    ): array {
        return [];
    }
}
