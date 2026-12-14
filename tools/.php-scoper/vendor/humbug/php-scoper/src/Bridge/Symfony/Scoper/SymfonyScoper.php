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

namespace Humbug\PhpScoper\Bridge\Symfony\Scoper;

use Humbug\PhpScoper\Bridge\Symfony\Scoper\XmlScoper as SymfonyXmlScoper;
use Humbug\PhpScoper\Bridge\Symfony\Scoper\YamlScoper as SymfonyYamlScoper;
use Humbug\PhpScoper\Scoper\Scoper;
use Humbug\PhpScoper\Symbol\Reflector\SymbolReflector;
use Humbug\PhpScoper\Symbol\SymbolRecorder;
use function func_get_args;

/**
 * Scopes the Symfony configuration related files.
 *
 * @internal
 */
final readonly class SymfonyScoper implements Scoper
{
    private SymfonyXmlScoper $decoratedScoper;

    public function __construct(
        Scoper $decoratedScoper,
        string $prefix,
        SymbolReflector $symbolReflector,
        SymbolRecorder $symbolRecorder,
    ) {
        $this->decoratedScoper = new SymfonyXmlScoper(
            new SymfonyYamlScoper(
                $decoratedScoper,
                $prefix,
                $symbolReflector,
                $symbolRecorder,
            ),
            $prefix,
            $symbolReflector,
            $symbolRecorder,
        );
    }

    public function scope(string $filePath, string $contents): string
    {
        return $this->decoratedScoper->scope(...func_get_args());
    }
}
