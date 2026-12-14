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

namespace Humbug\PhpScoper\Bridge\Laravel;

use Humbug\PhpScoper\Scoper\Composer\ComposerFile;
use Humbug\PhpScoper\Scoper\Composer\ComposerFileScoper;
use Humbug\PhpScoper\Symbol\Reflector\SymbolReflector;
use function array_map;
use function sprintf;

/**
 * Prefixes the service providers the packages declare for the Laravel package
 * discovery.
 *
 * @internal
 */
final readonly class LaravelComposerFileScoper implements ComposerFileScoper
{
    public function __construct(
        private string $prefix,
        private SymbolReflector $symbolReflector,
    ) {
    }

    public function scopeComposerFile(ComposerFile $file): void
    {
        foreach ($file->getPackages() as $package) {
            if (!isset($package->extra->laravel->providers)) {
                continue;
            }

            $package->extra->laravel->providers = array_map(
                fn (string $provider) => $this->symbolReflector->isExcludedNamespace($provider)
                    ? $provider
                    : sprintf('%s\%s', $this->prefix, $provider),
                $package->extra->laravel->providers,
            );
        }
    }
}
