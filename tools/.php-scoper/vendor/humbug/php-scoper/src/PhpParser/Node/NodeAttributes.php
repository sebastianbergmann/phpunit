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

namespace Humbug\PhpScoper\PhpParser\Node;

use Humbug\PhpScoper\NotInstantiable;
use PhpParser\Node;

/**
 * @phpstan-import-type Attributes from NameFactory
 *
 * @private
 */
final class NodeAttributes
{
    use NotInstantiable;

    /**
     * @return Attributes
     */
    public static function copyWithoutOriginalNode(Node $node): array
    {
        $attributes = $node->getAttributes();
        $attributes['origNode'] = null;

        return $attributes;
    }
}
