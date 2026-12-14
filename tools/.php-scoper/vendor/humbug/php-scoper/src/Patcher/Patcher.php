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

/**
 * Changes the scoped contents of a file, for the cases the scopers cannot
 * handle. Patchers are given the file path, the prefix, the scoped contents and
 * the scoping context, and return the patched contents.
 *
 * @phpstan-type PatcherCallable callable(string $filePath, string $prefix, string $contents, ScopingContext $context): string
 */
interface Patcher
{
    public function __invoke(string $filePath, string $prefix, string $contents, ScopingContext $context): string;
}
