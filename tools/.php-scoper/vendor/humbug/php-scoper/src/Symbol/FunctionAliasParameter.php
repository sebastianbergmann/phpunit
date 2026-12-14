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

/**
 * @internal
 */
final readonly class FunctionAliasParameter
{
    /**
     * Not worth testing: FunctionAliasSignatureFactory passes every argument,
     * the default values only shorten the tests.
     * @infection-ignore FalseValue
     *
     * @param string|null $defaultValue PHP code that has the same meaning in any namespace.
     */
    public function __construct(
        public string $name,
        public bool $byReference = false,
        public bool $variadic = false,
        public ?string $defaultValue = null,
    ) {
    }

    public function equals(self $other): bool
    {
        return $this->name === $other->name
            && $this->byReference === $other->byReference
            && $this->variadic === $other->variadic
            && $this->defaultValue === $other->defaultValue;
    }
}
