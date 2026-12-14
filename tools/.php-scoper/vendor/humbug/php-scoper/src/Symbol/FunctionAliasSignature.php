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

namespace Humbug\PhpScoper\Symbol;

use function count;

/**
 * What the function alias declared in scoper-autoload.php copies from the
 * function declaration, so that references are passed through: whether it
 * returns by reference and its parameters up to the last by-reference one.
 *
 * @internal
 */
final readonly class FunctionAliasSignature
{
    /**
     * @param list<FunctionAliasParameter> $parameters
     */
    public function __construct(
        public bool $returnsByReference = false,
        public array $parameters = [],
    ) {
    }

    public function equals(self $other): bool
    {
        if (
            $this->returnsByReference !== $other->returnsByReference
            || count($this->parameters) !== count($other->parameters)
        ) {
            return false;
        }

        foreach ($this->parameters as $index => $parameter) {
            if (!$parameter->equals($other->parameters[$index])) {
                return false;
            }
        }

        return true;
    }
}
