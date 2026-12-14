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

namespace Humbug\PhpScoper\PhpParser\NodeVisitor;

use Humbug\PhpScoper\PhpParser\Framework\BeforeTraverseVisitor;
use Humbug\PhpScoper\PhpParser\Framework\EnterNodeVisitor;
use PhpParser\Node;
use PhpParser\NodeVisitor\NameResolver as PhpParserNameResolver;

/**
 * @private
 */
final class NameResolver extends PhpParserNameResolver implements BeforeTraverseVisitor, EnterNodeVisitor
{
    public static function getEnterNodeTypes(): array
    {
        return [Node::class];
    }
}
