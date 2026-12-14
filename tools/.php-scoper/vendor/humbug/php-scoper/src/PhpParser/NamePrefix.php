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

namespace Humbug\PhpScoper\PhpParser;

use Humbug\PhpScoper\NotInstantiable;
use PhpParser\Node\Name;
use function array_slice;
use function count;
use function explode;
use function trim;

/**
 * @internal
 */
final class NamePrefix
{
    use NotInstantiable;

    /**
     * Tells whether the name starts with all the namespace segments of the
     * prefix. For example, with the prefix "Humbug\Scoped", "Humbug\Scoped\Foo"
     * is prefixed, but "Humbug\Foo" and "Humbug\ScopedFoo" are not.
     */
    public static function isPrefixed(Name|string|null $name, string $prefix): bool
    {
        if (null === $name) {
            return false;
        }

        $nameParts = explode('\\', trim((string) $name, '\\'));
        $prefixParts = explode('\\', trim($prefix, '\\'));

        $leadingNameParts = array_slice(
            array: $nameParts,
            offset: 0,
            length: count($prefixParts),
        );

        return $leadingNameParts === $prefixParts;
    }
}
