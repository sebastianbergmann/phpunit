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

use Humbug\PhpScoper\Patcher\Patcher;
use Humbug\PhpScoper\Scoper\Composer\ComposerFileScoper;
use Humbug\PhpScoper\Scoper\Scoper;
use Humbug\PhpScoper\Symbol\Reflector\SymbolReflector;
use Humbug\PhpScoper\Symbol\SymbolRecorder;

/**
 * Declares everything PHP-Scoper does for one framework.
 *
 * @internal
 */
interface Bridge
{
    /**
     * @return list<Patcher> Patchers applied before the configured ones
     */
    public function createPatchers(): array;

    /**
     * @return Scoper Scoper for the files specific to the framework, which
     *                delegates the other files to the decorated scoper
     */
    public function createScoper(
        Scoper $decoratedScoper,
        string $prefix,
        SymbolReflector $symbolReflector,
        SymbolRecorder $symbolRecorder,
    ): Scoper;

    /**
     * @return list<ComposerFileScoper>
     */
    public function createComposerFileScopers(
        string $prefix,
        SymbolReflector $symbolReflector,
    ): array;
}
