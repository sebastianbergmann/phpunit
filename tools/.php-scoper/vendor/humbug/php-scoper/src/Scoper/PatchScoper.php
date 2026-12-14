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

use Humbug\PhpScoper\Patcher\Patcher;
use Humbug\PhpScoper\Patcher\ScopingContext;
use function func_get_args;

/**
 * @internal
 */
final readonly class PatchScoper implements Scoper
{
    public function __construct(
        private Scoper $decoratedScoper,
        private string $prefix,
        private Patcher $patcher,
        private ScopingContext $context,
    ) {
    }

    public function scope(string $filePath, string $contents): string
    {
        return ($this->patcher)(
            $filePath,
            $this->prefix,
            $this->decoratedScoper->scope(...func_get_args()),
            $this->context,
        );
    }
}
