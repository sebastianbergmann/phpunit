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

namespace Humbug\PhpScoper\Bridge\Symfony\Patcher;

use Humbug\PhpScoper\Patcher\Patcher;
use Humbug\PhpScoper\Patcher\ScopingContext;
use function Safe\preg_replace;
use function sprintf;
use function str_contains;

/**
 * Prefixes the Symfony `use` statements the `PhpDumper` of the Symfony
 * DependencyInjection component writes in the containers it dumps.
 *
 * @internal
 */
final class SymfonyPatcher implements Patcher
{
    private const PATHS = [
        'src/Symfony/Component/DependencyInjection/Dumper/PhpDumper.php',
        'symfony/dependency-injection/Dumper/PhpDumper.php',
    ];

    public function __invoke(string $filePath, string $prefix, string $contents, ScopingContext $context): string
    {
        if (!self::isSupportedFile($filePath)) {
            return $contents;
        }

        return (string) preg_replace(
            '/use (Symfony(\\\(?:\\\)?)Component\\\.+?;)/',
            sprintf(
                'use %s$2$1',
                $prefix,
            ),
            $contents,
        );
    }

    private static function isSupportedFile(string $filePath): bool
    {
        foreach (self::PATHS as $path) {
            if (str_contains($filePath, $path)) {
                return true;
            }
        }

        return false;
    }
}
